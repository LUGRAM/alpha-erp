<?php

use App\Domain\PlanificationService;
use App\Livewire\Parametres;
use App\Models\Parametre;
use App\Models\Taille;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Livewire\Livewire;

function repartitionEnBase(): array
{
    return Taille::query()->orderBy('ordre')->pluck('repartition_defaut', 'code')->map(fn ($valeur) => (float) $valeur)->all();
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
});

// --- Accès ---------------------------------------------------------------------------------------

it('s\'ouvre pour l\'administrateur avec les valeurs actuelles', function () {
    $this->actingAs($this->admin)
        ->get('/parametres')
        ->assertOk()
        ->assertSeeLivewire(Parametres::class)
        ->assertSee('Paramètres')
        ->assertSee('Date de rentrée')
        ->assertSee('Seuil de couverture faible')
        ->assertSee('N°0');
});

it('est refusée à l\'atelier', function () {
    $this->actingAs($this->atelier)->get('/parametres')->assertForbidden();

    Livewire::actingAs($this->atelier)->test(Parametres::class)->assertForbidden();
});

it('renvoie un visiteur vers la connexion', function () {
    $this->get('/parametres')->assertRedirect('/login');
});

it('montre le lien Paramètres à l\'administrateur seulement', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertSee(route('parametres'));
    $this->actingAs($this->atelier)->get(route('dashboard'))->assertDontSee(route('parametres'));
});

// --- Chargement ----------------------------------------------------------------------------------

it('charge les paramètres et la répartition enregistrés', function () {
    Parametre::enregistrer(['date_rentree' => '2027-09-06', 'pieces_par_eleve' => 2, 'seuil_couverture_faible' => 30]);

    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->assertSet('dateRentree', '2027-09-06')
        ->assertSet('piecesParEleve', 2)
        ->assertSet('seuilCouvertureFaible', 30)
        ->assertSet('repartition', ['N0' => '10', 'N1' => '15', 'N2' => '20', 'N3' => '25', 'N4' => '18', 'N5' => '12']);
});

// --- Enregistrement ------------------------------------------------------------------------------

it('enregistre la date de rentrée, les pièces par élève, le seuil et la répartition', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('dateRentree', '2027-09-06')
        ->set('piecesParEleve', 2)
        ->set('seuilCouvertureFaible', 30)
        ->set('repartition', ['N0' => '8', 'N1' => '14', 'N2' => '22', 'N3' => '26', 'N4' => '18', 'N5' => '12'])
        ->call('enregistrer')
        ->assertHasNoErrors()
        ->assertDispatched('parametres-enregistres');

    $parametre = Parametre::courant();

    expect($parametre->date_rentree->toDateString())->toBe('2027-09-06')
        ->and($parametre->pieces_par_eleve)->toBe(2)
        ->and($parametre->seuil_couverture_faible)->toBe(30)
        ->and(repartitionEnBase())->toBe(['N0' => 8.0, 'N1' => 14.0, 'N2' => 22.0, 'N3' => 26.0, 'N4' => 18.0, 'N5' => 12.0]);
});

it('enregistre la date de démarrage, qui écarte l\'inventaire de la cadence', function () {
    $this->actingAs($this->admin)->get('/parametres')->assertSee('Date de démarrage');

    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('dateDemarrage', '2027-01-11')
        ->set('dateRentree', '2027-09-06')
        ->call('enregistrer')
        ->assertHasNoErrors();

    expect(Parametre::courant()->date_demarrage->toDateString())->toBe('2027-01-11');
});

it('refuse une date de démarrage postérieure à la rentrée', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('dateDemarrage', '2027-10-01')
        ->set('dateRentree', '2027-09-06')
        ->call('enregistrer')
        ->assertHasErrors('dateDemarrage')
        ->assertSee('La date de démarrage doit précéder la date de rentrée.');

    expect(Parametre::courant()->date_demarrage)->toBeNull();
});

it('accepte des pourcentages à deux décimales qui totalisent 100', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('repartition', ['N0' => '16.67', 'N1' => '16.67', 'N2' => '16.66', 'N3' => '16.67', 'N4' => '16.67', 'N5' => '16.66'])
        ->call('enregistrer')
        ->assertHasNoErrors();

    expect(repartitionEnBase()['N0'])->toBe(16.67);
});

it('efface la date de rentrée quand le champ est vidé', function () {
    Parametre::enregistrer(['date_rentree' => '2027-09-06']);

    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('dateRentree', '')
        ->call('enregistrer')
        ->assertHasNoErrors();

    expect(Parametre::courant()->date_rentree)->toBeNull();
});

it('recalcule la planification avec la nouvelle répartition', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('repartition', ['N0' => '100', 'N1' => '0', 'N2' => '0', 'N3' => '0', 'N4' => '0', 'N5' => '0'])
        ->call('enregistrer')
        ->assertHasNoErrors();

    $jupe = app(PlanificationService::class)->grille()->ligne('JUP-MAR');

    expect($jupe->cellules['N0']->planifie())->toBe(580)
        ->and($jupe->cellules['N3']->planifie())->toBe(0);
});

it('affiche le total de la répartition au fil de la saisie', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->assertSee('100 %')
        ->set('repartition.N0', '5')
        ->assertSee('95 %');
});

// --- Refus ---------------------------------------------------------------------------------------

it('refuse une répartition qui ne totalise pas 100 % et ne change rien', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('seuilCouvertureFaible', 40)
        ->set('repartition', ['N0' => '10', 'N1' => '15', 'N2' => '20', 'N3' => '25', 'N4' => '18', 'N5' => '11'])
        ->call('enregistrer')
        ->assertHasErrors('repartition')
        ->assertSee('99 %')
        ->assertNotDispatched('parametres-enregistres');

    // Rien n'est enregistré, pas même le seuil : tout passe ou rien.
    expect(repartitionEnBase()['N5'])->toBe(12.0)
        ->and(Parametre::courant()->seuil_couverture_faible)->toBe(25);
});

it('refuse une saisie mal formée, champ par champ', function (string $champ, mixed $valeur) {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set($champ, $valeur)
        ->call('enregistrer')
        ->assertHasErrors($champ)
        ->assertNotDispatched('parametres-enregistres');

    expect(Parametre::courant()->pieces_par_eleve)->toBe(1)
        ->and(Parametre::courant()->seuil_couverture_faible)->toBe(25);
})->with([
    'aucune pièce par élève' => ['piecesParEleve', 0],
    'pièces par élève non entier' => ['piecesParEleve', '1.5'],
    'seuil au-dessus de 100' => ['seuilCouvertureFaible', 101],
    'seuil négatif' => ['seuilCouvertureFaible', -1],
    'date invalide' => ['dateRentree', '2027-13-45'],
    'date de démarrage invalide' => ['dateDemarrage', 'demain'],
    'pourcentage négatif' => ['repartition.N0', '-5'],
    'pourcentage à trois décimales' => ['repartition.N0', '10.125'],
    'pourcentage vide' => ['repartition.N0', ''],
]);

it('donne ses messages d\'erreur en français', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('piecesParEleve', 0)
        ->call('enregistrer')
        ->assertSee('Il faut au moins une pièce par élève.');
});
