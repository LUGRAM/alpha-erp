<?php

namespace App\Domain;

use App\Domain\Lectures\AlerteCouverture;
use App\Domain\Lectures\ApercuModificationEcole;
use App\Domain\Lectures\BaseEtSesEcoles;
use App\Domain\Lectures\Bilan;
use App\Domain\Lectures\BilanDeCase;
use App\Domain\Lectures\Cadences;
use App\Domain\Lectures\FicheEcole;
use App\Domain\Lectures\JoursTravailles;
use App\Domain\Lectures\LectureEcoles;
use App\Domain\Lectures\LectureFinitions;
use App\Domain\Lectures\LectureStock;
use App\Domain\Lectures\LigneBilan;
use App\Domain\Lectures\LigneDeTenue;
use App\Domain\Lectures\MouvementRecent;
use App\Domain\Lectures\PieceDeLEcole;
use App\Domain\Lectures\PieceModifiee;
use App\Domain\Lectures\PiecePartagee;
use App\Domain\Lectures\TableauDeBord;
use App\Domain\Mouvements\CumulsSql;
use App\Domain\Planification\Coefficients;
use App\Enums\TenueFilles;
use App\Enums\TypeMouvement;
use App\Enums\TypePiece;
use App\Models\Base;
use App\Models\Ecole;
use App\Models\Mouvement;
use App\Models\Parametre;
use App\Models\Piece;
use App\Models\Taille;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Les lectures des écrans Stock, Finitions, Tableau de bord, Écoles et Fiche école (domain.md sections 5 et 8).
 *
 * Tout est calculé à la lecture depuis les journaux (`mouvements`, `ajustements`) et les écoles : rien
 * n'est stocké. Chaque lecture s'appuie sur des requêtes agrégées, en nombre fixe quel que soit le
 * nombre de mouvements. Une lecture ne modifie rien.
 */
class LectureService
{
    /** Cadence de stockage : les stockages des cinq derniers jours travaillés ÷ 5 (domain.md section 5). */
    private const JOURS_DE_CADENCE = 5;

    public function __construct(private readonly PlanificationService $planification) {}

    /**
     * Le planifié, le reçu et le stocké de chaque pièce et de chaque taille. Il liste les pièces qui ont
     * un planifié (besoin calculé ou ajustement) ou des mouvements : une pièce reçue sans être planifiée
     * (planifié nul) y figure, pour que rien de ce qui est en finitions ou en stock ne disparaisse.
     *
     * @param  bool  $avecInactives  ajouter les pièces à planifié nul et sans mouvement, masquées sinon
     */
    public function bilan(bool $avecInactives = false): Bilan
    {
        $grille = $this->planification->grille();

        if ($grille->tailles === []) {
            return new Bilan([], []);
        }

        // Le reçu et le stocké de chaque case : une seule requête agrégée sur tout le journal. Elle part des
        // pièces, donc une pièce sans mouvement a une ligne sans taille : on sait ainsi combien il y en a.
        /** @var array<int, array<int, array{int, int}>> $mouvements pièce => taille => [reçu, stocké] */
        $mouvements = [];
        $connues = [];
        $cumuls = DB::table('pieces')
            ->leftJoinSub(
                DB::table('mouvements')
                    ->selectRaw('piece_id, taille_id, '.CumulsSql::RECU.' AS recu, '.CumulsSql::STOCKE.' AS stocke')
                    ->groupBy('piece_id', 'taille_id'),
                'cumuls', 'cumuls.piece_id', '=', 'pieces.id',
            )
            ->get(['pieces.id AS piece_id', 'taille_id', 'recu', 'stocke']);

        foreach ($cumuls as $cumul) {
            $connues[(int) $cumul->piece_id] = true;

            if ($cumul->taille_id !== null) {
                $mouvements[(int) $cumul->piece_id][(int) $cumul->taille_id] = [(int) $cumul->recu, (int) $cumul->stocke];
            }
        }

        $pieces = [];
        $planifies = [];
        foreach ($grille->lignes as $ligne) {
            // Des ajustements qui s'annulent laissent une ligne à zéro : sans mouvement, la pièce est inactive.
            $planifiee = array_filter($ligne->cellules, fn ($cellule) => $cellule->planifie() !== 0) !== [];
            if (! $planifiee && ! isset($mouvements[$ligne->piece->id])) {
                continue;
            }

            $pieces[$ligne->piece->id] = $ligne->piece;
            $planifies[$ligne->piece->id] = $ligne->cellules;
        }

        $manquantes = array_diff(array_keys($avecInactives ? $connues : $mouvements), array_keys($pieces));
        if ($manquantes !== []) {
            foreach (Piece::query()->whereIn('id', $manquantes)->get() as $piece) {
                $pieces[$piece->id] = $piece;
            }
        }

        $triees = array_values($pieces);
        usort($triees, fn (Piece $a, Piece $b) => [$a->type->value, $a->reference] <=> [$b->type->value, $b->reference]);

        $lignes = [];
        foreach ($triees as $piece) {
            $cases = [];

            foreach ($grille->tailles as $taille) {
                [$recu, $stocke] = $mouvements[$piece->id][$taille->id] ?? [0, 0];

                $cases[$taille->code] = new BilanDeCase(
                    planifie: isset($planifies[$piece->id]) ? $planifies[$piece->id][$taille->code]->planifie() : 0,
                    recu: $recu,
                    stocke: $stocke,
                );
            }

            $lignes[] = new LigneBilan($piece, $cases);
        }

        return new Bilan($grille->tailles, $lignes, masquees: count($connues) - count($lignes));
    }

    /** La page Stock : le bilan par pièce et le dernier stockage. */
    public function stock(bool $avecInactives = false): LectureStock
    {
        $dernierStockage = Mouvement::query()
            ->with(['piece', 'taille'])
            ->where('type', TypeMouvement::Stockage->value)
            ->orderByDesc('id')
            ->first();

        return new LectureStock($this->bilan($avecInactives), $dernierStockage, Parametre::courant()->seuil_couverture_faible);
    }

    /**
     * La page Finitions : le bilan par pièce, les cadences et les derniers mouvements.
     *
     * @param  CarbonInterface|null  $aujourdhui  le jour de référence des cadences ; aujourd'hui par défaut
     */
    public function finitions(?CarbonInterface $aujourdhui = null, int $limiteMouvements = 10, bool $avecInactives = false): LectureFinitions
    {
        $bilan = $this->bilan($avecInactives);

        return new LectureFinitions(
            bilan: $bilan,
            cadences: $this->cadences($this->jour($aujourdhui), $bilan->total(), Parametre::courant()),
            derniersMouvements: $this->derniersMouvements($bilan, $limiteMouvements),
        );
    }

    /**
     * Le tableau de bord : stocké, charge restante dont en finitions, cadences, effectif, avancement par
     * type de pièce, et alertes de couverture faible et de dépassement.
     *
     * @param  CarbonInterface|null  $aujourdhui  le jour de référence des cadences ; aujourd'hui par défaut
     */
    public function tableauDeBord(?CarbonInterface $aujourdhui = null): TableauDeBord
    {
        $parametre = Parametre::courant();
        $bilan = $this->bilan();
        $total = $bilan->total();

        $ecoles = DB::table('ecoles')
            ->selectRaw('COALESCE(SUM(effectif_garcons + effectif_filles), 0) AS eleves, COUNT(*) AS ecoles')
            ->first();

        return new TableauDeBord(
            total: $total,
            parType: $bilan->parType(),
            cadences: $this->cadences($this->jour($aujourdhui), $total, $parametre),
            effectifTotal: (int) $ecoles->eleves,
            nombreEcoles: (int) $ecoles->ecoles,
            alertesCouverture: $this->alertesCouverture($bilan, $parametre->seuil_couverture_faible),
            depassements: $bilan->depassements(),
            seuilCouvertureFaible: $parametre->seuil_couverture_faible,
            rentreeDesClasses: $parametre->date_rentree_classes ? CarbonImmutable::instance($parametre->date_rentree_classes) : null,
        );
    }

    /**
     * La fiche d'une école : effectifs, pièces à produire par taille, qui porte quoi, et les autres écoles
     * qui partagent chaque pièce.
     *
     * La répartition par taille s'applique à la quantité de l'école, par la méthode du plus fort reste : la
     * somme des tailles égale le total de la pièce pour l'école. Pour une pièce partagée, la somme des écoles
     * peut donc différer de quelques unités de la grille de planification, qui arrondit et répartit le total
     * agrégé de la pièce (domain.md section 5).
     */
    public function ficheEcole(Ecole $ecole): FicheEcole
    {
        $coefficients = Parametre::courant()->coefficients();

        $ecoles = Ecole::query()->with(['base.couleurChemise', 'base.couleurSecondaire'])->get();
        $cible = $ecoles->firstWhere('id', $ecole->id)
            ?? throw new LogicException("L'école {$ecole->nom} n'est pas enregistrée.");

        $consommations = $this->consommations($ecoles, $coefficients);

        /** @var array<string, list<Ecole>> $partageurs référence => les autres écoles qui la consomment */
        $partageurs = [];
        foreach ($ecoles as $uneEcole) {
            if ($uneEcole->id === $cible->id) {
                continue;
            }

            foreach (array_keys($consommations[$uneEcole->id]) as $reference) {
                $partageurs[$reference][] = $uneEcole;
            }
        }

        $mesPieces = $consommations[$cible->id];
        ksort($mesPieces, SORT_STRING);   // le type d'abord (CHE, CUL, JUP, ROB), puis la référence

        // La tenue contient toutes les pièces consommées, et aussi celles d'un groupe absent (aucune fille).
        $tenue = $this->planification->piecesDeLaTenue($cible->base, $cible->tenue_filles);
        $modeles = Piece::query()->whereIn('reference', array_keys($tenue))->get()->keyBy('reference');
        $modele = fn (string $reference): Piece => $modeles[$reference] ?? throw new LogicException(
            "La pièce {$reference} n'existe pas : une base doit être créée par BaseService, qui génère ses pièces."
        );

        $lignesDeTenue = [];
        foreach ([LigneDeTenue::GARCONS, LigneDeTenue::FILLES] as $groupe) {
            foreach ($tenue as $reference => $porteurs) {
                if ($porteurs[$groupe]) {
                    $lignesDeTenue[] = new LigneDeTenue(
                        groupe: $groupe,
                        piece: $modele($reference),
                        commeLesGarcons: $groupe === LigneDeTenue::FILLES && $porteurs[LigneDeTenue::GARCONS],
                    );
                }
            }
        }

        $pieces = [];
        foreach ($mesPieces as $reference => $consommation) {
            $pieces[] = new PieceDeLEcole(
                piece: $modele($reference),
                portePar: array_keys(array_filter($consommation['porteurs'])),
                total: $consommation['quantite'],
                parTaille: $this->planification->repartir($consommation['quantite']),
                autresEcoles: $partageurs[$reference] ?? [],
            );
        }

        return new FicheEcole(
            ecole: $cible,
            tailles: Taille::query()->orderBy('ordre')->get()->all(),
            effectif: $cible->effectif_garcons + $cible->effectif_filles,
            garcons: $cible->effectif_garcons,
            filles: $cible->effectif_filles,
            piecesAProduire: array_sum(array_column($mesPieces, 'quantite')),
            pieces: $pieces,
            tenue: $lignesDeTenue,
        );
    }

    /**
     * Ce que changeraient, pour une école, ces effectifs, cette base et cette tenue des filles : les pièces dont sa
     * quantité change, avant et après, et pour chacune ce que l'atelier en a déjà reçu face à son nouveau
     * planifié (toutes écoles et ajustements compris). Rien n'est modifié.
     */
    public function apercuModification(Ecole $ecole, int $garcons, int $filles, Base $base, TenueFilles $tenue): ApercuModificationEcole
    {
        $coefficients = Parametre::courant()->coefficients();
        $actuelle = Ecole::query()->with(['base.couleurChemise', 'base.couleurSecondaire'])->findOrFail($ecole->id);
        $base->loadMissing(['couleurChemise', 'couleurSecondaire']);

        $avant = $this->consommationDeLEcole($actuelle, $coefficients);
        $apres = $this->consommation($base, $tenue, $garcons, $filles, $coefficients);

        $quantite = fn (array $consommation, string $reference): int => $consommation[$reference]['quantite'] ?? 0;
        $changees = array_filter(
            array_unique([...array_keys($avant), ...array_keys($apres)]),
            fn (string $reference) => $quantite($avant, $reference) !== $quantite($apres, $reference),
        );
        sort($changees, SORT_STRING);   // le type d'abord (CHE, CUL, JUP, ROB), puis la référence

        $bilan = $changees === [] ? null : $this->bilan();
        $effectifs = $changees === [] ? [] : $this->planification->effectifsParReference();
        $modeles = Piece::query()->whereIn('reference', $changees)->get()->keyBy('reference');

        $pieces = [];
        foreach ($changees as $reference) {
            $total = $bilan?->ligne($reference)?->total() ?? BilanDeCase::vide();

            // Le planifié arrondit le total des écoles, pas chaque école : son écart se calcule sur ce total.
            $type = TypePiece::deLaReference($reference);
            $effectif = $effectifs[$reference] ?? 0;
            $effectifApres = $effectif - ($avant[$reference]['effectif'] ?? 0) + ($apres[$reference]['effectif'] ?? 0);
            $ecart = $coefficients->quantite($effectifApres, $type) - $coefficients->quantite($effectif, $type);

            $pieces[] = new PieceModifiee(
                piece: $modeles[$reference] ?? throw new LogicException(
                    "La pièce {$reference} n'existe pas : une base doit être créée par BaseService, qui génère ses pièces."
                ),
                avant: $quantite($avant, $reference),
                apres: $quantite($apres, $reference),
                recu: $total->recu,
                // Le planifié d'une pièce est la somme de ses tailles : seule la part de l'école change.
                planifieApres: $total->planifie + $ecart,
            );
        }

        return new ApercuModificationEcole(
            piecesAvant: array_sum(array_column($avant, 'quantite')),
            piecesApres: array_sum(array_column($apres, 'quantite')),
            pieces: $pieces,
        );
    }

    /**
     * L'écran Écoles et effectifs : chaque école avec sa base et sa tenue, les totaux des effectifs, les
     * bases avec les écoles qui les ont reçues, et les pièces que portent au moins deux écoles (une pièce
     * est portée par une école quand elle en consomme au moins une, domain.md section 4).
     */
    public function ecoles(): LectureEcoles
    {
        $ecoles = Ecole::query()->with(['base.couleurChemise', 'base.couleurSecondaire'])->orderBy('nom')->get();
        $consommations = $this->consommations($ecoles, Parametre::courant()->coefficients());

        /** @var array<string, list<Ecole>> $porteuses référence => les écoles qui la portent, par nom */
        $porteuses = [];
        foreach ($ecoles as $ecole) {
            foreach (array_keys($consommations[$ecole->id]) as $reference) {
                $porteuses[$reference][] = $ecole;
            }
        }

        $partagees = array_filter($porteuses, fn (array $parEcole) => count($parEcole) > 1);
        ksort($partagees, SORT_STRING);   // le type d'abord (CHE, CUL, JUP, ROB), puis la référence
        $modeles = Piece::query()->whereIn('reference', array_keys($partagees))->get()->keyBy('reference');

        $piecesPartagees = [];
        foreach ($partagees as $reference => $parEcole) {
            $piecesPartagees[] = new PiecePartagee(
                piece: $modeles[$reference] ?? throw new LogicException(
                    "La pièce {$reference} n'existe pas : une base doit être créée par BaseService, qui génère ses pièces."
                ),
                ecoles: $parEcole,
            );
        }

        $ecolesParBase = $ecoles->groupBy('base_id');

        return new LectureEcoles(
            ecoles: $ecoles->all(),
            garcons: (int) $ecoles->sum('effectif_garcons'),
            filles: (int) $ecoles->sum('effectif_filles'),
            bases: Base::query()->with(['couleurChemise', 'couleurSecondaire'])->orderBy('id')->get()
                ->map(fn (Base $base) => new BaseEtSesEcoles($base, $ecolesParBase->get($base->id, collect())->values()->all()))
                ->all(),
            piecesPartagees: $piecesPartagees,
        );
    }

    /**
     * Ce que consomme chaque école, indexé par l'identifiant de l'école.
     *
     * @param  Collection<int, Ecole>  $ecoles
     * @return array<int, array<string, array{porteurs: array{garcons: bool, filles: bool}, effectif: int, quantite: int}>>
     */
    private function consommations(Collection $ecoles, Coefficients $coefficients): array
    {
        $consommations = [];
        foreach ($ecoles as $ecole) {
            $consommations[$ecole->id] = $this->consommationDeLEcole($ecole, $coefficients);
        }

        return $consommations;
    }

    /**
     * Ce que consomme une école : pour chaque pièce de sa tenue, qui la porte et en quelle quantité
     * (effectif concerné × coefficient de production du type). Les pièces à quantité nulle sont absentes.
     *
     * @return array<string, array{porteurs: array{garcons: bool, filles: bool}, effectif: int, quantite: int}>
     */
    private function consommationDeLEcole(Ecole $ecole, Coefficients $coefficients): array
    {
        return $this->consommation($ecole->base, $ecole->tenue_filles, $ecole->effectif_garcons, $ecole->effectif_filles, $coefficients);
    }

    /**
     * Ce que consommeraient ces effectifs avec cette base et cette tenue des filles (voir consommationDeLEcole).
     *
     * @return array<string, array{porteurs: array{garcons: bool, filles: bool}, effectif: int, quantite: int}>
     */
    private function consommation(Base $base, TenueFilles $tenue, int $garcons, int $filles, Coefficients $coefficients): array
    {
        $consommation = [];

        foreach ($this->planification->piecesDeLaTenue($base, $tenue) as $reference => $porteurs) {
            $effectif = ($porteurs['garcons'] ? $garcons : 0) + ($porteurs['filles'] ? $filles : 0);

            if ($effectif > 0) {
                $consommation[$reference] = [
                    // Qui la porte réellement : une école sans fille n'a pas de jupe, ni de filles qui portent la chemise.
                    'porteurs' => [
                        'garcons' => $porteurs['garcons'] && $garcons > 0,
                        'filles' => $porteurs['filles'] && $filles > 0,
                    ],
                    'effectif' => $effectif,
                    'quantite' => $coefficients->quantite($effectif, TypePiece::deLaReference($reference)),
                ];
            }
        }

        return $consommation;
    }

    /**
     * Les pièces dont la couverture est sous le seuil des paramètres, de la plus faible à la moins faible.
     * Une pièce sans planifié n'a pas de couverture : elle ne déclenche jamais d'alerte.
     *
     * @return list<AlerteCouverture>
     */
    private function alertesCouverture(Bilan $bilan, int $seuil): array
    {
        $alertes = [];

        foreach ($bilan->lignes as $ligne) {
            $total = $ligne->total();

            if ($total->couvertureSousLe($seuil)) {
                $alertes[] = new AlerteCouverture($ligne->piece, $total->couverture(), $total->couverturePourcent());
            }
        }

        usort($alertes, fn (AlerteCouverture $a, AlerteCouverture $b) => $a->couverture <=> $b->couverture);

        return $alertes;
    }

    /**
     * Les cadences de stockage (domain.md section 5), en pièces par jour travaillé.
     *
     * Le jour d'un stockage est celui de la saisie sur l'appareil (`saisi_le`), pas celui de l'enregistrement :
     * une saisie faite hors ligne compte le jour où elle a eu lieu. Un stockage fait un vendredi ou un dimanche
     * ne tombe dans aucun jour travaillé : il compte dans le stock mais pas dans la cadence.
     *
     * Date de démarrage (décision du propriétaire, 18 décembre 2026) : les jours qui la précèdent sortent de
     * la fenêtre, pour que l'inventaire de départ ne gonfle pas la cadence. La moyenne porte alors sur les
     * jours restants de la fenêtre (moins de cinq les premiers jours), et vaut 0 avant le démarrage.
     */
    private function cadences(CarbonImmutable $jour, BilanDeCase $total, Parametre $parametre): Cadences
    {
        $demarrage = $parametre->date_demarrage ? CarbonImmutable::instance($parametre->date_demarrage)->startOfDay() : null;

        $fenetre = array_values(array_filter(
            JoursTravailles::derniers(self::JOURS_DE_CADENCE, $jour),
            fn (CarbonImmutable $jourTravaille) => $demarrage === null || $jourTravaille >= $demarrage,
        ));

        $stockes = 0;
        if ($fenetre !== []) {
            $parJour = DB::table('mouvements')
                ->whereBetween('saisi_le', [$fenetre[0]->startOfDay(), $fenetre[array_key_last($fenetre)]->endOfDay()])
                ->selectRaw('saisi_le::date AS jour, '.CumulsSql::STOCKE.' AS quantite')
                ->groupByRaw('saisi_le::date')
                ->pluck('quantite', 'jour');

            foreach ($fenetre as $jourTravaille) {
                $stockes += (int) ($parJour[$jourTravaille->toDateString()] ?? 0);
            }

            // Une correction compte le jour où elle est saisie : celle d'un stockage plus ancien que la
            // fenêtre ne doit pas donner une cadence négative.
            $stockes = max(0, $stockes);
        }

        $limite = $parametre->date_limite_stock ? CarbonImmutable::instance($parametre->date_limite_stock)->startOfDay() : null;
        $joursRestants = $limite ? JoursTravailles::restants($jour, $limite) : null;

        return new Cadences(
            stockage: $fenetre === [] ? 0.0 : (float) ($stockes / count($fenetre)),
            joursDeCadence: count($fenetre),
            requise: $joursRestants > 0 ? (float) (max(0, $total->chargeRestante()) / $joursRestants) : null,
            joursTravaillesRestants: $joursRestants,
            dateLimiteStock: $limite,
            dateDemarrage: $demarrage,
        );
    }

    /**
     * Les derniers mouvements enregistrés, du plus récent au plus ancien. Un mouvement est en dépassement
     * s'il s'agit d'une entrée en finitions après laquelle le reçu cumulé de sa case dépasse le planifié
     * (ajustements compris) : c'est l'entrée qui franchit le planifié, et celles qui la suivent.
     *
     * @return list<MouvementRecent>
     */
    private function derniersMouvements(Bilan $bilan, int $limite): array
    {
        // Le reçu cumulé de chaque case, mouvement après mouvement : une fonction de fenêtre sur le journal.
        $recents = DB::select(
            'SELECT id, recu_cumule FROM (
                SELECT id, '.CumulsSql::RECU.' OVER (PARTITION BY piece_id, taille_id ORDER BY id) AS recu_cumule
                FROM mouvements
             ) cumuls
             ORDER BY id DESC
             LIMIT ?',
            [$limite],
        );

        $mouvements = Mouvement::query()
            ->with(['piece', 'taille'])
            ->whereIn('id', array_map(fn (object $recent) => (int) $recent->id, $recents))
            ->get()
            ->keyBy('id');

        $derniers = [];
        foreach ($recents as $recent) {
            $mouvement = $mouvements[(int) $recent->id];
            $planifie = $bilan->ligne($mouvement->piece->reference)?->cases[$mouvement->taille->code]->planifie ?? 0;

            $derniers[] = new MouvementRecent(
                mouvement: $mouvement,
                depassement: $mouvement->type === TypeMouvement::EntreeFinitions && (int) $recent->recu_cumule > $planifie,
            );
        }

        return $derniers;
    }

    private function jour(?CarbonInterface $aujourdhui): CarbonImmutable
    {
        return CarbonImmutable::instance($aujourdhui ?? now())->startOfDay();
    }
}
