<?php

use App\Models\Parametre;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('prend un exemplaire de chaque pièce par élève tant que rien n\'est enregistré', function () {
    expect(Parametre::count())->toBe(0)
        ->and(Parametre::courant()->pieces_par_eleve)->toBe(1)
        ->and(Parametre::courant()->date_rentree)->toBeNull();
});

it('n\'a pas de date de démarrage tant que rien n\'est enregistré', function () {
    expect(Parametre::courant()->date_demarrage)->toBeNull();
});

it('enregistre les paramètres dans une ligne unique', function () {
    Parametre::enregistrer(['pieces_par_eleve' => 2]);
    Parametre::enregistrer(['pieces_par_eleve' => 3, 'date_rentree' => '2027-09-01']);

    expect(Parametre::count())->toBe(1)
        ->and(Parametre::courant()->pieces_par_eleve)->toBe(3)
        ->and(Parametre::courant()->date_rentree->toDateString())->toBe('2027-09-01');
});

it('refuse en base une seconde ligne de paramètres ou moins d\'une pièce par élève', function () {
    Parametre::enregistrer(['pieces_par_eleve' => 1]);

    expect(fn () => DB::transaction(fn () => DB::table('parametres')->insert([
        'id' => 2, 'pieces_par_eleve' => 1, 'created_at' => now(), 'updated_at' => now(),
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => DB::table('parametres')->update(['pieces_par_eleve' => 0])))
        ->toThrow(QueryException::class);
});

it('alerte sur une couverture sous 25 % tant qu\'aucun autre seuil n\'est enregistré', function () {
    expect(Parametre::courant()->seuil_couverture_faible)->toBe(25);

    Parametre::enregistrer(['pieces_par_eleve' => 1]);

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

it('est initialisé par le seeder avec une pièce par élève, sans date de rentrée', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Parametre::count())->toBe(1)
        ->and(Parametre::courant()->pieces_par_eleve)->toBe(1)
        ->and(Parametre::courant()->date_rentree)->toBeNull();   // point ouvert 3 : date réelle à fournir par le propriétaire
});
