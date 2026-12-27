<?php

use App\Domain\Planification\GrillePlanification;
use App\Domain\Planification\LignePlanification;
use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Enums\TenueFilles;
use App\Models\Base;
use App\Models\Ecole;
use App\Models\Parametre;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Besoin calculé attendu, recopié de docs/seed-data.md : référence => [total, [N0 à N5]].
 */
function besoinCalculeAttendu(): array
{
    return [
        'CHE-AZU-COL-GRI' => [520, [52, 78, 104, 130, 94, 62]],
        'CUL-GRI' => [520, [52, 78, 104, 130, 94, 62]],
        'ROB-GRI-DET-AZU-DEV' => [530, [53, 80, 106, 132, 95, 64]],
        'CHE-MAY-COL-MAR' => [620, [62, 93, 124, 155, 112, 74]],
        'CUL-MAR' => [310, [31, 47, 62, 77, 56, 37]],
        'JUP-MAR' => [580, [58, 87, 116, 145, 104, 70]],
        'CHE-AZU-COL-MAR' => [540, [54, 81, 108, 135, 97, 65]],
        'CUL-MAR-BAN-AZU' => [270, [27, 41, 54, 67, 49, 32]],
        'CHE-BEI-CRA-MRO' => [215, [21, 32, 43, 54, 39, 26]],
        'CUL-MRO' => [215, [21, 32, 43, 54, 39, 26]],
        'ROB-MRO-DET-BEI-DER' => [215, [21, 32, 43, 54, 39, 26]],
    ];
}

/** Même tableau, au format d'un jeu de données Pest : une entrée par référence. */
function jeuBesoinCalculeAttendu(): array
{
    $jeu = [];

    foreach (besoinCalculeAttendu() as $reference => [$total, $tailles]) {
        $jeu[$reference] = [$reference, $total, $tailles];
    }

    return $jeu;
}

/** @return list<int> */
function planifieParTaille(LignePlanification $ligne): array
{
    return array_values(array_map(fn ($cellule) => $cellule->planifie(), $ligne->cellules));
}

/** @return list<int> */
function calculeParTaille(LignePlanification $ligne): array
{
    return array_values(array_map(fn ($cellule) => $cellule->calcule, $ligne->cellules));
}

/** @return list<string> */
function referencesDeLaGrille(GrillePlanification $grille): array
{
    return array_map(fn (LignePlanification $ligne) => $ligne->piece->reference, $grille->lignes);
}

/**
 * Besoin total par pièce pour des effectifs donnés, écrit ici à la main d'après domain.md section 4
 * (indépendamment du service) : clés A à D = écoles de démonstration, valeurs = [garçons, filles].
 * A : robes devant. B et D : jupes. C : robes derrière. Les pièces sans besoin sont absentes.
 */
function besoinAttenduParPiece(array $effectifs): array
{
    return array_filter([
        'CHE-AZU-COL-GRI' => $effectifs['A'][0],
        'CUL-GRI' => $effectifs['A'][0],
        'ROB-GRI-DET-AZU-DEV' => $effectifs['A'][1],
        'CHE-MAY-COL-MAR' => $effectifs['B'][0] + $effectifs['B'][1],
        'CUL-MAR' => $effectifs['B'][0],
        'JUP-MAR' => $effectifs['B'][1] + $effectifs['D'][1],
        'CHE-AZU-COL-MAR' => $effectifs['D'][0] + $effectifs['D'][1],
        'CUL-MAR-BAN-AZU' => $effectifs['D'][0],
        'CHE-BEI-CRA-MRO' => $effectifs['C'][0],
        'CUL-MRO' => $effectifs['C'][0],
        'ROB-MRO-DET-BEI-DER' => $effectifs['C'][1],
    ]);
}

function appliquerEffectifsDeDemonstration(array $effectifs): void
{
    $noms = ['A' => 'École A', 'B' => 'École B', 'C' => 'École C', 'D' => 'École D'];

    foreach ($effectifs as $cle => [$garcons, $filles]) {
        Ecole::where('nom', $noms[$cle])->update(['effectif_garcons' => $garcons, 'effectif_filles' => $filles]);
    }
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->service = app(PlanificationService::class);
});

it('calcule un total général de 4 535 avec les données de démonstration', function () {
    expect($this->service->grille()->totalGeneral())->toBe(4535);
});

it('ne liste que les pièces dont au moins un élève a besoin', function () {
    expect(referencesDeLaGrille($this->service->grille()))
        ->toEqualCanonicalizing(array_keys(besoinCalculeAttendu()));
});

it('calcule chaque case comme dans seed-data.md', function (string $reference, int $total, array $tailles) {
    $ligne = $this->service->grille()->ligne($reference);

    expect($ligne)->not->toBeNull()
        ->and($ligne->total())->toBe($total)
        ->and(planifieParTaille($ligne))->toBe($tailles);
})->with(jeuBesoinCalculeAttendu());

it('totalise par type et par taille', function () {
    $grille = $this->service->grille();

    // Par type : seed-data.md. Par taille : somme des colonnes du tableau de seed-data.md.
    expect($grille->totalParType())->toBe(['CHE' => 1895, 'CUL' => 1315, 'JUP' => 580, 'ROB' => 745])
        ->and($grille->totalParTaille())->toBe(['N0' => 452, 'N1' => 681, 'N2' => 907, 'N3' => 1133, 'N4' => 818, 'N5' => 544]);
});

it('regroupe les écoles qui partagent une pièce : la jupe bleu marine vaut 580', function () {
    $filles = (int) Ecole::whereIn('nom', ['École B', 'École D'])->sum('effectif_filles');

    expect($filles)->toBe(580)   // 310 (B) + 270 (D)
        ->and($this->service->grille()->ligne('JUP-MAR')->total())->toBe(580);
});

it('donne aux filles en jupe la même chemise qu\'aux garçons', function () {
    $grille = $this->service->grille();

    // École B : 310 garçons + 310 filles. École D : 270 + 270.
    expect($grille->ligne('CHE-MAY-COL-MAR')->total())->toBe(620)
        ->and($grille->ligne('CHE-AZU-COL-MAR')->total())->toBe(540);
});

it('ne donne aux filles en robe que leur robe', function () {
    $grille = $this->service->grille();

    expect($grille->ligne('CHE-AZU-COL-GRI')->total())->toBe(520)       // École A : les garçons seuls
        ->and($grille->ligne('ROB-GRI-DET-AZU-DEV')->total())->toBe(530)
        ->and($grille->ligne('ROB-GRI-DET-AZU-DER'))->toBeNull()        // A est en ROBE_DEV : pas de robe derrière
        ->and($grille->ligne('JUP-GRI'))->toBeNull()                    // aucune école B1 en jupe
        ->and($grille->ligne('CHE-BEI-CRA-MRO')->total())->toBe(215)    // École C : les garçons seuls
        ->and($grille->ligne('ROB-MRO-DET-BEI-DER')->total())->toBe(215);
});

it('suit la tenue des filles quand elle change', function (TenueFilles $tenue, array $attendu, array $absentes) {
    Ecole::where('nom', 'École A')->update(['tenue_filles' => $tenue->value]);

    $grille = $this->service->grille();

    $obtenu = [];
    foreach (array_keys($attendu) as $reference) {
        $obtenu[$reference] = $grille->ligne($reference)?->total();
    }
    $presentes = array_values(array_intersect($absentes, referencesDeLaGrille($grille)));

    expect($obtenu)->toBe($attendu)
        ->and($presentes)->toBe([]);   // aucune des pièces « absentes » ne figure dans la grille
})->with([
    'jupe' => [
        TenueFilles::Jupe,
        ['CHE-AZU-COL-GRI' => 1050, 'JUP-GRI' => 530],
        ['ROB-GRI-DET-AZU-DEV', 'ROB-GRI-DET-AZU-DER'],
    ],
    'robe devant' => [
        TenueFilles::RobeDevant,
        ['CHE-AZU-COL-GRI' => 520, 'ROB-GRI-DET-AZU-DEV' => 530],
        ['JUP-GRI', 'ROB-GRI-DET-AZU-DER'],
    ],
    'robe derrière' => [
        TenueFilles::RobeDerriere,
        ['CHE-AZU-COL-GRI' => 520, 'ROB-GRI-DET-AZU-DER' => 530],
        ['JUP-GRI', 'ROB-GRI-DET-AZU-DEV'],
    ],
]);

it('fait toujours égaler la somme des tailles au total de la pièce, quels que soient les effectifs', function () {
    mt_srand(2027);

    $cas = [
        ['A' => [0, 0], 'B' => [0, 0], 'C' => [0, 0], 'D' => [0, 0]],
        ['A' => [1, 0], 'B' => [0, 1], 'C' => [1, 1], 'D' => [3, 2]],
        ['A' => [7, 13], 'B' => [99, 101], 'C' => [333, 334], 'D' => [1001, 999]],
        ['A' => [1, 1], 'B' => [1, 1], 'C' => [1, 1], 'D' => [1, 1]],
    ];
    for ($i = 0; $i < 25; $i++) {
        $cas[] = [
            'A' => [mt_rand(0, 1200), mt_rand(0, 1200)],
            'B' => [mt_rand(0, 1200), mt_rand(0, 1200)],
            'C' => [mt_rand(0, 1200), mt_rand(0, 1200)],
            'D' => [mt_rand(0, 1200), mt_rand(0, 1200)],
        ];
    }

    $echecs = [];

    foreach ($cas as $effectifs) {
        appliquerEffectifsDeDemonstration($effectifs);

        $attendu = besoinAttenduParPiece($effectifs);
        $grille = $this->service->grille();
        $description = json_encode($effectifs);

        $references = referencesDeLaGrille($grille);
        sort($references);
        $referencesAttendues = array_keys($attendu);
        sort($referencesAttendues);
        if ($references !== $referencesAttendues) {
            $echecs[] = "{$description} : pièces listées ".json_encode($references);
        }

        foreach ($grille->lignes as $ligne) {
            $total = $attendu[$ligne->piece->reference] ?? null;
            $somme = array_sum(calculeParTaille($ligne));

            if ($somme !== $total) {
                $echecs[] = "{$description} : {$ligne->piece->reference} vaut {$somme} au lieu de ".json_encode($total);
            }
            if (min(calculeParTaille($ligne)) < 0) {
                $echecs[] = "{$description} : {$ligne->piece->reference} a une case négative";
            }
        }

        if ($grille->totalGeneral() !== array_sum($attendu)) {
            $echecs[] = "{$description} : total général {$grille->totalGeneral()} au lieu de ".array_sum($attendu);
        }
    }

    expect($echecs)->toBe([]);
});

it('applique à chaque type son coefficient de production, arrondi au-dessus', function () {
    Parametre::enregistrer(['coefficient_che' => 1.5, 'coefficient_rob' => 2]);

    $grille = $this->service->grille();

    expect($grille->ligne('CHE-AZU-COL-GRI')->total())->toBe(780)
        ->and($grille->ligne('CHE-BEI-CRA-MRO')->total())->toBe(323)   // 215 × 1,5 = 322,5
        ->and($grille->ligne('ROB-GRI-DET-AZU-DEV')->total())->toBe(1060)
        ->and($grille->ligne('CUL-GRI')->total())->toBe(520)
        ->and($grille->ligne('JUP-MAR')->total())->toBe(580)
        // Puis réparti par taille au plus fort reste : 32,3 ; 48,45 ; 64,6 ; 80,75 ; 58,14 ; 38,76.
        ->and(array_values(calculeParTaille($grille->ligne('CHE-BEI-CRA-MRO'))))->toBe([32, 48, 65, 81, 58, 39]);
});

it('arrondit le total des écoles, pas chaque école', function () {
    Parametre::enregistrer(['coefficient_jup' => 1.01]);

    // (310 + 270) × 1,01 = 585,8 → 586, et non 314 + 273 = 587.
    expect($this->service->grille()->ligne('JUP-MAR')->total())->toBe(586)
        ->and($this->service->planifie(pieceParReference('JUP-MAR'), tailleParCode('N3')))
        ->toBe($this->service->grille()->ligne('JUP-MAR')->cellules['N3']->planifie());
});

it('calcule la grille avec un nombre de requêtes qui ne dépend pas du nombre d\'écoles', function () {
    $compter = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->service->grille();
        $requetes = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $requetes;
    };

    $avant = $compter();

    $bases = Base::pluck('id');
    foreach (range(1, 40) as $i) {
        Ecole::create([
            'nom' => "École supplémentaire {$i}",
            'effectif_garcons' => 10 + $i,
            'effectif_filles' => 20 + $i,
            'base_id' => $bases[$i % $bases->count()],
            'tenue_filles' => $i % 2 === 0 ? TenueFilles::Jupe : TenueFilles::RobeDevant,
        ]);
    }

    expect($compter())->toBe($avant)
        ->and($avant)->toBeLessThanOrEqual(12);
});

it('donne pour chaque case le même planifié que la grille', function () {
    $grille = $this->service->grille();
    $ecarts = [];

    foreach ($grille->lignes as $ligne) {
        foreach ($grille->tailles as $taille) {
            $attendu = $ligne->cellules[$taille->code]->planifie();
            $obtenu = $this->service->planifie($ligne->piece, $taille);

            if ($obtenu !== $attendu) {
                $ecarts[] = "{$ligne->piece->reference} {$taille->code} : {$obtenu} au lieu de {$attendu}";
            }
        }
    }

    expect($ecarts)->toBe([]);
});

it('répartit une quantité par taille avec les pourcentages de répartition, au plus fort reste', function () {
    expect($this->service->repartir(580))->toBe(['N0' => 58, 'N1' => 87, 'N2' => 116, 'N3' => 145, 'N4' => 104, 'N5' => 70])
        ->and($this->service->repartir(0))->toBe(['N0' => 0, 'N1' => 0, 'N2' => 0, 'N3' => 0, 'N4' => 0, 'N5' => 0])
        ->and(array_sum($this->service->repartir(123)))->toBe(123);
});

it('dit qui porte chaque pièce d\'une tenue (domain.md section 4)', function () {
    $base = fn (string $ecole) => Ecole::where('nom', $ecole)->firstOrFail()->base->load(['couleurChemise', 'couleurSecondaire']);

    expect($this->service->piecesDeLaTenue($base('École D'), TenueFilles::Jupe))->toBe([
        'CHE-AZU-COL-MAR' => ['garcons' => true, 'filles' => true],     // la même chemise pour tous
        'CUL-MAR-BAN-AZU' => ['garcons' => true, 'filles' => false],
        'JUP-MAR' => ['garcons' => false, 'filles' => true],
    ])
        ->and($this->service->piecesDeLaTenue($base('École A'), TenueFilles::RobeDevant))->toBe([
            'CHE-AZU-COL-GRI' => ['garcons' => true, 'filles' => false],  // en robe, les filles n'ont pas de chemise
            'CUL-GRI' => ['garcons' => true, 'filles' => false],
            'ROB-GRI-DET-AZU-DEV' => ['garcons' => false, 'filles' => true],
        ])
        ->and(array_keys($this->service->piecesDeLaTenue($base('École C'), TenueFilles::RobeDerriere)))
        ->toBe(['CHE-BEI-CRA-MRO', 'CUL-MRO', 'ROB-MRO-DET-BEI-DER']);
});

it('donne un planifié nul pour une case sans besoin ni ajustement, et y ajoute les ajustements', function () {
    $jupeGrise = pieceParReference('JUP-GRI');
    $n3 = tailleParCode('N3');

    expect($this->service->planifie($jupeGrise, $n3))->toBe(0);

    $admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $this->service->ajuster($jupeGrise, $n3, 7, MotifAjustement::MargeSecurite, $admin);

    expect($this->service->planifie($jupeGrise, $n3))->toBe(7);
});

it('refuse de planifier une pièce que la base n\'a pas générée', function () {
    // Une base créée hors de BaseService n'a pas ses pièces : mieux vaut échouer que sous-estimer le besoin.
    $base = Base::create([
        'couleur_chemise_id' => Base::first()->couleur_secondaire_id,
        'couleur_secondaire_id' => Base::first()->couleur_chemise_id,
        'detail_col' => 'COL',
        'bandes_culotte' => false,
    ]);
    Ecole::create([
        'nom' => 'École sans pièces',
        'effectif_garcons' => 10,
        'effectif_filles' => 10,
        'base_id' => $base->id,
        'tenue_filles' => TenueFilles::Jupe,
    ]);

    $this->service->grille();
})->throws(LogicException::class);
