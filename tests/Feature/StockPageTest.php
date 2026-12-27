<?php

use App\Domain\Lectures\BilanDeCase;
use App\Domain\LectureService;
use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Enums\Role;
use App\Enums\TypeMouvement;
use App\Livewire\Stock;
use App\Models\Parametre;
use App\Models\Piece;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Number;
use Livewire\Livewire;

/**
 * Écran Stock (phase 6) : stock par pièce, couvertures les plus faibles et dernière entrée, tout
 * calculé depuis les journaux par LectureService.
 */
beforeEach(function () {
    $this->withoutVite();
});

// --- Couverture affichée -------------------------------------------------------------------------

it('arrondit la couverture vers le bas, pour ne jamais afficher 100 % avant la fin', function () {
    expect((new BilanDeCase(planifie: 520, recu: 300, stocke: 300))->couverturePourcent())->toBe(57)
        ->and((new BilanDeCase(planifie: 1000, recu: 999, stocke: 999))->couverturePourcent())->toBe(99)
        ->and((new BilanDeCase(planifie: 100, recu: 100, stocke: 100))->couverturePourcent())->toBe(100)
        ->and((new BilanDeCase(planifie: 100, recu: 120, stocke: 120))->couverturePourcent())->toBe(120)
        ->and((new BilanDeCase(planifie: 0, recu: 5, stocke: 5))->couverturePourcent())->toBeNull();
});

it('signale une couverture faible strictement sous le seuil, jamais sans planifié', function () {
    expect((new BilanDeCase(planifie: 100, recu: 24, stocke: 24))->couvertureSousLe(25))->toBeTrue()
        ->and((new BilanDeCase(planifie: 100, recu: 25, stocke: 25))->couvertureSousLe(25))->toBeFalse()
        ->and((new BilanDeCase(planifie: 1000, recu: 249, stocke: 249))->couvertureSousLe(25))->toBeTrue()
        ->and((new BilanDeCase(planifie: 0, recu: 0, stocke: 0))->couvertureSousLe(25))->toBeFalse();
});

// --- Écran ---------------------------------------------------------------------------------------

describe('avec les données de démonstration', function () {
    beforeEach(function () {
        $this->seed(DatabaseSeeder::class);
        $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
    });

    it('affiche les indicateurs et le stock par pièce des services, avec la structure de la maquette', function () {
        stockerAvecTroisFaiblesCouvertures();
        $total = app(LectureService::class)->stock()->bilan->total();

        $this->actingAs(User::where('email', 'admin@alpha-erp.test')->firstOrFail())
            ->get(route('stock'))
            ->assertOk()
            ->assertSeeInOrder(['Pièces stockées', 'après repassage', 'Besoin planifié', 'Couverture', 'Références', 'aucune complète'])
            ->assertSee(Number::format($total->stocke))
            ->assertSee(Number::format($total->planifie))
            ->assertSee(Number::percentage($total->couverturePourcent()))
            ->assertSeeInOrder(['Stock par pièce', 'Pièce', 'Planifié', 'Stocké', 'Reste', 'Couverture'])
            ->assertSee('Chemise bleu azur, col gris')
            ->assertSee('CUL-MAR-BAN-AZU')
            ->assertSee('Couverture la plus faible')
            ->assertSee('Dernière entrée')
            ->assertDontSee($this->atelier->name);
    });

    it('liste les trois couvertures les plus faibles et signale celles sous le seuil', function () {
        stockerAvecTroisFaiblesCouvertures();
        $lecture = app(LectureService::class)->stock();
        $plusFaible = $lecture->bilan->ligne('CUL-MAR-BAN-AZU')->total()->couverturePourcent();

        // Seuil par défaut 25 % : seule la culotte à bandes (environ 20 %) est en couverture faible.
        $page = Livewire::actingAs($this->atelier)->test(Stock::class)
            ->assertSeeInOrder([
                'Couverture la plus faible',
                'Culotte bleu marine, bandes bleu azur', Number::percentage($plusFaible),
                'Jupe bleu marine',
                'Chemise bleu azur, col bleu marine',
                'Couverture faible : sous '.Number::percentage(25),
            ]);

        expect(substr_count($page->html(), 'couverture faible</span>'))->toBe(1);

        // Le seuil se règle sur la page Paramètres : à 35 %, la jupe (environ 30 %) passe en couverture faible.
        Parametre::courant()->update(['seuil_couverture_faible' => 35]);

        $page = Livewire::actingAs($this->atelier)->test(Stock::class)
            ->assertSee('Couverture faible : sous '.Number::percentage(35));

        expect(substr_count($page->html(), 'couverture faible</span>'))->toBe(2);
    });

    it('compte les références complètes', function () {
        stockerUnePartDe('JUP-MAR', 100);

        Livewire::actingAs($this->atelier)->test(Stock::class)
            ->assertSeeInOrder(['Références', '11', '1 complète']);
    });

    it('montre la dernière entrée en stock, avec sa date et sa quantité', function () {
        saisir('JUP-MAR', 'N5', TypeMouvement::EntreeFinitions, 40);
        saisir('JUP-MAR', 'N5', TypeMouvement::Stockage, 25, saisiLe: now()->setDate(2027, 3, 4)->setTime(14, 5));

        Livewire::actingAs($this->atelier)->test(Stock::class)
            ->assertSeeInOrder(['Dernière entrée', 'Jupe bleu marine, N°5', 'le 4 mars 2027 à 14 h 05', '25 pièces'])
            ->assertDontSee('Aucune pièce stockée');
    });

    it('garde une pièce stockée sans planifié, et un reste négatif en cas de sur-stockage', function () {
        saisir('JUP-GRI', 'N3', TypeMouvement::EntreeFinitions, 5);
        saisir('JUP-GRI', 'N3', TypeMouvement::Stockage, 5);
        stockerUnePartDe('JUP-MAR', 100);
        saisir('JUP-MAR', 'N3', TypeMouvement::EntreeFinitions, 10);
        saisir('JUP-MAR', 'N3', TypeMouvement::Stockage, 10);

        Livewire::actingAs($this->atelier)->test(Stock::class)
            ->assertSeeInOrder(['Jupe grise', 'JUP-GRI', '0', '5', Number::format(-5), 'non planifiée'])
            ->assertSeeInOrder(['Jupe bleu marine', 'JUP-MAR', Number::format(580), Number::format(590), Number::format(-10)]);
    });

    it('montre le stock par taille : stocké, planifié et couverture', function () {
        saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::EntreeFinitions, 30);
        saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 20);

        // Couverture N2 = 20/106 (seed-data.md, étape 2).
        Livewire::actingAs($this->atelier)->test(Stock::class)
            ->assertSeeInOrder([
                'Stock par pièce et par taille', 'N°0', 'N°5', 'Total',
                'ROB-GRI-DET-AZU-DEV', '0 / 53', '0 / 80', '20 / 106', Number::percentage(18), '0 / 132', '20 / 530', Number::percentage(3),
                'Total', '20 / '.Number::format(4535),
            ]);
    });

    it('masque les pièces sans planifié ni mouvement, sauf demande', function () {
        // Deux ajustements qui s'annulent : planifié nul, sans mouvement.
        $admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
        foreach ([5, -5] as $delta) {
            app(PlanificationService::class)->ajuster(pieceParReference('JUP-GRI'), tailleParCode('N3'), $delta, MotifAjustement::Autre, $admin);
        }
        $masquees = Piece::count() - 11;

        Livewire::actingAs($this->atelier)->test(Stock::class)
            ->assertDontSee('JUP-GRI')
            ->assertSee("Afficher aussi les pièces sans planifié ni mouvement ({$masquees})")
            ->set('toutes', true)
            ->assertSee('JUP-GRI')
            ->assertSee('non planifiée')
            // Les indicateurs ne bougent pas : 11 références planifiées.
            ->assertViewHas('lecture', fn ($lecture) => $lecture->references() === 11);

        // Un mouvement suffit à la montrer.
        saisir('JUP-GRI', 'N3', TypeMouvement::EntreeFinitions, 5);
        Livewire::actingAs($this->atelier)->test(Stock::class)->assertSee('JUP-GRI');
    });

    it('montre l\'état vide de la dernière entrée', function () {
        Livewire::actingAs($this->atelier)->test(Stock::class)
            ->assertSee('Aucune pièce stockée pour l\'instant.', false);
    });

    it('s\'ouvre pour l\'administrateur comme pour l\'atelier', function (string $email) {
        $this->actingAs(User::where('email', $email)->firstOrFail())
            ->get(route('stock'))
            ->assertOk()
            ->assertSee('Stock par pièce');
    })->with(['admin@alpha-erp.test', 'atelier@alpha-erp.test']);
});

it('montre les états vides quand rien n\'est encore planifié', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Atelier]))
        ->get(route('stock'))
        ->assertOk()
        ->assertSee('Aucune pièce planifiée pour l\'instant', false)
        ->assertSee('Aucune pièce planifiée.')
        ->assertSee('Aucune pièce stockée pour l\'instant.', false)
        ->assertSeeInOrder(['Couverture', '—']);
});
