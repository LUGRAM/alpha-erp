<?php

namespace App\Livewire;

use App\Domain\EcoleService;
use App\Domain\Exceptions\EcoleRefusee;
use App\Domain\Lectures\ApercuModificationEcole;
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
use Livewire\Component;

/**
 * Sous-page Fiche école, sous Écoles et effectifs (domain.md section 8) : effectifs, tenue selon la base,
 * pièces partagées avec d'autres écoles, pièces consommées par taille, et modification de l'école (nom,
 * effectifs, base, tenue des filles). Composant mince : la lecture et l'aperçu du changement viennent de LectureService, la
 * modification et ses règles d'EcoleService. Le droit de modifier est celui d'EcolePolicy (administrateur,
 * point ouvert 2).
 */
#[Layout('layouts.app')]
class FicheEcole extends Component
{
    public Ecole $ecole;

    /** Le formulaire « Modifier l'école » est ouvert. */
    public bool $modification = false;

    public string $nom = '';

    /** @var int|string|null */
    public $garcons = null;

    /** @var int|string|null */
    public $filles = null;

    /** @var int|string|null */
    public $baseId = null;

    public string $tenue = '';

    /** Confirmation de la dernière modification. */
    public ?string $retour = null;

    /** Ouvre le formulaire avec les informations actuelles. */
    public function ouvrirModification(): void
    {
        $this->authorize('update', $this->ecole);

        $this->resetErrorBag();
        $this->retour = null;
        $this->nom = $this->ecole->nom;
        $this->garcons = $this->ecole->effectif_garcons;
        $this->filles = $this->ecole->effectif_filles;
        $this->baseId = $this->ecole->base_id;
        $this->tenue = $this->ecole->tenue_filles->value;
        $this->modification = true;
    }

    public function annulerModification(): void
    {
        $this->resetErrorBag();
        $this->reset('modification', 'nom', 'garcons', 'filles', 'baseId', 'tenue');
    }

    public function modifier(EcoleService $ecoles): void
    {
        $this->authorize('update', $this->ecole);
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
            $this->ecole = $ecoles->modifier(
                $this->ecole,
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

        $this->retour = sprintf(
            'Modification enregistrée : %s, %s garçons et %s filles, base %s, %s. La planification est recalculée.',
            $this->ecole->nom,
            Number::format($this->ecole->effectif_garcons),
            Number::format($this->ecole->effectif_filles),
            $this->ecole->base->code,
            $this->ecole->tenue_filles->pourLesFilles(),
        );
        $this->reset('modification', 'nom', 'garcons', 'filles', 'baseId', 'tenue');
    }

    public function render(LectureService $lectures, LibellePiece $libelles): View
    {
        return view('livewire.fiche-ecole', [
            'fiche' => $lectures->ficheEcole($this->ecole),
            'apercu' => $this->modification ? $this->apercu($lectures) : null,
            'bases' => $this->modification ? Base::query()->with(['couleurChemise', 'couleurSecondaire'])->orderBy('id')->get() : [],
            'tenues' => TenueFilles::cases(),
            'peutModifier' => Gate::allows('update', $this->ecole),
            'libelles' => $libelles,
        ])->title($this->ecole->nom);
    }

    /** L'aperçu du changement demandé, dès que les effectifs, la base et la tenue saisis sont valides. */
    private function apercu(LectureService $lectures): ?ApercuModificationEcole
    {
        $base = is_numeric($this->baseId) ? Base::query()->find((int) $this->baseId) : null;
        $tenue = TenueFilles::tryFrom($this->tenue);

        $bornes = ['options' => ['min_range' => 0, 'max_range' => 100000]];
        $garcons = filter_var($this->garcons, FILTER_VALIDATE_INT, $bornes);
        $filles = filter_var($this->filles, FILTER_VALIDATE_INT, $bornes);

        return $base && $tenue && $garcons !== false && $filles !== false
            ? $lectures->apercuModification($this->ecole, $garcons, $filles, $base, $tenue)
            : null;
    }
}
