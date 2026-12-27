<?php

use App\Domain\Lectures\FicheEcole;
use App\Domain\LectureService;
use App\Domain\PlanificationService;
use App\Models\Ecole;
use App\Models\Parametre;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->lecture = app(LectureService::class);
    $this->ecole = fn (string $nom) => Ecole::where('nom', $nom)->firstOrFail();
});

/** @return array<string, array{int, array<string, int>, list<string>, list<string>}> référence => [total, tailles, porté par, autres écoles] */
function resumeDesPieces(FicheEcole $fiche): array
{
    $resume = [];

    foreach ($fiche->pieces as $piece) {
        $resume[$piece->piece->reference] = [
            $piece->total,
            $piece->parTaille,
            $piece->portePar,
            array_map(fn (Ecole $autre) => $autre->nom, $piece->autresEcoles),
        ];
    }

    return $resume;
}

it('donne les effectifs de l\'école D (maquette Fiche école)', function () {
    $fiche = $this->lecture->ficheEcole(($this->ecole)('École D'));

    // La base B4 : chemise azur, couleur secondaire marine, culotte à bandes. On ne teste pas son code
    // (« B » + identifiant) : les séquences PostgreSQL ne reviennent pas en arrière entre deux tests.
    expect($fiche->ecole->nom)->toBe('École D')
        ->and($fiche->ecole->base->couleurChemise->code)->toBe('AZU')
        ->and($fiche->ecole->base->couleurSecondaire->code)->toBe('MAR')
        ->and($fiche->ecole->base->bandes_culotte)->toBeTrue()
        ->and($fiche->effectif)->toBe(540)
        ->and($fiche->garcons)->toBe(270)
        ->and($fiche->filles)->toBe(270)
        ->and($fiche->piecesAProduire)->toBe(1080);
});

it('donne les pièces consommées par l\'école D, par taille, avec qui les porte', function () {
    $resume = resumeDesPieces($this->lecture->ficheEcole(($this->ecole)('École D')));

    // Les pourcentages s'appliquent à la quantité de l'école, arrondie au plus fort reste.
    expect($resume)->toBe([
        'CHE-AZU-COL-MAR' => [540, ['N0' => 54, 'N1' => 81, 'N2' => 108, 'N3' => 135, 'N4' => 97, 'N5' => 65], ['garcons', 'filles'], []],
        'CUL-MAR-BAN-AZU' => [270, ['N0' => 27, 'N1' => 41, 'N2' => 54, 'N3' => 67, 'N4' => 49, 'N5' => 32], ['garcons'], []],
        'JUP-MAR' => [270, ['N0' => 27, 'N1' => 41, 'N2' => 54, 'N3' => 67, 'N4' => 49, 'N5' => 32], ['filles'], ['École B']],
    ]);
});

it('totalise la consommation de l\'école par taille', function () {
    $fiche = $this->lecture->ficheEcole(($this->ecole)('École D'));

    expect($fiche->totalParTaille())->toBe(['N0' => 108, 'N1' => 163, 'N2' => 216, 'N3' => 269, 'N4' => 195, 'N5' => 129])
        ->and(array_sum($fiche->totalParTaille()))->toBe(1080);
});

it('signale les pièces partagées avec d\'autres écoles : la jupe de B et de D', function () {
    $ficheB = resumeDesPieces($this->lecture->ficheEcole(($this->ecole)('École B')));

    expect(array_map(fn ($ligne) => $ligne[3], $ficheB))
        ->toBe(['CHE-MAY-COL-MAR' => [], 'CUL-MAR' => [], 'JUP-MAR' => ['École D']]);
});

it('donne à l\'école B la même chemise pour les garçons et les filles en jupe', function () {
    $resume = resumeDesPieces($this->lecture->ficheEcole(($this->ecole)('École B')));

    expect($resume['CHE-MAY-COL-MAR'][0])->toBe(620)
        ->and($resume['CHE-MAY-COL-MAR'][2])->toBe(['garcons', 'filles'])
        ->and($resume['CUL-MAR'][2])->toBe(['garcons'])
        ->and($resume['JUP-MAR'][2])->toBe(['filles']);
});

it('ne donne aux filles en robe que leur robe : école A (devant) et école C (derrière)', function () {
    $ecoleA = resumeDesPieces($this->lecture->ficheEcole(($this->ecole)('École A')));
    $ecoleC = resumeDesPieces($this->lecture->ficheEcole(($this->ecole)('École C')));

    expect(array_keys($ecoleA))->toBe(['CHE-AZU-COL-GRI', 'CUL-GRI', 'ROB-GRI-DET-AZU-DEV'])
        ->and($ecoleA['CHE-AZU-COL-GRI'][2])->toBe(['garcons'])
        ->and($ecoleA['ROB-GRI-DET-AZU-DEV'][0])->toBe(530)
        ->and($ecoleA['ROB-GRI-DET-AZU-DEV'][2])->toBe(['filles'])
        ->and(array_keys($ecoleC))->toBe(['CHE-BEI-CRA-MRO', 'CUL-MRO', 'ROB-MRO-DET-BEI-DER']);
});

it('range les pièces de l\'école par type, puis par référence', function () {
    foreach (['École A', 'École B', 'École C', 'École D'] as $nom) {
        $references = array_keys(resumeDesPieces($this->lecture->ficheEcole(($this->ecole)($nom))));
        $triees = $references;
        usort($triees, fn ($a, $b) => strcmp($a, $b));

        expect($references)->toBe($triees);
    }
});

it('retrouve dans la grille de planification les valeurs des pièces qu\'une seule école porte', function () {
    $grille = app(PlanificationService::class)->grille();
    $fiche = resumeDesPieces($this->lecture->ficheEcole(($this->ecole)('École D')));

    foreach (['CHE-AZU-COL-MAR', 'CUL-MAR-BAN-AZU'] as $reference) {
        $planifie = array_map(fn ($cellule) => $cellule->planifie(), $grille->ligne($reference)->cellules);

        expect($fiche[$reference][1])->toBe($planifie);
    }
});

it('fait toujours égaler la somme des tailles au total de la pièce, quel que soit l\'effectif', function () {
    mt_srand(2027);
    $ecarts = [];

    for ($i = 0; $i < 20; $i++) {
        $ecole = ($this->ecole)('École D');
        $ecole->update(['effectif_garcons' => mt_rand(0, 900), 'effectif_filles' => mt_rand(0, 900)]);

        foreach ($this->lecture->ficheEcole($ecole->fresh())->pieces as $piece) {
            if (array_sum($piece->parTaille) !== $piece->total) {
                $ecarts[] = "École D ({$ecole->effectif_garcons}/{$ecole->effectif_filles}) {$piece->piece->reference} : ".array_sum($piece->parTaille)." au lieu de {$piece->total}";
            }
        }
    }

    expect($ecarts)->toBe([]);
});

it('applique les coefficients de production aux pièces de l\'école', function () {
    Parametre::enregistrer(['coefficient_che' => 1.5, 'coefficient_jup' => 2]);

    $fiche = $this->lecture->ficheEcole(($this->ecole)('École D'));

    expect($fiche->piecesAProduire)->toBe(1620)   // chemises 810, culottes 270, jupes 540
        ->and(resumeDesPieces($fiche)['JUP-MAR'][0])->toBe(540)
        ->and($fiche->effectif)->toBe(540);   // l'effectif, lui, ne change pas
});

it('ne liste pas la jupe d\'une école sans fille, ni les pièces à zéro', function () {
    $ecole = ($this->ecole)('École D');
    $ecole->update(['effectif_filles' => 0]);

    $fiche = $this->lecture->ficheEcole($ecole->fresh());

    expect(array_keys(resumeDesPieces($fiche)))->toBe(['CHE-AZU-COL-MAR', 'CUL-MAR-BAN-AZU'])
        ->and($fiche->piecesAProduire)->toBe(540)
        // La jupe n'est plus partagée : l'école B n'a plus d'autre école avec elle.
        ->and(resumeDesPieces($this->lecture->ficheEcole(($this->ecole)('École B')))['JUP-MAR'][3])->toBe([]);
});

it('compte les pièces partagées dans les deux sens', function () {
    $ficheB = resumeDesPieces($this->lecture->ficheEcole(($this->ecole)('École B')));
    $ficheD = resumeDesPieces($this->lecture->ficheEcole(($this->ecole)('École D')));

    expect($ficheB['JUP-MAR'][3])->toBe(['École D'])
        ->and($ficheD['JUP-MAR'][3])->toBe(['École B']);
});
