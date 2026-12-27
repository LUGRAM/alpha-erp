<?php

namespace App\Livewire;

use App\Domain\EcoleService;
use App\Domain\Exceptions\EcoleRefusee;
use App\Domain\LectureService;
use App\Domain\LibellePiece;
use App\Enums\TenueFilles;
use App\Models\Base;
use App\Models\Ecole;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Écoles et effectifs (domain.md section 8) : les écoles avec leurs effectifs, leur base et la
 * tenue des filles, l'ajout d'une école, les bases de couleurs et les pièces partagées entre écoles.
 * Composant mince : la lecture vient de LectureService, l'ajout et ses règles d'EcoleService. Le droit
 * d'ajouter est celui d'EcolePolicy (administrateur, point ouvert 2). Une école se modifie sur sa fiche.
 */
#[Layout('layouts.app')]
#[Title('Écoles et effectifs')]
class Ecoles extends Component
{
    public string $nom = '';

    /** @var int|string|null */
    public $garcons = null;

    /** @var int|string|null */
    public $filles = null;

    /** @var int|string|null */
    public $baseId = null;

    public string $tenue = '';

    /** Confirmation de la dernière école ajoutée. */
    public ?string $retour = null;

    public function ajouter(EcoleService $ecoles): void
    {
        $this->authorize('create', Ecole::class);
        $this->retour = null;

        $this->validate([
            'nom' => ['required', 'string', 'max:255'],
            'garcons' => ['required', 'integer', 'min:0', 'max:100000'],
            'filles' => ['required', 'integer', 'min:0', 'max:100000'],
            'baseId' => ['required', 'integer', Rule::exists('bases', 'id')],
            'tenue' => ['required', Rule::enum(TenueFilles::class)],
        ], attributes: [
            'nom' => 'nom de l\'école',
            'garcons' => 'garçons',
            'filles' => 'filles',
            'baseId' => 'base de couleurs',
            'tenue' => 'tenue des filles',
        ]);

        try {
            $ecole = $ecoles->creer(
                $this->nom,
                (int) $this->garcons,
                (int) $this->filles,
                Base::query()->findOrFail((int) $this->baseId),
                TenueFilles::from($this->tenue),
            );
        } catch (EcoleRefusee $refus) {
            $this->addError($refus->champ, $refus->getMessage());

            return;
        }

        $effectif = $ecole->effectif();
        $this->retour = sprintf(
            'École ajoutée : %s, %s %s, base %s. Ses pièces entrent dans la planification.',
            $ecole->nom,
            Number::format($effectif),
            $effectif === 1 ? 'élève' : 'élèves',
            $ecole->base->code,
        );

        // Le formulaire se vide : un second envoi ne part pas, et l'école apparaît dans la liste.
        $this->reset('nom', 'garcons', 'filles', 'baseId', 'tenue');
    }

    public function render(LectureService $lectures, LibellePiece $libelles): View
    {
        $lecture = $lectures->ecoles();

        return view('livewire.ecoles', [
            'lecture' => $lecture,
            'tenues' => TenueFilles::cases(),
            'peutAjouter' => Gate::allows('create', Ecole::class),
            'libelles' => array_map(fn ($partagee) => $libelles->pour($partagee->piece), $lecture->piecesPartagees),
        ]);
    }
}
