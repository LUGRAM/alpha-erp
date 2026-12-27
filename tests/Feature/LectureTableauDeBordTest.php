<?php

use App\Domain\LectureService;
use App\Enums\TypeMouvement;
use App\Models\Parametre;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;

/*
 * Calendrier des tests : lundi 28 décembre 2026 (jour travaillé), dimanche 27 (non travaillé),
 * date limite de stock fixée au lundi 4 janvier 2027. Les cinq derniers jours travaillés jusqu'au lundi 28 sont
 * le 22, 23, 24, 26 et 28 ; jusqu'au dimanche 27, le 21, 22, 23, 24 et 26.
 */

/**
 * 500 pièces reçues d'un coup (l'alerte de dépassement n'importe pas ici), puis des stockages datés.
 * Le vendredi 25 (30) et le dimanche 27 (40) ne sont pas des jours travaillés ; le lundi 21 est trop ancien
 * pour la fenêtre du 28. Stocké au total : 130.
 */
function preparerStockagesDeLaSemaine(): void
{
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 500, saisiLe: CarbonImmutable::parse('2026-12-21 08:00:00'));

    foreach ([
        ['2026-12-21', 10], ['2026-12-22', 10], ['2026-12-23', 10], ['2026-12-24', 10],
        ['2026-12-25', 30], ['2026-12-26', 10], ['2026-12-27', 40], ['2026-12-28', 10],
    ] as [$date, $quantite]) {
        saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, $quantite, saisiLe: CarbonImmutable::parse("{$date} 10:00:00"));
    }
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->lecture = app(LectureService::class);
    $this->lundi = CarbonImmutable::parse('2026-12-28');
    $this->dimanche = CarbonImmutable::parse('2026-12-27');
});

// --- Les cartes du tableau de bord ---------------------------------------------------------------

it('résume le scénario de recette : stocké, charge restante dont en finitions, effectif', function () {
    jouerScenarioDeRecette();

    $tableau = $this->lecture->tableauDeBord($this->lundi);

    expect($tableau->total->stocke)->toBe(20)
        ->and($tableau->total->planifie)->toBe(4541)
        ->and($tableau->total->chargeRestante())->toBe(4521)
        ->and($tableau->total->enFinitions())->toBe(70)              // « dont 70 en finitions »
        ->and($tableau->total->couverture())->toEqualWithDelta(20 / 4541, 1e-9)
        ->and($tableau->effectifTotal)->toBe(2640)                    // 1 315 garçons + 1 325 filles
        ->and($tableau->nombreEcoles)->toBe(4);
});

it('donne l\'avancement par type de pièce : stocké sur planifié', function () {
    jouerScenarioDeRecette();

    $parType = $this->lecture->tableauDeBord($this->lundi)->parType;

    expect(array_map(fn ($bilan) => [$bilan->stocke, $bilan->planifie], $parType))
        ->toBe(['CHE' => [0, 1895], 'CUL' => [0, 1321], 'JUP' => [0, 580], 'ROB' => [20, 745]]);
});

it('compte l\'effectif des écoles sans lire un seul mouvement', function () {
    $tableau = $this->lecture->tableauDeBord($this->lundi);

    expect($tableau->effectifTotal)->toBe(2640)
        ->and($tableau->total->stocke)->toBe(0);
});

// --- Cadences ------------------------------------------------------------------------------------

it('calcule la cadence de stockage sur les cinq derniers jours travaillés', function () {
    preparerStockagesDeLaSemaine();

    // Fenêtre du lundi 28 : 22, 23, 24, 26, 28 → 5 × 10 = 50 pièces, soit 10 par jour.
    // Le stockage du lundi 21, du vendredi 25 et du dimanche 27 n'y entre pas.
    expect($this->lecture->tableauDeBord($this->lundi)->cadences->stockage)->toBe(10.0);
});

it('prend, un dimanche, les cinq derniers jours travaillés qui le précèdent', function () {
    preparerStockagesDeLaSemaine();

    // Fenêtre du dimanche 27 : 21, 22, 23, 24, 26 → 5 × 10 = 50, soit 10 par jour. Le dimanche lui-même est ignoré.
    expect($this->lecture->tableauDeBord($this->dimanche)->cadences->stockage)->toBe(10.0);
});

it('ne compte dans la cadence que les stockages, par date de saisie sur l\'appareil', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 500, saisiLe: CarbonImmutable::parse('2026-12-22 08:00:00'));
    // Enregistré aujourd'hui mais saisi le mardi 22 hors ligne : c'est le jour de saisie qui compte.
    saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 25, saisiLe: CarbonImmutable::parse('2026-12-22 17:30:00'));

    expect($this->lecture->tableauDeBord($this->lundi)->cadences->stockage)->toBe(5.0);   // 25 ÷ 5
});

// --- Date de démarrage : l'inventaire de départ compte dans le stock, pas dans la cadence -------

it('exclut de la cadence l\'inventaire saisi avant la date de démarrage, mais le garde dans le stock', function () {
    Parametre::enregistrer(['date_demarrage' => '2026-12-24']);

    // Inventaire du mercredi 23 : 500 pièces déjà stockées avant le démarrage.
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 500, saisiLe: CarbonImmutable::parse('2026-12-23 09:00:00'));
    saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 500, saisiLe: CarbonImmutable::parse('2026-12-23 11:00:00'));

    // Production à partir du jeudi 24 : 10 pièces stockées le 24, le 26 et le 28.
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30, saisiLe: CarbonImmutable::parse('2026-12-24 08:00:00'));
    foreach (['2026-12-24', '2026-12-26', '2026-12-28'] as $date) {
        saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 10, saisiLe: CarbonImmutable::parse("{$date} 15:00:00"));
    }

    $tableau = $this->lecture->tableauDeBord($this->lundi);

    // Trois jours travaillés depuis le démarrage (24, 26, 28) : 30 ÷ 3.
    expect($tableau->cadences->stockage)->toBe(10.0)
        ->and($tableau->cadences->joursDeCadence)->toBe(3)
        ->and($tableau->cadences->dateDemarrage->toDateString())->toBe('2026-12-24')
        ->and($tableau->total->stocke)->toBe(530);   // l'inventaire est bien dans le stock
});

it('ne moyenne que les jours écoulés depuis le démarrage', function () {
    Parametre::enregistrer(['date_demarrage' => '2026-12-26']);
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 230, saisiLe: CarbonImmutable::parse('2026-12-26 08:00:00'));
    saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 100, saisiLe: CarbonImmutable::parse('2026-12-26 16:00:00'));
    saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 130, saisiLe: CarbonImmutable::parse('2026-12-28 16:00:00'));

    // Samedi 26 et lundi 28 : 230 ÷ 2 = 115, et non 230 ÷ 5 = 46.
    $cadences = $this->lecture->tableauDeBord($this->lundi)->cadences;

    expect($cadences->stockage)->toBe(115.0)
        ->and($cadences->joursDeCadence)->toBe(2);
});

it('a une cadence de stockage nulle tant que le démarrage n\'est pas arrivé', function () {
    Parametre::enregistrer(['date_demarrage' => '2027-01-04']);
    preparerStockagesDeLaSemaine();

    $cadences = $this->lecture->tableauDeBord($this->lundi)->cadences;

    expect($cadences->stockage)->toBe(0.0)
        ->and($cadences->joursDeCadence)->toBe(0);
});

it('moyenne toujours sur cinq jours quand aucune date de démarrage n\'est fixée', function () {
    preparerStockagesDeLaSemaine();

    $cadences = $this->lecture->tableauDeBord($this->lundi)->cadences;

    expect($cadences->joursDeCadence)->toBe(5)
        ->and($cadences->dateDemarrage)->toBeNull()
        ->and($cadences->stockage)->toBe(10.0);
});

it('moyenne sur cinq jours quand le démarrage est plus ancien que la fenêtre', function () {
    Parametre::enregistrer(['date_demarrage' => '2026-12-01']);
    preparerStockagesDeLaSemaine();

    expect($this->lecture->tableauDeBord($this->lundi)->cadences->stockage)->toBe(10.0);
});

it('a une cadence de stockage nulle sans stockage', function () {
    expect($this->lecture->tableauDeBord($this->lundi)->cadences->stockage)->toBe(0.0);
});

it('calcule la cadence requise : charge restante ÷ jours travaillés restants, vendredis et dimanches ignorés', function () {
    Parametre::enregistrer(['date_limite_stock' => '2027-01-04']);

    // Lundi 21 → date limite du 4 janvier exclue : 10 jours travaillés (et non 14 jours calendaires).
    $cadences = $this->lecture->tableauDeBord(CarbonImmutable::parse('2026-12-21'))->cadences;

    expect($cadences->joursTravaillesRestants)->toBe(10)
        ->and($cadences->requise)->toBe(453.5)   // 4 535 ÷ 10
        ->and($cadences->dateLimiteStock->toDateString())->toBe('2027-01-04');
});

it('déduit le stocké de la charge restante pour la cadence requise', function () {
    Parametre::enregistrer(['date_limite_stock' => '2027-01-04']);
    preparerStockagesDeLaSemaine();   // 130 stockées

    // Lundi 28 : 4 535 − 130 = 4 405 à stocker en 5 jours travaillés (28, 29, 30, 31 et le samedi 2).
    $cadences = $this->lecture->tableauDeBord($this->lundi)->cadences;

    expect($cadences->joursTravaillesRestants)->toBe(5)
        ->and($cadences->requise)->toBe(881.0);
});

it('ne compte pas le dimanche parmi les jours restants', function () {
    Parametre::enregistrer(['date_limite_stock' => '2027-01-04']);

    expect($this->lecture->tableauDeBord($this->dimanche)->cadences->joursTravaillesRestants)->toBe(5);
});

it('n\'a pas de cadence requise sans date limite de stock', function () {
    Parametre::enregistrer(['date_limite_stock' => null]);
    $cadences = $this->lecture->tableauDeBord($this->lundi)->cadences;

    expect($cadences->requise)->toBeNull()
        ->and($cadences->joursTravaillesRestants)->toBeNull()
        ->and($cadences->dateLimiteStock)->toBeNull();
});

it('n\'a pas de cadence requise quand la date limite de stock est atteinte ou dépassée', function (string $dateLimite) {
    Parametre::enregistrer(['date_limite_stock' => $dateLimite]);

    $cadences = $this->lecture->tableauDeBord($this->lundi)->cadences;

    expect($cadences->joursTravaillesRestants)->toBe(0)
        ->and($cadences->requise)->toBeNull();
})->with([
    'le jour même' => '2026-12-28',
    'une semaine avant' => '2026-12-21',
]);

it('recalcule la cadence requise dès que la date limite change, et ignore la rentrée des classes', function () {
    $jour = CarbonImmutable::parse('2026-12-21');
    Parametre::enregistrer(['date_limite_stock' => '2027-01-04']);
    $avant = $this->lecture->tableauDeBord($jour)->cadences;

    Parametre::enregistrer(['date_rentree_classes' => '2027-01-02']);
    expect($this->lecture->tableauDeBord($jour)->cadences)->toEqual($avant);

    Parametre::enregistrer(['date_limite_stock' => '2026-12-28']);   // 21, 22, 23, 24 et le samedi 26
    $apres = $this->lecture->tableauDeBord($jour)->cadences;
    expect([$avant->joursTravaillesRestants, $avant->requise])->toBe([10, 453.5])
        ->and([$apres->joursTravaillesRestants, $apres->requise])->toBe([5, 907.0]);
});

it('ne demande rien quand tout est déjà stocké', function () {
    Parametre::enregistrer(['date_limite_stock' => '2027-01-04']);
    foreach (['CHE-AZU-COL-GRI', 'CHE-AZU-COL-MAR', 'CHE-BEI-CRA-MRO', 'CHE-MAY-COL-MAR', 'CUL-GRI', 'CUL-MAR', 'CUL-MAR-BAN-AZU', 'CUL-MRO', 'JUP-MAR', 'ROB-GRI-DET-AZU-DEV', 'ROB-MRO-DET-BEI-DER'] as $reference) {
        stockerUnePartDe($reference, 100);
    }

    expect($this->lecture->tableauDeBord($this->lundi)->cadences->requise)->toBe(0.0);
});

it('donne les mêmes cadences au tableau de bord et à la page Finitions', function () {
    preparerStockagesDeLaSemaine();
    Parametre::enregistrer(['date_limite_stock' => '2027-01-04']);

    expect($this->lecture->finitions($this->lundi)->cadences)
        ->toEqual($this->lecture->tableauDeBord($this->lundi)->cadences);
});

// --- Alertes -------------------------------------------------------------------------------------

it('alerte sur les couvertures sous le seuil, de la plus faible à la moins faible', function () {
    stockerAvecTroisFaiblesCouvertures();

    // Seuil par défaut : 25 %. Seule CUL-MAR-BAN-AZU (autour de 19 %) est dessous ; JUP-MAR (environ 30 %) est au-dessus.
    $alertes = $this->lecture->tableauDeBord($this->lundi)->alertesCouverture;

    expect(array_map(fn ($alerte) => $alerte->piece->reference, $alertes))->toBe(['CUL-MAR-BAN-AZU'])
        ->and($alertes[0]->couverture)->toBeLessThan(0.25);
});

it('suit le seuil de couverture faible enregistré dans les paramètres', function (int $seuil, array $attendu) {
    stockerAvecTroisFaiblesCouvertures();
    Parametre::enregistrer(['seuil_couverture_faible' => $seuil]);

    $alertes = $this->lecture->tableauDeBord($this->lundi)->alertesCouverture;

    expect(array_map(fn ($alerte) => $alerte->piece->reference, $alertes))->toBe($attendu);
})->with([
    'seuil à 0 : aucune alerte' => [0, []],
    'seuil à 35 % : deux alertes' => [35, ['CUL-MAR-BAN-AZU', 'JUP-MAR']],
    'seuil à 45 % : trois alertes' => [45, ['CUL-MAR-BAN-AZU', 'JUP-MAR', 'CHE-AZU-COL-MAR']],
]);

it('n\'alerte jamais sur une pièce sans planifié', function () {
    saisir('JUP-GRI', 'N3', TypeMouvement::EntreeFinitions, 5);
    Parametre::enregistrer(['seuil_couverture_faible' => 100]);

    $references = array_map(fn ($alerte) => $alerte->piece->reference, $this->lecture->tableauDeBord($this->lundi)->alertesCouverture);

    expect($references)->not->toContain('JUP-GRI')
        ->and($references)->toHaveCount(11);   // les onze références planifiées sont sous 100 %
});

it('liste dans le tableau de bord les dépassements du planifié (étape 5 avant l\'étape 6)', function () {
    jouerScenarioDeRecette(avecAjustement: false);

    $depassements = $this->lecture->tableauDeBord($this->lundi)->depassements;

    expect($depassements)->toHaveCount(1)
        ->and($depassements[0]->piece->reference)->toBe('CUL-MRO')
        ->and($depassements[0]->taille->code)->toBe('N3')
        ->and($depassements[0]->excedent)->toBe(6);
});

it('n\'a plus de dépassement une fois l\'écart ajusté (étape 6)', function () {
    jouerScenarioDeRecette();

    expect($this->lecture->tableauDeBord($this->lundi)->depassements)->toBe([]);
});
