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
        ->assertSeeInOrder(['Date limite de stock', 'Rentrée des classes', 'Coefficient de production', 'Chemises', 'Culottes', 'Jupes', 'Robes'])
        ->assertDontSee('par élève')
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
    Parametre::enregistrer(['date_limite_stock' => '2027-08-16', 'date_rentree_classes' => '2027-09-06', 'coefficient_che' => 1.25, 'seuil_couverture_faible' => 30]);

    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->assertSet('dateLimiteStock', '2027-08-16')
        ->assertSet('dateRentreeClasses', '2027-09-06')
        ->assertSet('coefficients', ['CHE' => '1.25', 'CUL' => '1.0', 'JUP' => '1.0', 'ROB' => '1.0'])
        ->assertSet('seuilCouvertureFaible', 30)
        ->assertSet('repartition', ['N0' => '10', 'N1' => '15', 'N2' => '20', 'N3' => '25', 'N4' => '18', 'N5' => '12']);
});

// --- Enregistrement ------------------------------------------------------------------------------

it('enregistre les dates, les coefficients de production, le seuil et la répartition', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('dateLimiteStock', '2027-08-16')
        ->set('dateRentreeClasses', '2027-09-06')
        ->set('coefficients.CHE', '1.5')
        ->set('seuilCouvertureFaible', 30)
        ->set('repartition', ['N0' => '8', 'N1' => '14', 'N2' => '22', 'N3' => '26', 'N4' => '18', 'N5' => '12'])
        ->call('enregistrer')
        ->assertHasNoErrors()
        ->assertDispatched('parametres-enregistres');

    $parametre = Parametre::courant();

    expect($parametre->date_limite_stock->toDateString())->toBe('2027-08-16')
        ->and($parametre->date_rentree_classes->toDateString())->toBe('2027-09-06')
        ->and([$parametre->coefficient_che, $parametre->coefficient_cul])->toBe(['1.50', '1.00'])
        ->and(app(PlanificationService::class)->grille()->ligne('CHE-BEI-CRA-MRO')->total())->toBe(323)
        ->and($parametre->seuil_couverture_faible)->toBe(30)
        ->and(repartitionEnBase())->toBe(['N0' => 8.0, 'N1' => 14.0, 'N2' => 22.0, 'N3' => 26.0, 'N4' => 18.0, 'N5' => 12.0]);
});

it('enregistre la date de démarrage, qui écarte l\'inventaire de la cadence', function () {
    $this->actingAs($this->admin)->get('/parametres')->assertSee('Date de démarrage');

    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('dateDemarrage', '2027-01-11')
        ->set('dateLimiteStock', '2027-09-06')
        ->call('enregistrer')
        ->assertHasNoErrors();

    expect(Parametre::courant()->date_demarrage->toDateString())->toBe('2027-01-11');
});

it('refuse une date de démarrage postérieure à la date limite de stock', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('dateDemarrage', '2027-10-01')
        ->set('dateLimiteStock', '2027-09-06')
        ->call('enregistrer')
        ->assertHasErrors('dateDemarrage')
        ->assertSee('La date de démarrage doit précéder la date limite de stock.');

    expect(Parametre::courant()->date_demarrage)->toBeNull();
});

it('accepte des pourcentages à deux décimales qui totalisent 100', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('repartition', ['N0' => '16.67', 'N1' => '16.67', 'N2' => '16.66', 'N3' => '16.67', 'N4' => '16.67', 'N5' => '16.66'])
        ->call('enregistrer')
        ->assertHasNoErrors();

    expect(repartitionEnBase()['N0'])->toBe(16.67);
});

it('efface la date limite de stock quand le champ est vidé', function () {
    Parametre::enregistrer(['date_limite_stock' => '2027-09-06']);

    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('dateLimiteStock', '')
        ->call('enregistrer')
        ->assertHasNoErrors();

    expect(Parametre::courant()->date_limite_stock)->toBeNull();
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

    expect(Parametre::courant()->coefficient_che)->toBe('1.00')
        ->and(Parametre::courant()->seuil_couverture_faible)->toBe(25);
})->with([
    'coefficient sous 1' => ['coefficients.CHE', '0.9'],
    'coefficient à trois décimales' => ['coefficients.CHE', '1.125'],
    'coefficient vide' => ['coefficients.CHE', ''],
    'rentrée des classes invalide' => ['dateRentreeClasses', '2027-02-30'],
    'seuil au-dessus de 100' => ['seuilCouvertureFaible', 101],
    'seuil négatif' => ['seuilCouvertureFaible', -1],
    'date invalide' => ['dateLimiteStock', '2027-13-45'],
    'date de démarrage invalide' => ['dateDemarrage', 'demain'],
    'pourcentage négatif' => ['repartition.N0', '-5'],
    'pourcentage à trois décimales' => ['repartition.N0', '10.125'],
    'pourcentage vide' => ['repartition.N0', ''],
]);

it('donne ses messages d\'erreur en français', function () {
    Livewire::actingAs($this->admin)->test(Parametres::class)
        ->set('coefficients.ROB', '0.5')
        ->call('enregistrer')
        ->assertSee('Le coefficient est au moins 1.');
});
