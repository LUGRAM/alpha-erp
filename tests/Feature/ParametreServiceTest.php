<?php

use App\Domain\Exceptions\ParametresInvalides;
use App\Domain\ParametreService;
use App\Models\Parametre;
use App\Models\Taille;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;

const COEFFICIENTS_DE_DEPART = ['CHE' => 1, 'CUL' => 1, 'JUP' => 1, 'ROB' => 1];

const REPARTITION_DE_DEPART = ['N0' => 10, 'N1' => 15, 'N2' => 20, 'N3' => 25, 'N4' => 18, 'N5' => 12];

/** Le champ en faute du refus levé par le callback ; échoue si le callback n'en lève pas. */
function champRefuse(Closure $callback): string
{
    try {
        $callback();
    } catch (ParametresInvalides $refus) {
        return $refus->champ;
    }

    throw new RuntimeException('Les paramètres auraient dû être refusés.');
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->service = app(ParametreService::class);
});

it('enregistre tous les paramètres et la répartition d\'un coup', function () {
    $this->service->enregistrer(CarbonImmutable::parse('2027-08-16'), CarbonImmutable::parse('2027-09-06'), ['CHE' => 1.5, 'CUL' => '1.25', 'JUP' => 1, 'ROB' => 2], 30, ['N0' => 8, 'N1' => 14, 'N2' => 22, 'N3' => 26, 'N4' => 18, 'N5' => 12]);

    expect(Parametre::courant()->date_limite_stock->toDateString())->toBe('2027-08-16')
        ->and(Parametre::courant()->date_rentree_classes->toDateString())->toBe('2027-09-06')
        ->and(Parametre::courant()->only(['coefficient_che', 'coefficient_cul', 'coefficient_jup', 'coefficient_rob']))
        ->toBe(['coefficient_che' => '1.50', 'coefficient_cul' => '1.25', 'coefficient_jup' => '1.00', 'coefficient_rob' => '2.00'])
        ->and(Parametre::courant()->seuil_couverture_faible)->toBe(30)
        ->and(Taille::where('code', 'N3')->value('repartition_defaut'))->toBe('26.00');
});

it('enregistre la date de démarrage', function () {
    $this->service->enregistrer(CarbonImmutable::parse('2027-09-06'), null, COEFFICIENTS_DE_DEPART, 25, REPARTITION_DE_DEPART, CarbonImmutable::parse('2027-01-11'));

    expect(Parametre::courant()->date_demarrage->toDateString())->toBe('2027-01-11');
});

it('refuse une date de démarrage qui ne précède pas la date limite de stock', function (string $demarrage) {
    $refus = champRefuse(fn () => $this->service->enregistrer(
        CarbonImmutable::parse('2027-09-06'), null, COEFFICIENTS_DE_DEPART, 25, REPARTITION_DE_DEPART, CarbonImmutable::parse($demarrage),
    ));

    expect($refus)->toBe('dateDemarrage')
        ->and(Parametre::courant()->date_demarrage)->toBeNull();
})->with([
    'le jour même' => '2027-09-06',
    'après' => '2027-10-01',
]);

it('accepte une date de démarrage sans date limite de stock', function () {
    $this->service->enregistrer(null, null, COEFFICIENTS_DE_DEPART, 25, REPARTITION_DE_DEPART, CarbonImmutable::parse('2027-01-11'));

    expect(Parametre::courant()->date_demarrage->toDateString())->toBe('2027-01-11');
});

it('accepte deux dates vides', function () {
    $this->service->enregistrer(null, null, COEFFICIENTS_DE_DEPART, 25, REPARTITION_DE_DEPART);

    expect(Parametre::courant()->date_limite_stock)->toBeNull()
        ->and(Parametre::courant()->date_rentree_classes)->toBeNull();
});

it('refuse une répartition qui ne totalise pas 100 %', function (array $repartition) {
    expect(champRefuse(fn () => $this->service->enregistrer(null, null, COEFFICIENTS_DE_DEPART, 25, $repartition)))->toBe('repartition');
})->with([
    '99 %' => [['N0' => 10, 'N1' => 15, 'N2' => 20, 'N3' => 25, 'N4' => 18, 'N5' => 11]],
    '100,01 %' => [['N0' => 10.01, 'N1' => 15, 'N2' => 20, 'N3' => 25, 'N4' => 18, 'N5' => 12]],
]);

it('refuse une répartition qui oublie une taille ou en ajoute une', function (array $repartition) {
    expect(champRefuse(fn () => $this->service->enregistrer(null, null, COEFFICIENTS_DE_DEPART, 25, $repartition)))->toBe('repartition');
})->with([
    'N5 oubliée' => [['N0' => 10, 'N1' => 15, 'N2' => 20, 'N3' => 25, 'N4' => 30]],
    'N6 en trop' => [['N0' => 10, 'N1' => 15, 'N2' => 20, 'N3' => 25, 'N4' => 18, 'N5' => 2, 'N6' => 10]],
]);

it('refuse un pourcentage négatif ou au-dessus de 100', function () {
    expect(champRefuse(fn () => $this->service->enregistrer(null, null, COEFFICIENTS_DE_DEPART, 25, ['N0' => -10, 'N1' => 25, 'N2' => 20, 'N3' => 25, 'N4' => 28, 'N5' => 12])))
        ->toBe('repartition')
        ->and(champRefuse(fn () => $this->service->enregistrer(null, null, COEFFICIENTS_DE_DEPART, 25, ['N0' => 110, 'N1' => -10, 'N2' => 0, 'N3' => 0, 'N4' => 0, 'N5' => 0])))
        ->toBe('repartition');
});

it('refuse un coefficient de production absent, sous 1, trop grand ou trop précis', function (array $coefficients) {
    expect(champRefuse(fn () => $this->service->enregistrer(null, null, [...COEFFICIENTS_DE_DEPART, ...$coefficients], 25, REPARTITION_DE_DEPART)))
        ->toBe('coefficients.JUP');
})->with([
    'absent' => [['JUP' => null]],
    'sous 1' => [['JUP' => 0.99]],
    'trop grand' => [['JUP' => 100]],
    'trois décimales' => [['JUP' => '1.005']],
    'pas un nombre' => [['JUP' => 'deux']],
]);

it('refuse un seuil hors de 0 à 100', function () {
    expect(champRefuse(fn () => $this->service->enregistrer(null, null, COEFFICIENTS_DE_DEPART, 101, REPARTITION_DE_DEPART)))->toBe('seuilCouvertureFaible')
        ->and(champRefuse(fn () => $this->service->enregistrer(null, null, COEFFICIENTS_DE_DEPART, -1, REPARTITION_DE_DEPART)))->toBe('seuilCouvertureFaible');
});

it('ne change rien quand un paramètre est refusé', function () {
    champRefuse(fn () => $this->service->enregistrer(CarbonImmutable::parse('2027-09-06'), null, ['CHE' => 3, 'CUL' => 3, 'JUP' => 3, 'ROB' => 3], 40, ['N0' => 50, 'N1' => 50, 'N2' => 0, 'N3' => 0, 'N4' => 0, 'N5' => 1]));

    expect(Parametre::courant()->date_limite_stock->toDateString())->toBe('2027-08-23')
        ->and(Parametre::courant()->coefficient_che)->toBe('1.00')
        ->and(Taille::where('code', 'N0')->value('repartition_defaut'))->toBe('10.00');
});

it('réserve la modification des paramètres à l\'administrateur', function () {
    $admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();

    expect($admin->can('update', Parametre::class))->toBeTrue()
        ->and($atelier->can('update', Parametre::class))->toBeFalse();
});
