<?php

use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Enums\Role;
use App\Livewire\Planification;
use App\Models\Ajustement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Number;
use Livewire\Livewire;

/**
 * Écran Planification (phase 6) : grille pièce × taille, répartition par taille, ajustements.
 * CUL-MRO N3 : planifié 54, porté à 60 par l'étape 6 de seed-data.md.
 */
beforeEach(function () {
    $this->withoutVite();
});

describe('avec les données de démonstration', function () {
    beforeEach(function () {
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
        $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
        $this->service = app(PlanificationService::class);
    });

    // --- Service : ajuster à une nouvelle quantité -------------------------------------------------

    it('écrit au journal l\'écart entre la nouvelle quantité et le planifié actuel', function () {
        $culotte = pieceParReference('CUL-MRO');
        $n3 = tailleParCode('N3');

        $ajustement = $this->service->ajusterA($culotte, $n3, 60, MotifAjustement::MesuresReelles, $this->admin);

        expect($ajustement->delta)->toBe(6)
            ->and($this->service->planifie($culotte, $n3))->toBe(60);

        // Un second ajustement part du planifié ajusté, pas du calculé.
        expect($this->service->ajusterA($culotte, $n3, 50, MotifAjustement::Autre, $this->admin)->delta)->toBe(-10)
            ->and($this->service->planifie($culotte, $n3))->toBe(50)
            ->and($this->service->grille()->ligne('CUL-MRO')->cellules['N3']->calcule)->toBe(54);
    });

    it('refuse une quantité déjà atteinte ou négative, sans rien écrire', function () {
        $culotte = pieceParReference('CUL-MRO');
        $n3 = tailleParCode('N3');

        expect(fn () => $this->service->ajusterA($culotte, $n3, 54, MotifAjustement::Autre, $this->admin))
            ->toThrow(InvalidArgumentException::class, 'déjà de 54')
            ->and(fn () => $this->service->ajusterA($culotte, $n3, -1, MotifAjustement::Autre, $this->admin))
            ->toThrow(InvalidArgumentException::class, 'négative')
            ->and(Ajustement::count())->toBe(0);
    });

    // --- Grille --------------------------------------------------------------------------------------

    it('affiche la grille des services avec ses totaux et la structure de la maquette', function () {
        $this->actingAs($this->atelier)
            ->get(route('planification'))
            ->assertOk()
            ->assertSeeInOrder(['Quantités à produire par pièce et par taille', 'Pièce', 'N°0', 'N°1', 'N°2', 'N°3', 'N°4', 'N°5', 'Total'])
            ->assertSeeInOrder(['Culotte marron', 'CUL-MRO', '21', '32', '43', '54', '39', '26', '215'])
            ->assertSee(Number::format(4535))
            ->assertSeeInOrder(['Répartition par taille', 'N°0', 'N°5'])
            ->assertSeeInOrder(['Historique des ajustements', 'Aucun ajustement'])
            ->assertDontSee('class="num ajustee"', false);
    });

    it('surligne une case ajustée et donne son calculé et son ajustement', function () {
        $this->service->ajusterA(pieceParReference('CUL-MRO'), tailleParCode('N3'), 60, MotifAjustement::MesuresReelles, $this->admin);

        $page = Livewire::actingAs($this->atelier)->test(Planification::class)
            ->assertSeeHtml('title="Calculé 54, ajusté +6"')
            ->assertSee('(ajusté +6)')
            ->assertSeeInOrder(['Culotte marron', '43', '60', '39', '221']);

        expect(substr_count($page->html(), 'class="num ajustee"'))->toBe(1);
    });

    // --- Formulaire ----------------------------------------------------------------------------------

    it('montre le planifié actuel de la case choisie', function () {
        Livewire::actingAs($this->admin)->test(Planification::class)
            ->set('pieceId', pieceParReference('CUL-MRO')->id)
            ->set('tailleId', tailleParCode('N3')->id)
            ->assertSee('Planifié actuel : 54 (calculé 54).');
    });

    it('enregistre un ajustement depuis le formulaire et l\'ajoute à l\'historique (seed-data, étape 6)', function () {
        Livewire::actingAs($this->admin)->test(Planification::class)
            ->set('pieceId', pieceParReference('CUL-MRO')->id)
            ->set('tailleId', tailleParCode('N3')->id)
            ->set('nouvelleQuantite', '60')
            ->assertSee("Un effectif a changé ? Corrigez-le sur la fiche de l'école", false)
            ->assertDontSee('Effectif modifié')
            ->set('motif', MotifAjustement::MesuresReelles->value)
            ->set('commentaire', '  Prise de mesures du 28 novembre  ')
            ->call('ajuster')
            ->assertHasNoErrors()
            ->assertSet('nouvelleQuantite', null)
            ->assertSet('commentaire', '')
            ->assertSee('Ajustement enregistré : Culotte marron, N°3, 54 → 60 (+6).')
            ->assertSee('54 → 60 · +6 · Mesures réelles · ')
            ->assertSee('Prise de mesures du 28 novembre');

        $ajustement = Ajustement::sole();
        expect($ajustement->delta)->toBe(6)
            ->and($ajustement->motif)->toBe(MotifAjustement::MesuresReelles)
            ->and($ajustement->commentaire)->toBe('Prise de mesures du 28 novembre')
            ->and($this->service->grille()->ligne('CUL-MRO')->total())->toBe(221);
    });

    it('n\'enregistre pas deux fois le même ajustement envoyé deux fois', function () {
        $formulaire = Livewire::actingAs($this->admin)->test(Planification::class)
            ->set('pieceId', pieceParReference('CUL-MRO')->id)
            ->set('tailleId', tailleParCode('N3')->id)
            ->set('nouvelleQuantite', '60')
            ->call('ajuster')
            ->assertHasNoErrors();

        // Le même envoi repart (double clic, renvoi après coupure) : la case est déjà à 60.
        $formulaire->set('nouvelleQuantite', '60')
            ->call('ajuster')
            ->assertHasErrors('nouvelleQuantite')
            ->assertSee('Le planifié de cette case est déjà de 60 : rien à ajuster.');

        expect(Ajustement::count())->toBe(1);
    });

    it('valide la forme de la saisie sans rien écrire', function (array $saisie, string $champ) {
        $formulaire = Livewire::actingAs($this->admin)->test(Planification::class);
        foreach ($saisie as $propriete => $valeur) {
            $formulaire->set($propriete, $valeur);
        }

        $formulaire->call('ajuster')->assertHasErrors($champ);

        expect(Ajustement::count())->toBe(0);
    })->with([
        'pièce manquante' => [['tailleId' => 1, 'nouvelleQuantite' => '5'], 'pieceId'],
        'taille manquante' => [['pieceId' => 1, 'nouvelleQuantite' => '5'], 'tailleId'],
        'quantité manquante' => [['pieceId' => 1, 'tailleId' => 1], 'nouvelleQuantite'],
        'quantité négative' => [['pieceId' => 1, 'tailleId' => 1, 'nouvelleQuantite' => '-3'], 'nouvelleQuantite'],
        'quantité non entière' => [['pieceId' => 1, 'tailleId' => 1, 'nouvelleQuantite' => 'cinquante'], 'nouvelleQuantite'],
        'motif inconnu' => [['pieceId' => 1, 'tailleId' => 1, 'nouvelleQuantite' => '5', 'motif' => 'HUMEUR'], 'motif'],
        'effectif modifié, qui se corrige sur la fiche école' => [['pieceId' => 1, 'tailleId' => 1, 'nouvelleQuantite' => '5', 'motif' => 'EFFECTIF_MODIFIE'], 'motif'],
    ]);

    // --- Droits (administrateur seul) ----------------------------------------------------------------

    it('montre la grille à l\'atelier sans le formulaire d\'ajustement', function () {
        Livewire::actingAs($this->atelier)->test(Planification::class)
            ->assertSee('Quantités à produire par pièce et par taille')
            ->assertSee('Les ajustements sont réservés à l\'administrateur.', false)
            ->assertDontSeeHtml('wire:submit="ajuster"');
    });

    it('refuse un ajustement envoyé par l\'atelier', function () {
        Livewire::actingAs($this->atelier)->test(Planification::class)
            ->set('pieceId', pieceParReference('CUL-MRO')->id)
            ->set('tailleId', tailleParCode('N3')->id)
            ->set('nouvelleQuantite', '60')
            ->call('ajuster')
            ->assertForbidden();

        expect(Ajustement::count())->toBe(0);
    });

    it('n\'affiche pas l\'auteur des ajustements : rien sur les personnes', function () {
        $this->service->ajusterA(pieceParReference('CUL-MRO'), tailleParCode('N3'), 60, MotifAjustement::MesuresReelles, $this->admin);

        Livewire::actingAs($this->atelier)->test(Planification::class)
            ->assertSee('54 → 60 · +6 · Mesures réelles')
            ->assertDontSee($this->admin->name);
    });
});

it('montre les états vides quand rien n\'est encore planifié', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('planification'))
        ->assertOk()
        ->assertSee('Rien à planifier pour l\'instant', false)
        ->assertSee('Aucune quantité planifiée.')
        ->assertSee('Aucun ajustement : le planifié est le besoin calculé.')
        ->assertSee('Aucune pièce à ajuster', false);
});
