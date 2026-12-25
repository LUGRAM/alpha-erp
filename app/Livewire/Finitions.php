<?php

namespace App\Livewire;

use App\Domain\Exceptions\StockageSuperieurEnFinitions;
use App\Domain\LectureService;
use App\Domain\LibellePiece;
use App\Domain\MouvementService;
use App\Enums\TypeMouvement;
use App\Models\Mouvement;
use App\Models\Piece;
use App\Models\Taille;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Finitions (domain.md section 8) : bilan par pièce, formulaire des deux mouvements et derniers
 * mouvements. Composant mince : les règles (stockage borné par l'en-finitions, alerte de dépassement,
 * rejeu d'un même client_uuid) vivent dans MouvementService, les chiffres viennent de LectureService.
 */
#[Layout('layouts.app')]
#[Title('Finitions')]
class Finitions extends Component
{
    public string $type = TypeMouvement::EntreeFinitions->value;

    /** @var int|string|null */
    public $pieceId = null;

    /** @var int|string|null */
    public $tailleId = null;

    /** @var int|string|null */
    public $quantite = null;

    /**
     * Clé d'idempotence du formulaire, générée au rendu. Elle ne change qu'une fois le mouvement confirmé
     * par le serveur : un double envoi ou un renvoi après coupure rejoue le même mouvement au lieu d'en
     * créer un second.
     */
    public string $clientUuid = '';

    /** Retour de la dernière saisie : ['texte' => …, 'variante' => succes|alerte|neutre]. */
    public ?array $retour = null;

    public function mount(): void
    {
        $this->clientUuid = (string) Str::uuid();
    }

    public function enregistrer(MouvementService $mouvements, LibellePiece $libelles): void
    {
        $this->authorize('create', Mouvement::class);
        $this->retour = null;

        $this->validate([
            'type' => ['required', Rule::enum(TypeMouvement::class)],
            'pieceId' => ['required', 'integer', Rule::exists('pieces', 'id')],
            'tailleId' => ['required', 'integer', Rule::exists('tailles', 'id')],
            'quantite' => ['required', 'integer', 'min:1', 'max:100000'],
            'clientUuid' => ['required', 'uuid'],
        ], attributes: ['type' => 'mouvement', 'pieceId' => 'pièce', 'tailleId' => 'taille', 'quantite' => 'quantité']);

        $piece = Piece::findOrFail((int) $this->pieceId);
        $taille = Taille::findOrFail((int) $this->tailleId);
        $quantite = (int) $this->quantite;
        $type = TypeMouvement::from($this->type);

        try {
            $resultat = $mouvements->enregistrer($piece, $taille, $type, $quantite, $this->clientUuid, Auth::user());
        } catch (StockageSuperieurEnFinitions $refus) {
            $this->addError('refus', sprintf(
                'Stockage de %s refusé : %s seulement en finitions pour %s, %s.',
                $refus->demande,
                $refus->disponible,
                $libelles->pour($piece),
                $taille->libelle(),
            ));

            return;
        } catch (InvalidArgumentException $erreur) {
            $this->addError('quantite', $erreur->getMessage());

            return;
        }

        $mouvement = $resultat->mouvement;
        $case = $libelles->pour($mouvement->piece).', '.$mouvement->taille->libelle();

        $this->retour = match (true) {
            ! $resultat->cree => [
                'texte' => "Déjà enregistré : {$mouvement->type->libelle()}, {$case}, +{$mouvement->quantite}.",
                'variante' => 'neutre',
            ],
            $resultat->alerte !== null => [
                'texte' => "Enregistré, avec un dépassement du planifié : {$case}, {$resultat->alerte->recu} reçues pour {$resultat->alerte->planifie} planifiées (+{$resultat->alerte->excedent}).",
                'variante' => 'alerte',
            ],
            default => [
                'texte' => "Enregistré : {$mouvement->type->libelle()}, {$case}, +{$mouvement->quantite}.",
                'variante' => 'succes',
            ],
        };

        // Le mouvement est confirmé : nouvelle clé pour la saisie suivante. Mouvement, pièce et taille
        // restent choisis, car l'atelier enchaîne souvent plusieurs saisies sur la même pièce.
        $this->clientUuid = (string) Str::uuid();
        $this->quantite = null;
    }

    public function render(LectureService $lectures, LibellePiece $libelles): View
    {
        $pieces = Piece::query()->orderBy('type')->orderBy('reference')->get();

        return view('livewire.finitions', [
            'lecture' => $lectures->finitions(),
            'pieces' => $pieces,
            'tailles' => Taille::query()->orderBy('ordre')->get(),
            'types' => TypeMouvement::cases(),
            'libelles' => $pieces->mapWithKeys(fn (Piece $piece) => [$piece->id => $libelles->pour($piece)])->all(),
        ]);
    }
}
