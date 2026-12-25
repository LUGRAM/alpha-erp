<?php

namespace App\Livewire;

use App\Domain\LibellePiece;
use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Models\Ajustement;
use App\Models\Piece;
use App\Models\Taille;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Planification (domain.md section 8) : grille pièce × taille avec totaux et cases ajustées,
 * répartition par taille, formulaire et historique des ajustements. Composant mince : la grille et le
 * journal viennent de PlanificationService, qui calcule aussi l'écart à écrire (ajusterA()). Le droit
 * d'ajuster est celui d'AjustementPolicy (administrateur, point ouvert 2).
 */
#[Layout('layouts.app')]
#[Title('Planification')]
class Planification extends Component
{
    /** Le nombre d'ajustements de l'historique affiché. */
    private const HISTORIQUE = 10;

    /** @var int|string|null */
    public $pieceId = null;

    /** @var int|string|null */
    public $tailleId = null;

    /** @var int|string|null */
    public $nouvelleQuantite = null;

    public string $motif = MotifAjustement::MesuresReelles->value;

    public string $commentaire = '';

    /** Confirmation du dernier ajustement enregistré. */
    public ?string $retour = null;

    public function ajuster(PlanificationService $planification, LibellePiece $libelles): void
    {
        $this->authorize('create', Ajustement::class);
        $this->retour = null;

        $this->validate([
            'pieceId' => ['required', 'integer', Rule::exists('pieces', 'id')],
            'tailleId' => ['required', 'integer', Rule::exists('tailles', 'id')],
            'nouvelleQuantite' => ['required', 'integer', 'min:0', 'max:1000000'],
            'motif' => ['required', Rule::enum(MotifAjustement::class)],
            'commentaire' => ['nullable', 'string', 'max:500'],
        ], attributes: [
            'pieceId' => 'pièce',
            'tailleId' => 'taille',
            'nouvelleQuantite' => 'nouvelle quantité',
            'motif' => 'motif',
            'commentaire' => 'commentaire',
        ]);

        $piece = Piece::findOrFail((int) $this->pieceId);
        $taille = Taille::findOrFail((int) $this->tailleId);
        $nouvelle = (int) $this->nouvelleQuantite;

        try {
            $ajustement = $planification->ajusterA(
                $piece,
                $taille,
                $nouvelle,
                MotifAjustement::from($this->motif),
                Auth::user(),
                trim($this->commentaire) !== '' ? trim($this->commentaire) : null,
            );
        } catch (InvalidArgumentException $refus) {
            $this->addError('nouvelleQuantite', $refus->getMessage());

            return;
        }

        $this->retour = sprintf(
            'Ajustement enregistré : %s, %s, %d → %d (%s).',
            $libelles->pour($piece),
            $taille->libelle(),
            $ajustement->planifie_avant,
            $ajustement->planifieApres(),
            self::signe($ajustement->delta),
        );

        // Pièce, taille et motif restent choisis : on ajuste souvent plusieurs tailles d'une même pièce.
        $this->nouvelleQuantite = null;
        $this->commentaire = '';
    }

    /** Un écart signé, tel qu'il s'affiche : « +5 », « −5 » (vrai signe moins). */
    public static function signe(int $delta): string
    {
        return ($delta > 0 ? '+' : '−').abs($delta);
    }

    public function render(PlanificationService $planification, LibellePiece $libelles): View
    {
        $grille = $planification->grille();
        $historique = $planification->historique(limite: self::HISTORIQUE);
        $pieces = Piece::query()->orderBy('type')->orderBy('reference')->get();

        $libellesParPiece = $pieces->mapWithKeys(fn (Piece $piece) => [$piece->id => $libelles->pour($piece)])->all();

        // La case choisie dans le formulaire, pour afficher son planifié actuel.
        $caseChoisie = null;
        if ($this->pieceId && $this->tailleId) {
            $piece = $pieces->firstWhere('id', (int) $this->pieceId);
            $taille = collect($grille->tailles)->firstWhere('id', (int) $this->tailleId);
            if ($piece && $taille) {
                $caseChoisie = $grille->ligne($piece->reference)?->cellules[$taille->code];
            }
        }

        return view('livewire.planification', [
            'grille' => $grille,
            'historique' => $historique,
            'pieces' => $pieces,
            'tailles' => Taille::query()->orderBy('ordre')->get(),
            'motifs' => MotifAjustement::cases(),
            'libelles' => $libellesParPiece,
            'peutAjuster' => Gate::allows('create', Ajustement::class),
            'choixComplet' => $this->pieceId && $this->tailleId,
            'caseChoisie' => $caseChoisie,
        ]);
    }
}
