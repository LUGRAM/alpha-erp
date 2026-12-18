<?php

namespace App\Domain;

use App\Domain\Planification\CellulePlanification;
use App\Domain\Planification\GrillePlanification;
use App\Domain\Planification\LignePlanification;
use App\Domain\Planification\PlusFortReste;
use App\Enums\CoteRobe;
use App\Enums\MotifAjustement;
use App\Enums\TenueFilles;
use App\Models\Ajustement;
use App\Models\Base;
use App\Models\Parametre;
use App\Models\Piece;
use App\Models\Taille;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Le besoin en pièces, par pièce et par taille (domain.md sections 4 et 5), et le journal des
 * ajustements. Tout se calcule à la lecture, par des requêtes agrégées : rien n'est stocké hors du
 * journal des ajustements.
 */
class PlanificationService
{
    public function __construct(private readonly ReferenceGenerator $references = new ReferenceGenerator) {}

    /**
     * Besoin calculé de chaque pièce, toutes écoles confondues et avant répartition par taille :
     * les élèves qui la portent × `pieces_par_eleve`. Les pièces sans besoin sont absentes.
     *
     * @return array<int, int> id de la pièce => quantité
     */
    public function quantitesCalculees(): array
    {
        $piecesParEleve = Parametre::courant()->pieces_par_eleve;

        // Une requête agrégée : les effectifs par base et par tenue des filles, quel que soit le nombre d'écoles.
        $groupes = DB::table('ecoles')
            ->selectRaw('base_id, tenue_filles, SUM(effectif_garcons) AS garcons, SUM(effectif_filles) AS filles')
            ->groupBy('base_id', 'tenue_filles')
            ->get();

        if ($groupes->isEmpty()) {
            return [];
        }

        $bases = Base::query()
            ->with(['couleurChemise', 'couleurSecondaire'])
            ->findMany($groupes->pluck('base_id')->unique())
            ->keyBy('id');

        /** @var array<string, int> $eleves référence => nombre d'élèves qui la portent */
        $eleves = [];

        foreach ($groupes as $groupe) {
            $garcons = (int) $groupe->garcons;
            $filles = (int) $groupe->filles;

            $tenue = $this->piecesDeLaTenue($bases[$groupe->base_id], TenueFilles::from($groupe->tenue_filles));

            foreach ($tenue as $reference => $porteurs) {
                $eleves[$reference] = ($eleves[$reference] ?? 0)
                    + ($porteurs['garcons'] ? $garcons : 0)
                    + ($porteurs['filles'] ? $filles : 0);
            }
        }

        $ids = Piece::query()->whereIn('reference', array_keys($eleves))->pluck('id', 'reference');

        $quantites = [];
        foreach ($eleves as $reference => $nombre) {
            if ($nombre === 0) {
                continue;
            }

            $id = $ids[$reference] ?? throw new LogicException(
                "La pièce {$reference} n'existe pas : une base doit être créée par BaseService, qui génère ses pièces."
            );

            $quantites[$id] = $nombre * $piecesParEleve;
        }

        return $quantites;
    }

    /**
     * Les pièces d'une base pour une tenue des filles, et qui les porte (domain.md section 4) : les
     * garçons ont la chemise et la culotte ; les filles en jupe ont la chemise des garçons et la jupe ;
     * les filles en robe n'ont que la robe, devant ou derrière. C'est la seule place de cette règle.
     *
     * @return array<string, array{garcons: bool, filles: bool}> référence => qui la porte, dans l'ordre chemise, culotte, jupe ou robe
     */
    public function piecesDeLaTenue(Base $base, TenueFilles $tenue): array
    {
        $references = $this->referencesDeLaBase($base);

        $garconsSeuls = ['garcons' => true, 'filles' => false];
        $fillesSeules = ['garcons' => false, 'filles' => true];

        return match ($tenue) {
            TenueFilles::Jupe => [
                $references['chemise'] => ['garcons' => true, 'filles' => true],
                $references['culotte'] => $garconsSeuls,
                $references['jupe'] => $fillesSeules,
            ],
            TenueFilles::RobeDevant => [
                $references['chemise'] => $garconsSeuls,
                $references['culotte'] => $garconsSeuls,
                $references['robeDevant'] => $fillesSeules,
            ],
            TenueFilles::RobeDerriere => [
                $references['chemise'] => $garconsSeuls,
                $references['culotte'] => $garconsSeuls,
                $references['robeDerriere'] => $fillesSeules,
            ],
        };
    }

    /**
     * Répartit une quantité entre les tailles, avec les pourcentages de répartition et la méthode du
     * plus fort reste : la somme des tailles égale exactement la quantité.
     *
     * @return array<string, int> code de taille (N0 à N5) => quantité
     */
    public function repartir(int $quantite): array
    {
        $tailles = Taille::query()->orderBy('ordre')->get();
        $parTaille = PlusFortReste::repartir($quantite, $this->poidsParTaille($tailles));

        $parCode = [];
        foreach ($tailles as $taille) {
            $parCode[$taille->code] = $parTaille[$taille->id];
        }

        return $parCode;
    }

    /**
     * La grille pièce × taille : besoin calculé réparti par taille (plus fort reste), plus ajustements.
     * Elle liste les pièces qui ont un besoin calculé ou un ajustement. Le nombre de requêtes ne dépend
     * ni du nombre d'écoles ni de celui des ajustements.
     */
    public function grille(): GrillePlanification
    {
        $tailles = Taille::query()->orderBy('ordre')->get();

        if ($tailles->isEmpty()) {
            return new GrillePlanification([], []);
        }

        $poids = $this->poidsParTaille($tailles);

        $calculees = $this->quantitesCalculees();
        $ajustements = $this->ajustementsParCellule();

        $pieces = Piece::query()
            ->whereIn('id', array_unique([...array_keys($calculees), ...array_keys($ajustements)]))
            ->orderBy('type')
            ->orderBy('reference')
            ->get();

        $lignes = [];

        foreach ($pieces as $piece) {
            // La répartition s'applique au total agrégé de la pièce (toutes écoles), pas école par école.
            $parTaille = PlusFortReste::repartir($calculees[$piece->id] ?? 0, $poids);

            $cellules = [];
            foreach ($tailles as $taille) {
                $cellules[$taille->code] = new CellulePlanification(
                    calcule: $parTaille[$taille->id],
                    ajustement: $ajustements[$piece->id][$taille->id] ?? 0,
                );
            }

            $lignes[] = new LignePlanification($piece, $cellules);
        }

        return new GrillePlanification($tailles->all(), $lignes);
    }

    /**
     * Le planifié d'une seule case : même valeur que celle de la grille, sans construire toute la grille.
     * Sert au contrôle de dépassement des entrées en finitions (MouvementService).
     */
    public function planifie(Piece $piece, Taille $taille): int
    {
        $poids = $this->poidsParTaille(Taille::query()->orderBy('ordre')->get());

        // La répartition d'une taille dépend du total de la pièce et des restes de toutes les tailles.
        $parTaille = PlusFortReste::repartir($this->quantitesCalculees()[$piece->id] ?? 0, $poids);

        $ajustement = (int) DB::table('ajustements')
            ->where('piece_id', $piece->id)
            ->where('taille_id', $taille->id)
            ->sum('delta');

        return $parTaille[$taille->id] + $ajustement;
    }

    /**
     * Ajoute une écriture au journal des ajustements : une variation signée du planifié d'une pièce
     * et d'une taille. Pour corriger une erreur, on écrit l'ajustement opposé : le journal ne se modifie pas.
     *
     * Le droit d'ajuster (AjustementPolicy) se vérifie avant, dans le composant ou le contrôleur.
     */
    public function ajuster(
        Piece $piece,
        Taille $taille,
        int $delta,
        MotifAjustement $motif,
        User $auteur,
        ?string $commentaire = null,
    ): Ajustement {
        if ($delta === 0) {
            throw new InvalidArgumentException('Un ajustement nul ne change rien : indiquez une variation non nulle.');
        }

        return Ajustement::create([
            'piece_id' => $piece->id,
            'taille_id' => $taille->id,
            'delta' => $delta,
            'motif' => $motif,
            'commentaire' => $commentaire,
            'auteur_id' => $auteur->id,
        ]);
    }

    /**
     * Le journal des ajustements, du plus récent au plus ancien.
     *
     * @return Collection<int, Ajustement>
     */
    public function historique(?Piece $piece = null, int $limite = 50): Collection
    {
        return Ajustement::query()
            ->with(['piece', 'taille', 'auteur'])
            ->when($piece, fn ($requete) => $requete->where('piece_id', $piece->id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limite)
            ->get();
    }

    /**
     * Les pourcentages de répartition sont des poids relatifs, pris en centièmes de pourcent pour
     * calculer en entiers.
     *
     * @param  Collection<int, Taille>  $tailles  dans l'ordre des tailles
     * @return array<int, int> id de taille => poids
     */
    private function poidsParTaille(Collection $tailles): array
    {
        return $tailles
            ->mapWithKeys(fn (Taille $taille) => [$taille->id => (int) round(((float) $taille->repartition_defaut) * 100)])
            ->all();
    }

    /**
     * Somme des ajustements par pièce et par taille (une requête agrégée). Les cases dont les
     * ajustements s'annulent sont écartées : elles ne changent rien au planifié.
     *
     * @return array<int, array<int, int>> id de pièce => id de taille => somme
     */
    private function ajustementsParCellule(): array
    {
        $cellules = [];

        $lignes = DB::table('ajustements')
            ->selectRaw('piece_id, taille_id, SUM(delta) AS delta')
            ->groupBy('piece_id', 'taille_id')
            ->havingRaw('SUM(delta) <> 0')
            ->get();

        foreach ($lignes as $ligne) {
            $cellules[(int) $ligne->piece_id][(int) $ligne->taille_id] = (int) $ligne->delta;
        }

        return $cellules;
    }

    /**
     * Les références des cinq pièces d'une base, dérivées par ReferenceGenerator (la base n'en stocke aucune).
     *
     * @return array{chemise: string, culotte: string, jupe: string, robeDevant: string, robeDerriere: string}
     */
    private function referencesDeLaBase(Base $base): array
    {
        $chemise = $base->couleurChemise;
        $secondaire = $base->couleurSecondaire;

        return [
            'chemise' => $this->references->chemise($chemise, $secondaire, $base->detail_col),
            'culotte' => $this->references->culotte($secondaire, $base->bandes_culotte, $chemise),
            'jupe' => $this->references->jupe($secondaire),
            'robeDevant' => $this->references->robe($secondaire, $chemise, CoteRobe::Devant),
            'robeDerriere' => $this->references->robe($secondaire, $chemise, CoteRobe::Derriere),
        ];
    }
}
