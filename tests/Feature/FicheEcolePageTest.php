<?php

use App\Domain\EcoleService;
use App\Domain\Exceptions\EcoleRefusee;
use App\Domain\Lectures\ApercuModificationEcole;
use App\Domain\Lectures\LigneDeTenue;
use App\Domain\Lectures\PieceModifiee;
use App\Domain\LectureService;
use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Enums\TenueFilles;
use App\Enums\TypeMouvement;
use App\Livewire\FicheEcole;
use App\Models\Ajustement;
use App\Models\Mouvement;
use App\Models\Parametre;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Number;
use Livewire\Livewire;

/**
 * Sous-page Fiche école (phase 6), sur l'école D de la maquette : base B4 (AZU/MAR, culotte à bandes),
 * filles en jupe, 270 garçons et 270 filles. La base B1 (AZU/GRI) est celle de l'école A, dont les filles
 * sont en robe. Les codes de base se lisent : une transaction de test annulée ne rend pas ses numéros.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
    $this->service = app(EcoleService::class);
    $this->lecture = app(LectureService::class);
    $this->d = ecoleNommee('École D');
    $this->b1 = ecoleNommee('École A')->base;
    $this->b4 = $this->d->base;
});

/** @return array<string, array{int, int}> référence => [avant, après] */
function changementsDe(ApercuModificationEcole $apercu): array
{
    $changements = [];

    foreach ($apercu->pieces as $piece) {
        $changements[$piece->piece->reference] = [$piece->avant, $piece->apres];
    }

    return $changements;
}

/** Le planifié d'une pièce, toutes tailles confondues ; 0 si elle n'est plus dans la grille. */
function planifieDe(string $reference): int
{
    $cellules = app(PlanificationService::class)->grille()->ligne($reference)?->cellules ?? [];

    return array_sum(array_map(fn ($cellule) => $cellule->planifie(), $cellules));
}

// --- Tenue -------------------------------------------------------------------------------------------------

it('dit ce que portent les garçons, puis les filles', function (string $ecole, array $attendu) {
    $tenue = $this->lecture->ficheEcole(ecoleNommee($ecole))->tenue;

    expect(array_map(fn (LigneDeTenue $ligne) => [$ligne->groupe, $ligne->piece->reference, $ligne->commeLesGarcons], $tenue))
        ->toBe($attendu);
})->with([
    'filles en jupe : la chemise des garçons' => ['École D', [
        ['garcons', 'CHE-AZU-COL-MAR', false],
        ['garcons', 'CUL-MAR-BAN-AZU', false],
        ['filles', 'CHE-AZU-COL-MAR', true],
        ['filles', 'JUP-MAR', false],
    ]],
    'filles en robe : la robe seule' => ['École A', [
        ['garcons', 'CHE-AZU-COL-GRI', false],
        ['garcons', 'CUL-GRI', false],
        ['filles', 'ROB-GRI-DET-AZU-DEV', false],
    ]],
]);

it('dit la tenue des filles même dans une école sans fille', function () {
    $ecole = $this->service->creer('École E', 100, 0, $this->b1, TenueFilles::Jupe);
    $fiche = $this->lecture->ficheEcole($ecole);

    expect($fiche->tenue)->toHaveCount(4)
        ->and(array_map(fn ($piece) => $piece->piece->reference, $fiche->pieces))->toBe(['CHE-AZU-COL-GRI', 'CUL-GRI']);
});

it('met les pièces partagées avant les autres', function () {
    $pieces = $this->lecture->ficheEcole($this->d)->piecesPartageesDabord();

    expect(array_map(fn ($piece) => [$piece->piece->reference, nomsDesEcoles($piece->autresEcoles)], $pieces))->toBe([
        ['JUP-MAR', ['École B']],
        ['CHE-AZU-COL-MAR', []],
        ['CUL-MAR-BAN-AZU', []],
    ]);
});

// --- Aperçu du changement ----------------------------------------------------------------------------------

it('annonce les pièces qui changent avec une autre base', function () {
    $apercu = $this->lecture->apercuModification($this->d, 270, 270, $this->b1, TenueFilles::Jupe);

    expect(changementsDe($apercu))->toBe([
        'CHE-AZU-COL-GRI' => [0, 540],
        'CHE-AZU-COL-MAR' => [540, 0],
        'CUL-GRI' => [0, 270],
        'CUL-MAR-BAN-AZU' => [270, 0],
        'JUP-GRI' => [0, 270],
        'JUP-MAR' => [270, 0],
    ])
        ->and([$apercu->piecesAvant, $apercu->piecesApres])->toBe([1080, 1080]);
});

it('annonce les pièces qui changent avec une autre tenue des filles', function () {
    $apercu = $this->lecture->apercuModification($this->d, 270, 270, $this->b4, TenueFilles::RobeDevant);

    // Les filles quittent la chemise des garçons et la jupe ; la culotte ne bouge pas.
    expect(changementsDe($apercu))->toBe([
        'CHE-AZU-COL-MAR' => [540, 270],
        'JUP-MAR' => [270, 0],
        'ROB-MAR-DET-AZU-DEV' => [0, 270],
    ])->and([$apercu->piecesAvant, $apercu->piecesApres])->toBe([1080, 810]);
});

it('n\'annonce rien pour la base et la tenue actuelles', function () {
    $apercu = $this->lecture->apercuModification($this->d, 270, 270, $this->b4, TenueFilles::Jupe);

    expect($apercu->pieces)->toBe([]);
});

it('signale les pièces déjà reçues au-delà de leur nouveau planifié', function () {
    saisir('CUL-MAR-BAN-AZU', 'N2', TypeMouvement::EntreeFinitions, 30);
    saisir('JUP-MAR', 'N2', TypeMouvement::EntreeFinitions, 30);   // l'école B garde un planifié de 310
    app(PlanificationService::class)->ajuster(pieceParReference('CUL-MAR-BAN-AZU'), tailleParCode('N2'), 10, MotifAjustement::MargeSecurite, $this->admin);

    $apercu = $this->lecture->apercuModification($this->d, 270, 270, $this->b1, TenueFilles::Jupe);
    $depassements = array_map(
        fn (PieceModifiee $piece) => [$piece->piece->reference, $piece->recu, $piece->planifieApres, $piece->depassement()],
        $apercu->depassements(),
    );

    // L'ajustement de 10 reste au planifié, même sans école qui porte la culotte.
    expect($depassements)->toBe([['CUL-MAR-BAN-AZU', 30, 10, 20]]);
});

// --- Modification ------------------------------------------------------------------------------------------

it('change la base : le planifié suit l\'aperçu, les journaux ne bougent pas', function () {
    saisir('CUL-MAR-BAN-AZU', 'N2', TypeMouvement::EntreeFinitions, 30);
    app(PlanificationService::class)->ajuster(pieceParReference('JUP-MAR'), tailleParCode('N3'), 5, MotifAjustement::MargeSecurite, $this->admin);
    $journaux = [Mouvement::count(), Ajustement::count()];
    $apercu = $this->lecture->apercuModification($this->d, 270, 270, $this->b1, TenueFilles::Jupe);

    $ecole = $this->service->modifier($this->d, 'École D', 270, 270, $this->b1, TenueFilles::Jupe);

    expect($ecole->base->is($this->b1))->toBeTrue()
        ->and(ecoleNommee('École D')->base_id)->toBe($this->b1->id)
        ->and([Mouvement::count(), Ajustement::count()])->toBe($journaux)
        ->and($apercu->pieces)->toHaveCount(6);

    foreach ($apercu->pieces as $piece) {
        expect(planifieDe($piece->piece->reference))->toBe($piece->planifieApres, $piece->piece->reference);
    }

    // Ce qui est déjà en finitions reste visible, même sans planifié.
    expect($this->lecture->bilan()->ligne('CUL-MAR-BAN-AZU')->total()->recu)->toBe(30);
});

it('annonce le bon planifié avec un coefficient décimal, arrondi sur le total des écoles', function () {
    Parametre::enregistrer(['coefficient_jup' => 1.01, 'coefficient_che' => 1.37]);
    $apercu = $this->lecture->apercuModification($this->d, 271, 283, $this->b4, TenueFilles::Jupe);

    $this->service->modifier($this->d, 'École D', 271, 283, $this->b4, TenueFilles::Jupe);

    expect($apercu->pieces)->toHaveCount(3);
    foreach ($apercu->pieces as $piece) {
        expect($piece->planifieApres)->toBe(planifieDe($piece->piece->reference), $piece->piece->reference);
    }
});

it('refuse une modification qui ne change rien', function () {
    expect(fn () => $this->service->modifier($this->d, 'École D', 270, 270, $this->b4, TenueFilles::Jupe))
        ->toThrow(EcoleRefusee::class, 'Rien à modifier : École D a déjà ces informations.');
});

// --- Écran -------------------------------------------------------------------------------------------------

it('affiche la fiche de l\'école D comme sur la maquette', function () {
    Livewire::actingAs($this->admin)
        ->test(FicheEcole::class, ['ecole' => $this->d])
        ->assertSeeInOrder([
            'Écoles et effectifs', 'École D', "Base {$this->b4->code}, filles en jupe",
            'Effectif', '540', 'Garçons', '270', 'Filles', '270', 'Pièces à produire', Number::format(1080),
            "Tenue, base {$this->b4->code}",
            'Couleurs', 'Bleu azur / bleu marine',
            'Garçons', 'Chemise bleu azur, col et bandes de manches bleu marine',
            'Garçons', 'Culotte bleu marine, bandes bleu azur',
            'Filles', 'Même chemise que les garçons',
            'Filles', 'Jupe bleu marine',
            'Pièces partagées',
            'Jupe bleu marine', 'École B',
            'Chemise bleu azur, col bleu marine', 'Aucune autre école',
            "Modifier l'école",
            'Pièces à produire par taille',
            'Référence', 'N°0', 'N°5', 'Total',
            'CHE-AZU-COL-MAR', '54', '81', '108', '135', '97', '65', '540',
            'CUL-MAR-BAN-AZU', 'JUP-MAR',
            'Total', '108', '163', '216', '269', '195', '129', Number::format(1080),
        ])
        ->assertSee("Les filles en jupe portent la même chemise que les garçons de l'école.", false)
        ->assertDontSee('wire:submit="modifier"', false);
});

it('dit que les filles en robe ne portent que la robe', function () {
    Livewire::actingAs($this->atelier)
        ->test(FicheEcole::class, ['ecole' => ecoleNommee('École A')])
        ->assertSee('filles en robe, devant avec col')
        ->assertSee('Les filles en robe ne portent que la robe : ni chemise, ni jupe.')
        ->assertDontSee('Même chemise que les garçons');
});

it('ouvre le formulaire, montre ce qui change, puis enregistre', function () {
    saisir('CUL-MAR-BAN-AZU', 'N2', TypeMouvement::EntreeFinitions, 30);

    Livewire::actingAs($this->admin)
        ->test(FicheEcole::class, ['ecole' => $this->d])
        ->call('ouvrirModification')
        ->assertSet('baseId', $this->b4->id)
        ->assertSet('tenue', TenueFilles::Jupe->value)
        ->assertSee('Aucune quantité ne change.')
        ->set('baseId', (string) $this->b1->id)
        ->assertSee('Ce qui change pour École D')
        ->assertSee('CHE-AZU-COL-GRI')
        ->assertSee('0 → 540')
        ->assertSee('Déjà reçues en finitions : 30, pour un planifié qui passe à 0.')
        ->assertSee('270 → 0')
        ->assertSee(Number::format(1080).' → '.Number::format(1080))
        ->call('modifier')
        ->assertHasNoErrors()
        ->assertSet('modification', false)
        ->assertSee("Modification enregistrée : École D, 270 garçons et 270 filles, base {$this->b1->code}, filles en jupe. La planification est recalculée.")
        ->assertSee("Tenue, base {$this->b1->code}")
        ->assertSee('CHE-AZU-COL-GRI')
        ->assertDontSee('CHE-AZU-COL-MAR');

    expect(ecoleNommee('École D')->base_id)->toBe($this->b1->id);
});

it('corrige le nom et les effectifs, et le planifié suit', function () {
    Livewire::actingAs($this->admin)
        ->test(FicheEcole::class, ['ecole' => $this->d])
        ->call('ouvrirModification')
        ->assertSet('nom', 'École D')
        ->assertSet('garcons', 270)
        ->assertSet('filles', 270)
        ->set('garcons', '')
        ->assertSee('Indiquez les garçons et les filles')
        ->set('garcons', '300')
        ->assertSee('540 → 570')
        ->assertSee('270 → 300')
        ->set('nom', '  Lycée   Delta ')
        ->call('modifier')
        ->assertHasNoErrors()
        ->assertSee('Modification enregistrée : Lycée Delta, 300 garçons et 270 filles');

    expect(ecoleNommee('Lycée Delta')->is($this->d))->toBeTrue()
        ->and(planifieDe('CHE-AZU-COL-MAR'))->toBe(570)
        ->and(planifieDe('CUL-MAR-BAN-AZU'))->toBe(300)
        ->and(planifieDe('JUP-MAR'))->toBe(580);
});

it('laisse une école changer la casse de son propre nom', function () {
    $this->service->modifier($this->d, 'ÉCOLE D', 270, 270, $this->b4, TenueFilles::Jupe);

    expect($this->d->fresh()->nom)->toBe('ÉCOLE D');
});

it('annule sans rien changer', function () {
    Livewire::actingAs($this->admin)
        ->test(FicheEcole::class, ['ecole' => $this->d])
        ->call('ouvrirModification')
        ->set('baseId', (string) $this->b1->id)
        ->call('annulerModification')
        ->assertSet('modification', false)
        ->assertDontSee('Ce qui change pour');

    expect(ecoleNommee('École D')->base_id)->toBe($this->b4->id);
});

it('refuse à l\'écran une saisie invalide ou sans changement', function (array $saisie, string $champ) {
    $composant = Livewire::actingAs($this->admin)
        ->test(FicheEcole::class, ['ecole' => $this->d])
        ->call('ouvrirModification');

    foreach ($saisie as $propriete => $valeur) {
        $composant->set($propriete, $valeur);
    }

    $composant->call('modifier')->assertHasErrors($champ)->assertSet('modification', true);

    expect(ecoleNommee('École D')->only('effectif_garcons', 'effectif_filles', 'base_id', 'tenue_filles'))
        ->toBe(['effectif_garcons' => 270, 'effectif_filles' => 270, 'base_id' => $this->b4->id, 'tenue_filles' => TenueFilles::Jupe]);
})->with([
    'sans changement' => [[], 'modification'],
    'base inconnue' => [['baseId' => '999999'], 'baseId'],
    'base qui n\'est pas un numéro' => [['baseId' => 'B1'], 'baseId'],
    'sans nom' => [['nom' => '  '], 'nom'],
    'nom d\'une autre école' => [['nom' => 'école a'], 'nom'],
    'garçons négatifs' => [['garcons' => '-3'], 'garcons'],
    'filles non entières' => [['filles' => '12,5'], 'filles'],
    'aucun élève' => [['garcons' => '0', 'filles' => '0'], 'effectifs'],
    'tenue inconnue' => [['tenue' => 'KILT'], 'tenue'],
]);

it('montre la fiche en lecture seule à l\'atelier', function () {
    Livewire::actingAs($this->atelier)
        ->test(FicheEcole::class, ['ecole' => $this->d])
        ->assertSee('CHE-AZU-COL-MAR')
        ->assertDontSee("Modifier l'école", false)
        ->set('modification', true)
        ->assertDontSee('wire:submit="modifier"', false);
});

it('refuse la modification à l\'atelier', function () {
    Livewire::actingAs($this->atelier)
        ->test(FicheEcole::class, ['ecole' => $this->d])
        ->call('ouvrirModification')
        ->assertForbidden();

    Livewire::actingAs($this->atelier)
        ->test(FicheEcole::class, ['ecole' => $this->d])
        ->set('nom', 'École pirate')
        ->set('garcons', '1')
        ->set('filles', '1')
        ->set('baseId', (string) $this->b1->id)
        ->set('tenue', TenueFilles::Jupe->value)
        ->call('modifier')
        ->assertForbidden();

    expect(ecoleNommee('École D')->base_id)->toBe($this->b4->id);
});
