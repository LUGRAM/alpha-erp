<?php

use App\Domain\EcoleService;
use App\Domain\Exceptions\EcoleRefusee;
use App\Domain\Lectures\BaseEtSesEcoles;
use App\Domain\Lectures\PiecePartagee;
use App\Domain\LectureService;
use App\Domain\PlanificationService;
use App\Enums\TenueFilles;
use App\Livewire\Ecoles;
use App\Models\Ecole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Number;
use Livewire\Livewire;

/**
 * Écran Écoles et effectifs (phase 6). Données de démonstration : École A (B1, robe devant) 520 garçons et
 * 530 filles, École B (B2, jupe) 310 et 310, École C (B3, robe derrière) 215 et 215, École D (B4, jupe)
 * 270 et 270. B2 et B4 ont la même couleur secondaire (MAR) : JUP-MAR est la seule pièce que portent deux
 * écoles. Les codes de base se lisent (B1…) : une transaction de test annulée ne rend pas ses numéros.
 */
function ecoleNommee(string $nom): Ecole
{
    return Ecole::where('nom', $nom)->firstOrFail();
}

/** Les noms d'une liste d'écoles. */
function nomsDesEcoles(array $ecoles): array
{
    return array_map(fn (Ecole $ecole) => $ecole->nom, $ecoles);
}

beforeEach(function () {
    $this->withoutVite();
});

describe('avec les données de démonstration', function () {
    beforeEach(function () {
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
        $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
        $this->service = app(EcoleService::class);
        $this->b1 = ecoleNommee('École A')->base;
    });

    // --- Lecture -------------------------------------------------------------------------------------------

    it('lit les écoles et leurs totaux, les bases avec leurs écoles et les pièces partagées', function () {
        $lecture = app(LectureService::class)->ecoles();

        expect(nomsDesEcoles($lecture->ecoles))->toBe(['École A', 'École B', 'École C', 'École D'])
            ->and([$lecture->effectif(), $lecture->garcons, $lecture->filles])->toBe([2640, 1315, 1325])
            ->and(array_map(fn (BaseEtSesEcoles $ligne) => [$ligne->base->code, nomsDesEcoles($ligne->ecoles)], $lecture->bases))->toBe([
                [ecoleNommee('École A')->base->code, ['École A']],
                [ecoleNommee('École B')->base->code, ['École B']],
                [ecoleNommee('École C')->base->code, ['École C']],
                [ecoleNommee('École D')->base->code, ['École D']],
            ])
            ->and(array_map(fn (PiecePartagee $partagee) => [$partagee->piece->reference, nomsDesEcoles($partagee->ecoles)], $lecture->piecesPartagees))
            ->toBe([['JUP-MAR', ['École B', 'École D']]]);
    });

    // --- Service : ajout -----------------------------------------------------------------------------------

    it('ajoute une école, dont les pièces entrent aussitôt dans la planification', function () {
        $planification = app(PlanificationService::class);
        $chemisesAvant = $planification->grille()->ligne('CHE-AZU-COL-GRI')->total();
        expect($planification->grille()->ligne('JUP-GRI')?->total() ?? 0)->toBe(0);

        $ecole = $this->service->creer('  École   E ', 100, 120, $this->b1, TenueFilles::Jupe);

        // Filles en jupe : la chemise de la base pour tous, la culotte pour les garçons, la jupe pour les filles.
        expect($ecole->nom)->toBe('École E')
            ->and($ecole->effectif())->toBe(220)
            ->and($planification->grille()->ligne('CHE-AZU-COL-GRI')->total())->toBe($chemisesAvant + 220)
            ->and($planification->grille()->ligne('JUP-GRI')->total())->toBe(120)
            ->and(array_map(fn (PiecePartagee $partagee) => $partagee->piece->reference, app(LectureService::class)->ecoles()->piecesPartagees))
            ->toBe(['CHE-AZU-COL-GRI', 'CUL-GRI', 'JUP-MAR']);
    });

    it('refuse un nom déjà pris, à la casse près', function () {
        try {
            $this->service->creer('école a', 10, 10, $this->b1, TenueFilles::Jupe);
            $this->fail('L\'école aurait dû être refusée.');
        } catch (EcoleRefusee $refus) {
            expect($refus->champ)->toBe('nom')
                ->and($refus->getMessage())->toBe('L\'école École A existe déjà.');
        }

        expect(Ecole::count())->toBe(4);
    });

    it('refuse des effectifs négatifs ou une école sans élève', function (int $garcons, int $filles, string $champ) {
        expect(fn () => $this->service->creer('École E', $garcons, $filles, $this->b1, TenueFilles::Jupe))
            ->toThrow(EcoleRefusee::class)
            ->and(Ecole::count())->toBe(4);

        try {
            $this->service->creer('École E', $garcons, $filles, $this->b1, TenueFilles::Jupe);
        } catch (EcoleRefusee $refus) {
            expect($refus->champ)->toBe($champ);
        }
    })->with([
        'garçons négatifs' => [-1, 10, 'garcons'],
        'filles négatives' => [10, -1, 'filles'],
        'aucun élève' => [0, 0, 'effectifs'],
    ]);

    // --- Écran ---------------------------------------------------------------------------------------------

    it('affiche les écoles, leurs totaux, les bases et les pièces partagées, comme la maquette', function () {
        $a = ecoleNommee('École A');

        Livewire::actingAs($this->atelier)
            ->test(Ecoles::class)
            ->assertSeeInOrder([
                'Écoles', 'École', 'Effectif', 'Garçons', 'Base de couleurs', 'Filles', 'Tenue des filles',
                'École A', Number::format(1050), '520', $a->base->code, 'Bleu azur / gris', '530', 'Robe, devant avec col',
                'École B', '620', '310', 'Bleu maya / bleu marine', '310', 'Jupe',
                'École C', '430', '215', 'Beige / marron, cravate', '215', 'Robe, derrière sans col',
                'École D', '540', '270', 'Bleu azur / bleu marine, bandes bleu azur', '270', 'Jupe',
                'Total', Number::format(2640), Number::format(1315), Number::format(1325),
            ])
            ->assertSee('href="'.route('ecoles.fiche', $a).'"', false)
            ->assertSeeInOrder([
                'Bases de couleurs',
                $a->base->code, 'Bleu azur / gris', 'École A',
                ecoleNommee('École D')->base->code, 'Bleu azur / bleu marine, bandes bleu azur', 'École D',
                'Chemise de la couleur 1 ; col, culotte, jupe et robe de la couleur 2.',
            ])
            ->assertSeeInOrder([
                'Pièces partagées entre écoles',
                'Jupe bleu marine', 'JUP-MAR', 'École B, École D',
                'Dans une école où les filles portent la jupe, filles et garçons ont la même chemise.',
            ]);
    });

    it('ajoute une école depuis le formulaire, puis vide le formulaire', function () {
        Livewire::actingAs($this->admin)
            ->test(Ecoles::class)
            ->set('nom', 'École E')
            ->set('garcons', '250')
            ->set('filles', '250')
            ->set('baseId', $this->b1->id)
            ->set('tenue', TenueFilles::Jupe->value)
            ->call('ajouter')
            ->assertHasNoErrors()
            ->assertSet('retour', "École ajoutée : École E, 500 élèves, base {$this->b1->code}. Ses pièces entrent dans la planification.")
            ->assertSee("École ajoutée : École E, 500 élèves, base {$this->b1->code}.")
            ->assertSet('nom', '')
            ->assertSet('baseId', null)
            ->assertSee('href="'.route('ecoles.fiche', ecoleNommee('École E')).'"', false);

        expect(ecoleNommee('École E')->only('effectif_garcons', 'effectif_filles', 'base_id'))
            ->toBe(['effectif_garcons' => 250, 'effectif_filles' => 250, 'base_id' => $this->b1->id]);
    });

    it('ne crée rien en double sur un double envoi', function () {
        $saisir = fn ($composant) => $composant
            ->set('nom', 'École E')
            ->set('garcons', '250')
            ->set('filles', '250')
            ->set('baseId', $this->b1->id)
            ->set('tenue', TenueFilles::Jupe->value);

        $composant = $saisir(Livewire::actingAs($this->admin)->test(Ecoles::class))->call('ajouter')->assertHasNoErrors();

        // Second envoi aussitôt : le formulaire a été vidé, rien ne part.
        $composant->call('ajouter')->assertHasErrors(['nom', 'garcons', 'filles', 'baseId', 'tenue']);

        // Renvoi de la même saisie (après une coupure, par exemple) : le nom est déjà pris.
        $saisir($composant)->call('ajouter')
            ->assertHasErrors('nom')
            ->assertSee('L&#039;école École E existe déjà.', false);

        expect(Ecole::count())->toBe(5);
    });

    it('valide la saisie', function (array $saisie, string $champ) {
        $composant = Livewire::actingAs($this->admin)
            ->test(Ecoles::class)
            ->set('nom', 'École E')
            ->set('garcons', '250')
            ->set('filles', '250')
            ->set('baseId', $this->b1->id)
            ->set('tenue', TenueFilles::Jupe->value);

        foreach ($saisie as $propriete => $valeur) {
            $composant->set($propriete, $valeur);
        }

        $composant->call('ajouter')->assertHasErrors($champ);

        expect(Ecole::count())->toBe(4);
    })->with([
        'sans nom' => [['nom' => '   '], 'nom'],
        'sans garçons' => [['garcons' => ''], 'garcons'],
        'garçons non entiers' => [['garcons' => '12,5'], 'garcons'],
        'garçons négatifs' => [['garcons' => '-3'], 'garcons'],
        'filles en lettres' => [['filles' => 'beaucoup'], 'filles'],
        'aucun élève' => [['garcons' => '0', 'filles' => '0'], 'effectifs'],
        'base inconnue' => [['baseId' => 999999], 'baseId'],
        'sans tenue' => [['tenue' => ''], 'tenue'],
        'tenue inconnue' => [['tenue' => 'KILT'], 'tenue'],
    ]);

    it('montre l\'écran en lecture seule à l\'atelier', function () {
        Livewire::actingAs($this->atelier)
            ->test(Ecoles::class)
            ->assertSee("L'ajout d'une école est réservé à l'administrateur.", false)
            ->assertDontSee('wire:submit="ajouter"', false)
            ->assertSee('École A');
    });

    it('refuse l\'ajout à l\'atelier', function () {
        Livewire::actingAs($this->atelier)
            ->test(Ecoles::class)
            ->set('nom', 'École E')
            ->set('garcons', '250')
            ->set('filles', '250')
            ->set('baseId', $this->b1->id)
            ->set('tenue', TenueFilles::Jupe->value)
            ->call('ajouter')
            ->assertForbidden();

        expect(Ecole::count())->toBe(4);
    });
});

describe('sans données', function () {
    it('affiche les états vides', function () {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(Ecoles::class)
            ->assertSee("Aucune école pour l'instant : ajoutez la première avec le formulaire.", false)
            ->assertSee("Aucune base de couleurs : créez-en une d'abord sur l'écran", false)
            ->assertSee('Aucune base de couleurs.')
            ->assertSee("Aucune pièce partagée : chaque pièce n'est portée que par une école.", false)
            ->assertDontSee('wire:submit="ajouter"', false);

        Livewire::actingAs(User::factory()->create())
            ->test(Ecoles::class)
            ->assertSee("Aucune école pour l'instant.", false);
    });
});
