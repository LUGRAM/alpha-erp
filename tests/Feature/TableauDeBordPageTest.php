<?php

use App\Enums\Role;
use App\Livewire\TableauDeBord;
use App\Models\Parametre;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Number;
use Livewire\Livewire;

/**
 * Écran Tableau de bord (phase 6) : cartes, avancement par type et alertes, tout lu dans
 * LectureService::tableauDeBord().
 */
beforeEach(function () {
    $this->withoutVite();
});

describe('avec les données de démonstration', function () {
    beforeEach(function () {
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
        $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
    });

    it('résume le scénario de recette dans les cartes de la maquette', function () {
        jouerScenarioDeRecette();

        // Stocké 20 sur 4 541 planifiés (ajustement compris), charge restante 4 521 dont 70 en finitions.
        $this->actingAs($this->admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder([
                'Pièces stockées', '20', 'sur '.Number::format(4541).' prévues',
                'Charge restante', Number::format(4521), 'pièces à stocker, dont 70 en finitions',
                'Stockage', 'pièces par jour',
                'Effectif total', Number::format(2640), 'élèves, 4 écoles',
            ])
            ->assertDontSee($this->atelier->name);
    });

    it('montre la cadence requise arrondie au-dessus', function () {
        Parametre::enregistrer(['date_limite_stock' => '2027-01-04']);
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00'));

        // 4 535 pièces sur 10 jours travaillés : 453,5 par jour, donc 454 à tenir.
        Livewire::actingAs($this->atelier)->test(TableauDeBord::class)
            ->assertSee('pièces par jour, cadence requise 454');
    });

    it('demande la date limite de stock quand elle manque', function () {
        Parametre::enregistrer(['date_limite_stock' => null]);

        Livewire::actingAs($this->atelier)->test(TableauDeBord::class)
            ->assertSee('cadence requise : date limite de stock à renseigner');
    });

    it('affiche les jours travaillés restants et les deux dates', function () {
        // Du samedi 14 au lundi 23 août 2027 exclu : 14, 16, 17, 18, 19 et 21.
        $this->travelTo(CarbonImmutable::parse('2027-08-14 09:00'));

        Livewire::actingAs($this->atelier)->test(TableauDeBord::class)
            ->assertSeeInOrder([
                'Jours travaillés restants', '6',
                'avant la date limite de stock, 23 août 2027', 'rentrée des classes : 1 sept. 2027',
            ]);
    });

    it('donne l\'avancement par type de pièce, stocké sur planifié', function () {
        jouerScenarioDeRecette();

        Livewire::actingAs($this->atelier)->test(TableauDeBord::class)
            ->assertSeeInOrder([
                'Avancement par type de pièce',
                'Chemises', '0 / '.Number::format(1895),
                'Culottes', '0 / '.Number::format(1321),
                'Jupes', '0 / '.Number::format(580),
                'Robes', '20 / '.Number::format(745),
            ]);
    });

    it('alerte sur une couverture sous le seuil, et seulement sur elle', function () {
        stockerAvecTroisFaiblesCouvertures();

        Livewire::actingAs($this->atelier)->test(TableauDeBord::class)
            ->assertSeeInOrder(['Alertes', 'Culotte bleu marine, bandes bleu azur :', 'stockées', 'Couverture'])
            ->assertDontSee('Jupe bleu marine :')
            ->assertDontSee('Dépassement')
            ->assertDontSee('Aucune alerte');
    });

    it('alerte sur un dépassement du planifié (seed-data, étape 5)', function () {
        jouerScenarioDeRecette(avecAjustement: false);

        Livewire::actingAs($this->atelier)->test(TableauDeBord::class)
            ->assertSeeInOrder(['Alertes', 'Culotte marron, N°3 : 6 pièces reçues au-dessus du planifié', 'Dépassement']);
    });

    it('n\'alerte plus sur le dépassement une fois l\'écart ajusté (étape 6)', function () {
        jouerScenarioDeRecette();

        Livewire::actingAs($this->atelier)->test(TableauDeBord::class)
            ->assertDontSee('au-dessus du planifié');
    });

    it('montre cinq alertes de couverture au plus, et renvoie vers le stock pour les autres', function () {
        // Rien n'est stocké : les onze références sont sous le seuil.
        $page = Livewire::actingAs($this->atelier)->test(TableauDeBord::class)
            ->assertSee('Et 6 autres pièces sous '.Number::percentage(25).' : voir le stock')
            ->assertSeeHtml('href="'.route('stock').'"');

        expect(substr_count($page->html(), '>Couverture</span>'))->toBe(TableauDeBord::ALERTES_AFFICHEES);
    });

    it('n\'affiche aucune alerte quand rien n\'est sous le seuil ni au-dessus du planifié', function () {
        Parametre::enregistrer(['seuil_couverture_faible' => 0]);

        Livewire::actingAs($this->atelier)->test(TableauDeBord::class)
            ->assertSee('Aucune alerte : aucune pièce sous '.Number::percentage(0).' de couverture, aucun dépassement du planifié.');
    });

    it('s\'ouvre pour l\'administrateur comme pour l\'atelier', function (string $email) {
        $this->actingAs(User::where('email', $email)->firstOrFail())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Avancement par type de pièce');
    })->with(['admin@alpha-erp.test', 'atelier@alpha-erp.test']);
});

it('montre les états vides quand rien n\'est encore créé', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Atelier]))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Aucune pièce planifiée pour l\'instant', false)
        ->assertSee('élèves, 0 école')
        ->assertSee('Aucune alerte');
});
