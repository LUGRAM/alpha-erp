<?php

namespace App\Livewire;

use App\Domain\Bases\ApercuDeBase;
use App\Domain\BaseService;
use App\Domain\CouleurService;
use App\Domain\Exceptions\CouleurRefusee;
use App\Domain\Exceptions\TeinteAConfirmer;
use App\Domain\LibellePiece;
use App\Enums\DetailCol;
use App\Models\Base;
use App\Models\Couleur;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Combinaisons (domain.md section 8) : bases existantes, création d'une base (le code est
 * attribué), aperçu des références avec leur statut « nouvelle » ou « existe déjà », règles appliquées
 * automatiquement et palette. Composant mince : l'aperçu, le code et la création viennent de
 * BaseService, les références de ReferenceGenerator, les règles de la palette de CouleurService. Les
 * droits sont ceux de BasePolicy (administrateur, point ouvert 2) et de CouleurPolicy (administrateur).
 */
#[Layout('layouts.app')]
#[Title('Combinaisons')]
class Combinaisons extends Component
{
    /** @var int|string|null */
    public $couleurChemiseId = null;

    /** @var int|string|null */
    public $couleurSecondaireId = null;

    public string $detailCol = DetailCol::Col->value;

    /** « 0 » : aucune bande ; « 1 » : bandes au bout des jambes, de la couleur de la chemise. */
    public string $bandesCulotte = '0';

    /** Confirmation de la dernière base créée. */
    public ?string $retour = null;

    /** La couleur en cours de modification ; null : le formulaire de la palette ajoute une couleur. */
    #[Locked]
    public ?int $couleurModifiee = null;

    public string $couleurCode = '';

    public string $couleurNom = '';

    public string $couleurHex = '';

    /** Confirmation du dernier ajout, de la dernière modification ou suppression de couleur. */
    public ?string $retourCouleur = null;

    /** La question posée avant de changer la teinte d'une couleur portée par des pièces (TeinteAConfirmer). */
    #[Locked]
    public ?string $teinteAConfirmer = null;

    /** Le champ du formulaire de la palette pour chaque champ nommé par CouleurRefusee. */
    private const CHAMPS_COULEUR = ['code' => 'couleurCode', 'nom' => 'couleurNom', 'hex' => 'couleurHex'];

    public function creer(BaseService $bases): void
    {
        $this->authorize('create', Base::class);
        $this->retour = null;

        $this->validate([
            'couleurChemiseId' => ['required', 'integer', Rule::exists('couleurs', 'id')],
            'couleurSecondaireId' => ['required', 'integer', Rule::exists('couleurs', 'id')],
            'detailCol' => ['required', Rule::enum(DetailCol::class)],
            'bandesCulotte' => ['required', Rule::in(['0', '1'])],
        ], attributes: [
            'couleurChemiseId' => 'couleur de la chemise',
            'couleurSecondaireId' => 'couleur du col, de la culotte, de la jupe et de la robe',
            'detailCol' => 'détail du col',
            'bandesCulotte' => 'bandes au bout de la culotte',
        ]);

        $creation = $bases->creerAvecBilan([
            'couleur_chemise_id' => (int) $this->couleurChemiseId,
            'couleur_secondaire_id' => (int) $this->couleurSecondaireId,
            'detail_col' => DetailCol::from($this->detailCol),
            'bandes_culotte' => $this->bandesCulotte === '1',
        ]);

        if (! $creation->creee) {
            // Double envoi, ou combinaison déjà là : le service n'a rien écrit.
            $this->addError('combinaison', "Cette combinaison est déjà la base {$creation->base->code} : rien n'a été créé.");

            return;
        }

        $this->retour = "Base {$creation->base->code} créée : ".self::bilan($creation->nouvelles, $creation->reutilisees).'.';

        // Le formulaire se vide : la base créée apparaît dans « Bases existantes ».
        $this->reset('couleurChemiseId', 'couleurSecondaireId', 'detailCol', 'bandesCulotte');
    }

    /** Ajoute une couleur à la palette, ou enregistre la couleur en cours de modification. */
    public function enregistrerCouleur(CouleurService $palette): void
    {
        $this->enregistrer($palette, teinteConfirmee: false);
    }

    /** Enregistre la couleur en cours de modification, sa nouvelle teinte confirmée. */
    public function confirmerTeinte(CouleurService $palette): void
    {
        $this->enregistrer($palette, teinteConfirmee: true);
    }

    private function enregistrer(CouleurService $palette, bool $teinteConfirmee): void
    {
        $couleur = $this->couleurModifiee !== null ? Couleur::query()->findOrFail($this->couleurModifiee) : null;
        $this->authorize($couleur ? 'update' : 'create', $couleur ?? Couleur::class);
        $this->retourCouleur = null;
        $this->teinteAConfirmer = null;

        $this->validate([
            'couleurCode' => ['required', 'string', 'max:10'],
            'couleurNom' => ['required', 'string', 'max:255'],
            'couleurHex' => ['required', 'string', 'max:20'],
        ], attributes: ['couleurCode' => 'code', 'couleurNom' => 'nom', 'couleurHex' => 'teinte']);

        try {
            $enregistree = $couleur
                ? $palette->modifier($couleur, $this->couleurCode, $this->couleurNom, $this->couleurHex, $teinteConfirmee)
                : $palette->creer($this->couleurCode, $this->couleurNom, $this->couleurHex);
        } catch (CouleurRefusee $refus) {
            $this->addError(self::CHAMPS_COULEUR[$refus->champ] ?? 'couleur', $refus->getMessage());

            return;
        } catch (TeinteAConfirmer $question) {
            // Rien n'est écrit : l'écran montre la portée du changement et attend la confirmation.
            $this->teinteAConfirmer = $question->getMessage();

            return;
        }

        $this->annulerCouleur();
        $this->retourCouleur = ($couleur ? 'Couleur modifiée : ' : 'Couleur ajoutée : ')."{$enregistree->nom} ({$enregistree->code}).";
    }

    /** Charge une couleur dans le formulaire de la palette. */
    public function modifierCouleur(int $id): void
    {
        $couleur = Couleur::query()->findOrFail($id);
        $this->authorize('update', $couleur);

        $this->annulerCouleur();
        $this->retourCouleur = null;
        $this->couleurModifiee = $couleur->id;
        $this->couleurCode = $couleur->code;
        $this->couleurNom = $couleur->nom;
        $this->couleurHex = $couleur->hex;
    }

    /** Revient à l'ajout d'une couleur, formulaire vide. */
    public function annulerCouleur(): void
    {
        $this->reset('couleurModifiee', 'couleurCode', 'couleurNom', 'couleurHex', 'teinteAConfirmer');
        $this->resetErrorBag(['couleurCode', 'couleurNom', 'couleurHex', 'couleur']);
    }

    public function supprimerCouleur(int $id, CouleurService $palette): void
    {
        $couleur = Couleur::query()->findOrFail($id);
        $this->authorize('delete', $couleur);
        $this->retourCouleur = null;

        try {
            $palette->supprimer($couleur);
        } catch (CouleurRefusee $refus) {
            $this->addError('couleur', $refus->getMessage());

            return;
        }

        $this->annulerCouleur();
        $this->retourCouleur = "Couleur supprimée : {$couleur->nom} ({$couleur->code}).";

        // Une couleur supprimée ne reste pas choisie dans le formulaire de la base.
        foreach (['couleurChemiseId', 'couleurSecondaireId'] as $choix) {
            if ((int) $this->{$choix} === $couleur->id) {
                $this->{$choix} = null;
            }
        }
    }

    /**
     * « 3 nouvelles références, 2 réutilisées (CUL-GRI, JUP-GRI) ».
     *
     * @param  list<string>  $nouvelles
     * @param  list<string>  $reutilisees
     */
    private static function bilan(array $nouvelles, array $reutilisees): string
    {
        $morceaux = [];

        if ($nouvelles !== []) {
            $morceaux[] = count($nouvelles) === 1 ? '1 nouvelle référence' : count($nouvelles).' nouvelles références';
        }

        if ($reutilisees !== []) {
            $morceaux[] = (count($reutilisees) === 1 ? '1 réutilisée' : count($reutilisees).' réutilisées')
                .' ('.implode(', ', $reutilisees).')';
        }

        return implode(', ', $morceaux);
    }

    public function render(BaseService $bases, CouleurService $palette, LibellePiece $libelles): View
    {
        $couleurs = Couleur::query()->orderBy('id')->get();
        $peutCreer = Gate::allows('create', Base::class);
        $apercu = $peutCreer ? $this->apercu($bases, $couleurs) : null;
        $couleurEnCours = $this->couleurModifiee !== null ? $couleurs->firstWhere('id', $this->couleurModifiee) : null;

        return view('livewire.combinaisons', [
            'bases' => Base::query()->with('couleurChemise', 'couleurSecondaire')->orderBy('id')->get(),
            'couleurs' => $couleurs,
            'detailsCol' => DetailCol::cases(),
            'peutCreer' => $peutCreer,
            'apercu' => $apercu,
            'libelles' => $apercu
                ? array_map(fn ($reference) => $libelles->pour($reference->piece, detaille: true), $apercu->references)
                : [],
            'codeAttribue' => $apercu?->code ?? ($peutCreer ? $bases->prochainCode() : null),
            'peutGererCouleurs' => Gate::allows('create', Couleur::class),
            'couleurEnCours' => $couleurEnCours,
            // « utilisée par les bases B1, B4 » : le code est figé et la suppression impossible.
            'usageCouleur' => $couleurEnCours ? $palette->usage($couleurEnCours) : null,
        ]);
    }

    /**
     * L'aperçu de la combinaison choisie, dès que les deux couleurs le sont. Une valeur qui ne
     * correspond à rien (couleur inconnue) ne donne pas d'aperçu : la validation le dira à l'envoi.
     *
     * @param  Collection<int, Couleur>  $couleurs
     */
    private function apercu(BaseService $bases, Collection $couleurs): ?ApercuDeBase
    {
        $chemise = $couleurs->firstWhere('id', (int) $this->couleurChemiseId);
        $secondaire = $couleurs->firstWhere('id', (int) $this->couleurSecondaireId);
        $detailCol = DetailCol::tryFrom($this->detailCol);

        if (! $chemise || ! $secondaire || ! $detailCol) {
            return null;
        }

        return $bases->apercu($chemise, $secondaire, $detailCol, $this->bandesCulotte === '1');
    }
}
