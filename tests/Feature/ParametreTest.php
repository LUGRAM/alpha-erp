<?php

use App\Domain\Planification\Coefficients;
use App\Models\Parametre;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('a des coefficients de production à 1 et les deux dates décidées tant que rien n\'est enregistré', function () {
    expect(Parametre::count())->toBe(0)
        ->and(Parametre::courant()->coefficients())->toEqual(new Coefficients(['CHE' => 100, 'CUL' => 100, 'JUP' => 100, 'ROB' => 100]))
        ->and(Parametre::courant()->date_limite_stock->toDateString())->toBe('2027-08-23')
        ->and(Parametre::courant()->date_rentree_classes->toDateString())->toBe('2027-09-01');
});

it('n\'a pas de date de démarrage tant que rien n\'est enregistré', function () {
    expect(Parametre::courant()->date_demarrage)->toBeNull();
});

it('enregistre les paramètres dans une ligne unique', function () {
    Parametre::enregistrer(['coefficient_che' => 2]);
    Parametre::enregistrer(['coefficient_che' => 3, 'date_limite_stock' => '2027-09-01']);

    expect(Parametre::count())->toBe(1)
        ->and(Parametre::courant()->coefficient_che)->toBe('3.00')
        ->and(Parametre::courant()->date_limite_stock->toDateString())->toBe('2027-09-01');
});

it('refuse en base une seconde ligne de paramètres ou un coefficient sous 1', function () {
    Parametre::enregistrer(['coefficient_che' => 1]);

    expect(fn () => DB::transaction(fn () => DB::table('parametres')->insert([
        'id' => 2, 'coefficient_che' => 1, 'created_at' => now(), 'updated_at' => now(),
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => DB::table('parametres')->update(['coefficient_che' => 0])))
        ->toThrow(QueryException::class);
});

it('alerte sur une couverture sous 25 % tant qu\'aucun autre seuil n\'est enregistré', function () {
    expect(Parametre::courant()->seuil_couverture_faible)->toBe(25);

    Parametre::enregistrer(['coefficient_che' => 1]);

    expect(Parametre::courant()->seuil_couverture_faible)->toBe(25);
});

it('enregistre un autre seuil de couverture faible, entre 0 et 100 %', function () {
    Parametre::enregistrer(['seuil_couverture_faible' => 40]);

    expect(Parametre::courant()->seuil_couverture_faible)->toBe(40);

    foreach ([-1, 101] as $seuil) {
        expect(fn () => DB::transaction(fn () => DB::table('parametres')->update(['seuil_couverture_faible' => $seuil])))
            ->toThrow(QueryException::class);
    }
});

it('est initialisé par le seeder avec les coefficients et les dates décidés', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Parametre::count())->toBe(1)
        ->and(Parametre::courant()->coefficient_rob)->toBe('1.00')
        ->and(Parametre::courant()->date_limite_stock->toDateString())->toBe('2027-08-23')
        ->and(Parametre::courant()->date_rentree_classes->toDateString())->toBe('2027-09-01');
});
