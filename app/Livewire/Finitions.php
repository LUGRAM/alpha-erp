<?php

namespace App\Livewire;

use App\Domain\Exceptions\CorrectionImpossible;
use App\Domain\Exceptions\StockageSuperieurEnFinitions;
use App\Domain\Lectures\Bilan;
use App\Domain\Lectures\BilanDeCase;
use App\Domain\LectureService;
use App\Domain\LibellePiece;
use App\Domain\MouvementService;
use App\Enums\TypeMouvement;
use App\Models\Mouvement;
use App\Models\Piece;
use App\Models\Taille;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Finitions (domain.md section 8) : bilan par pièce, formulaire des mouvements (et de la correction,
 * pour l'administrateur), en-finitions de la pièce et de la taille choisies, derniers mouvements. Composant
 * mince : les règles (stockage borné par l'en-finitions, alerte de dépassement, correction, rejeu d'un même client_uuid) vivent dans MouvementService, les chiffres viennent de LectureService.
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

    /** Correction : le mouvement dont la quantité est retirée. */
    public string $corrige = TypeMouvement::EntreeFinitions->value;

    /** Correction : sa raison, obligatoire. */
    public string $motif = '';

    /** Afficher aussi les pièces sans planifié ni mouvement. */
    public bool $toutes = false;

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
        $correction = $this->type === TypeMouvement::Correction->value;
        if ($correction) {
            $this->authorize('corriger', Mouvement::class);
        }
        $this->retour = null;

        $this->validate([
            'type' => ['required', Rule::enum(TypeMouvement::class)],
            'pieceId' => ['required', 'integer', Rule::exists('pieces', 'id')],
            'tailleId' => ['required', 'integer', Rule::exists('tailles', 'id')],
            'quantite' => ['required', 'integer', 'min:1', 'max:100000'],
            'clientUuid' => ['required', 'uuid'],
            ...$correction ? [
                'corrige' => ['required', Rule::enum(TypeMouvement::class)->only(TypeMouvement::deLAtelier())],
                'motif' => ['required', 'string', 'max:255'],
            ] : [],
        ], attributes: [
            'type' => 'mouvement', 'pieceId' => 'pièce', 'tailleId' => 'taille', 'quantite' => 'quantité',
            'corrige' => 'mouvement à corriger', 'motif' => 'motif',
        ]);

        $piece = Piece::findOrFail((int) $this->pieceId);
        $taille = Taille::findOrFail((int) $this->tailleId);
        $quantite = (int) $this->quantite;
        $type = TypeMouvement::from($this->type);

        try {
            $resultat = $correction
                ? $mouvements->corriger($piece, $taille, TypeMouvement::from($this->corrige), $quantite, $this->motif, $this->clientUuid, Auth::user())
                : $mouvements->enregistrer($piece, $taille, $type, $quantite, $this->clientUuid, Auth::user());
        } catch (StockageSuperieurEnFinitions $refus) {
            $this->addError('refus', sprintf(
                'Stockage de %s refusé : %s seulement en finitions pour %s, %s.',
                $refus->demande,
                $refus->disponible,
                $libelles->pour($piece),
                $taille->libelle(),
            ));

            return;
        } catch (CorrectionImpossible $refus) {
            $this->addError('refus', sprintf(
                'Correction de %s refusée : %s seulement %s pour %s, %s.%s',
                $refus->demande,
                $refus->disponible,
                $refus->corrige === TypeMouvement::Stockage ? 'en stock' : 'en finitions',
                $libelles->pour($piece),
                $taille->libelle(),
                $refus->corrige === TypeMouvement::Stockage ? '' : ' Si le reste a été stocké par erreur, corrigez d\'abord le stockage.',
            ));

            return;
        } catch (InvalidArgumentException $erreur) {
            $this->addError('quantite', $erreur->getMessage());

            return;
        }

        $mouvement = $resultat->mouvement;
        $case = $libelles->pour($mouvement->piece).', '.$mouvement->taille->libelle();
        $quoi = $mouvement->type === TypeMouvement::Correction
            ? "Correction ({$mouvement->corrige->libelle()}), {$case}, −{$mouvement->quantite}"
            : "{$mouvement->type->libelle()}, {$case}, +{$mouvement->quantite}";

        $this->retour = match (true) {
            ! $resultat->cree => [
                'texte' => "Déjà enregistré : {$quoi}.",
                'variante' => 'neutre',
            ],
            $resultat->alerte !== null => [
                'texte' => "Enregistré, avec un dépassement du planifié : {$case}, {$resultat->alerte->recu} reçues pour {$resultat->alerte->planifie} planifiées (+{$resultat->alerte->excedent}).",
                'variante' => 'alerte',
            ],
            default => [
                'texte' => "Enregistré : {$quoi}.",
                'variante' => 'succes',
            ],
        };

        // Le mouvement est confirmé : nouvelle clé pour la saisie suivante. Mouvement, pièce et taille
        // restent choisis, car l'atelier enchaîne souvent plusieurs saisies sur la même pièce.
        $this->clientUuid = (string) Str::uuid();
        $this->quantite = null;
        $this->motif = '';
    }

    public function render(LectureService $lectures, LibellePiece $libelles): View
    {
        $pieces = Piece::query()->orderBy('type')->orderBy('reference')->get();

        $tailles = Taille::query()->orderBy('ordre')->get();
        $lecture = $lectures->finitions(avecInactives: $this->toutes);

        return view('livewire.finitions', [
            'lecture' => $lecture,
            'caseChoisie' => $this->caseChoisie($lecture->bilan, $pieces, $tailles),
            'pieces' => $pieces,
            'tailles' => $tailles,
            'types' => Gate::allows('corriger', Mouvement::class) ? TypeMouvement::cases() : TypeMouvement::deLAtelier(),
            'correction' => $this->type === TypeMouvement::Correction->value,
            'libelles' => $pieces->mapWithKeys(fn (Piece $piece) => [$piece->id => $libelles->pour($piece)])->all(),
        ]);
    }

    /**
     * Le bilan de la pièce et de la taille choisies dans le formulaire ; nul tant que l'une des deux manque.
     *
     * @param  Collection<int, Piece>  $pieces
     * @param  Collection<int, Taille>  $tailles
     */
    private function caseChoisie(Bilan $bilan, Collection $pieces, Collection $tailles): ?BilanDeCase
    {
        $piece = $pieces->firstWhere('id', (int) $this->pieceId);
        $taille = $tailles->firstWhere('id', (int) $this->tailleId);

        return $piece && $taille
            ? $bilan->ligne($piece->reference)?->cases[$taille->code] ?? BilanDeCase::vide()
            : null;
    }
}
