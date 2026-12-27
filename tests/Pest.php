<?php

use App\Domain\Exceptions\StockageSuperieurEnFinitions;
use App\Domain\Mouvements\ResultatMouvement;
use App\Domain\MouvementService;
use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Enums\TypeMouvement;
use App\Models\Couleur;
use App\Models\Ecole;
use App\Models\Piece;
use App\Models\Taille;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** La pièce de la base de test portant cette référence (CHE-AZU-COL-GRI, JUP-MAR…). */
function pieceParReference(string $reference): Piece
{
    return Piece::where('reference', $reference)->firstOrFail();
}

/** La couleur portant ce code (AZU, GRI…). */
function couleurDeCode(string $code): Couleur
{
    return Couleur::where('code', $code)->firstOrFail();
}

/** L'école portant ce nom (« École A »…). */
function ecoleNommee(string $nom): Ecole
{
    return Ecole::where('nom', $nom)->firstOrFail();
}

/** Les noms d'une liste d'écoles. */
function nomsDesEcoles(array $ecoles): array
{
    return array_map(fn (Ecole $ecole) => $ecole->nom, $ecoles);
}

/** La taille portant ce code (N0 à N5). */
function tailleParCode(string $code): Taille
{
    return Taille::where('code', $code)->firstOrFail();
}

/**
 * Enregistre un mouvement comme le ferait l'atelier (utilisateur atelier@alpha-erp.test, donc après
 * DatabaseSeeder). Sans client_uuid, un nouveau est tiré ; sans date, l'heure courante est prise.
 */
function saisir(
    string $reference,
    string $taille,
    TypeMouvement $type,
    int $quantite,
    ?string $clientUuid = null,
    ?CarbonInterface $saisiLe = null,
): ResultatMouvement {
    return app(MouvementService::class)->enregistrer(
        pieceParReference($reference),
        tailleParCode($taille),
        $type,
        $quantite,
        $clientUuid ?? (string) Str::uuid(),
        User::where('email', 'atelier@alpha-erp.test')->firstOrFail(),
        $saisiLe,
    );
}

/** @return array{recu: int, stocke: int, enFinitions: int} */
function cumulsDeLaCase(string $reference, string $taille): array
{
    $cumuls = app(MouvementService::class)->cumuls(pieceParReference($reference), tailleParCode($taille));

    return ['recu' => $cumuls->recu, 'stocke' => $cumuls->stocke, 'enFinitions' => $cumuls->enFinitions()];
}

/**
 * Étapes 1 à 6 du scénario de recette de seed-data.md (l'étape 3 est refusée et n'enregistre rien,
 * l'étape 4 est un rejeu). Sans $avecAjustement, s'arrête avant l'étape 6 : CUL-MRO N3 dépasse alors
 * son planifié de 6.
 */
function jouerScenarioDeRecette(bool $avecAjustement = true): void
{
    $uuid = (string) Str::uuid();

    saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::EntreeFinitions, 30);
    saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 20, $uuid);
    refusDeStockage(fn () => saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 15));
    saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 20, $uuid);
    saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 60);

    if ($avecAjustement) {
        app(PlanificationService::class)->ajuster(
            pieceParReference('CUL-MRO'),
            tailleParCode('N3'),
            6,
            MotifAjustement::MesuresReelles,
            User::where('email', 'admin@alpha-erp.test')->firstOrFail(),
        );
    }
}

/** Entre puis stocke, pour chaque taille de la pièce, ce pourcentage de son planifié (arrondi à l'unité inférieure). */
function stockerUnePartDe(string $reference, int $pourcent): void
{
    $ligne = app(PlanificationService::class)->grille()->ligne($reference);

    foreach ($ligne->cellules as $code => $cellule) {
        $quantite = intdiv($cellule->planifie() * $pourcent, 100);

        if ($quantite > 0) {
            saisir($reference, $code, TypeMouvement::EntreeFinitions, $quantite);
            saisir($reference, $code, TypeMouvement::Stockage, $quantite);
        }
    }
}

/**
 * Toutes les pièces à 50 % de leur planifié, sauf trois : CUL-MAR-BAN-AZU (20 %), JUP-MAR (30 %) et
 * CHE-AZU-COL-MAR (40 %), comme sur la maquette « Couverture la plus faible ».
 */
function stockerAvecTroisFaiblesCouvertures(): void
{
    foreach ([
        'CHE-AZU-COL-GRI', 'CHE-BEI-CRA-MRO', 'CHE-MAY-COL-MAR', 'CUL-GRI', 'CUL-MAR', 'CUL-MRO',
        'ROB-GRI-DET-AZU-DEV', 'ROB-MRO-DET-BEI-DER',
    ] as $reference) {
        stockerUnePartDe($reference, 50);
    }

    stockerUnePartDe('CUL-MAR-BAN-AZU', 20);
    stockerUnePartDe('JUP-MAR', 30);
    stockerUnePartDe('CHE-AZU-COL-MAR', 40);
}

/** Le refus levé par le callback ; échoue si le callback n'en lève pas. */
function refusDeStockage(Closure $callback): StockageSuperieurEnFinitions
{
    try {
        $callback();
    } catch (StockageSuperieurEnFinitions $refus) {
        return $refus;
    }

    throw new RuntimeException('Le stockage aurait dû être refusé.');
}
