<?php

use App\Domain\Exceptions\CorrectionImpossible;
use App\Domain\Exceptions\JournalEnAjoutSeul;
use App\Domain\Lectures\MouvementRecent;
use App\Domain\LectureService;
use App\Domain\Mouvements\ResultatMouvement;
use App\Domain\MouvementService;
use App\Enums\TypeMouvement;
use App\Livewire\Finitions;
use App\Models\Mouvement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * Le mouvement CORRECTION (domain.md section 6, règle 7) : réservé à l'administrateur, motif obligatoire,
 * ni l'en-finitions ni le stock ne deviennent négatifs, et le journal reste en ajout seul.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
});

/** Corrige une case de CUL-GRI N3 au nom de l'administrateur. */
function corrigerCulotte(TypeMouvement $corrige, int $quantite, string $motif = 'Erreur de saisie', ?string $uuid = null): ResultatMouvement
{
    return app(MouvementService::class)->corriger(
        pieceParReference('CUL-GRI'),
        tailleParCode('N3'),
        $corrige,
        $quantite,
        $motif,
        $uuid ?? (string) Str::uuid(),
        User::where('email', 'admin@alpha-erp.test')->firstOrFail(),
    );
}

// --- Service -----------------------------------------------------------------------------------------------

it('retire une entrée saisie en trop, et garde les deux écritures', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30);

    $correction = corrigerCulotte(TypeMouvement::EntreeFinitions, 27, '  30 saisies au lieu de 3 ')->mouvement->fresh();

    expect(cumulsDeLaCase('CUL-GRI', 'N3'))->toBe(['recu' => 3, 'stocke' => 0, 'enFinitions' => 3])
        ->and(Mouvement::orderBy('id')->pluck('quantite')->all())->toBe([30, 27])
        ->and($correction->type)->toBe(TypeMouvement::Correction)
        ->and($correction->corrige)->toBe(TypeMouvement::EntreeFinitions)
        ->and($correction->motif)->toBe('30 saisies au lieu de 3')
        ->and($correction->auteur_id)->toBe($this->admin->id);
});

it('remet en finitions un stockage saisi par erreur', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30);
    saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 20);

    corrigerCulotte(TypeMouvement::Stockage, 18);

    expect(cumulsDeLaCase('CUL-GRI', 'N3'))->toBe(['recu' => 30, 'stocke' => 2, 'enFinitions' => 28]);
});

it('refuse de rendre l\'en-finitions ou le stock négatif', function (TypeMouvement $corrige, int $disponible) {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30);
    saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 20);

    try {
        corrigerCulotte($corrige, $disponible + 1);
        $this->fail('La correction aurait dû être refusée.');
    } catch (CorrectionImpossible $refus) {
        expect($refus->disponible)->toBe($disponible)
            ->and($refus->codeMetier())->toBe('CORRECTION_IMPOSSIBLE');
    }

    expect(Mouvement::count())->toBe(2);

    // Jusqu'à zéro, la correction passe.
    corrigerCulotte($corrige, $disponible);
    expect(min(cumulsDeLaCase('CUL-GRI', 'N3')))->toBe(0);
})->with([
    'entrée : 10 en finitions' => [TypeMouvement::EntreeFinitions, 10],
    'stockage : 20 en stock' => [TypeMouvement::Stockage, 20],
]);

it('ne corrige pas une taille avec les pièces d\'une autre', function () {
    saisir('CUL-GRI', 'N2', TypeMouvement::EntreeFinitions, 30);

    expect(fn () => corrigerCulotte(TypeMouvement::EntreeFinitions, 1))->toThrow(CorrectionImpossible::class);
});

it('exige un motif, un mouvement corrigeable et une quantité positive', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30);

    expect(fn () => corrigerCulotte(TypeMouvement::EntreeFinitions, 1, '   '))->toThrow(InvalidArgumentException::class, 'motif')
        ->and(fn () => corrigerCulotte(TypeMouvement::Correction, 1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => corrigerCulotte(TypeMouvement::EntreeFinitions, -1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => saisir('CUL-GRI', 'N3', TypeMouvement::Correction, 1))->toThrow(InvalidArgumentException::class, 'corriger()');

    expect(Mouvement::count())->toBe(1);
});

it('ne corrige qu\'une fois quand le même client_uuid est renvoyé', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30);
    $uuid = (string) Str::uuid();

    expect(corrigerCulotte(TypeMouvement::EntreeFinitions, 20, uuid: $uuid)->cree)->toBeTrue()
        ->and(corrigerCulotte(TypeMouvement::EntreeFinitions, 20, uuid: $uuid)->cree)->toBeFalse()
        ->and(cumulsDeLaCase('CUL-GRI', 'N3')['recu'])->toBe(10);
});

// --- Journal -----------------------------------------------------------------------------------------------

it('garde les corrections en ajout seul', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30);
    $correction = corrigerCulotte(TypeMouvement::EntreeFinitions, 5)->mouvement;

    expect(fn () => $correction->update(['motif' => 'autre']))->toThrow(JournalEnAjoutSeul::class)
        ->and(fn () => $correction->delete())->toThrow(JournalEnAjoutSeul::class)
        ->and(fn () => DB::transaction(fn () => DB::table('mouvements')->where('id', $correction->id)->update(['motif' => 'autre'])))
        ->toThrow(QueryException::class, 'en ajout seul')
        ->and(fn () => DB::transaction(fn () => DB::table('mouvements')->where('id', $correction->id)->delete()))
        ->toThrow(QueryException::class, 'en ajout seul');
});

it('refuse en base une correction incomplète, et un motif sur un autre mouvement', function (array $colonnes) {
    $modele = saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30)->mouvement;

    expect(fn () => DB::transaction(fn () => DB::table('mouvements')->insert($colonnes + [
        'piece_id' => $modele->piece_id,
        'taille_id' => $modele->taille_id,
        'quantite' => 1,
        'client_uuid' => (string) Str::uuid(),
        'auteur_id' => $modele->auteur_id,
        'saisi_le' => now(),
    ])))->toThrow(QueryException::class, 'mouvements_correction_complete');
})->with([
    'sans rien' => [['type' => 'CORRECTION']],
    'sans motif' => [['type' => 'CORRECTION', 'corrige' => 'STOCKAGE']],
    'motif vide' => [['type' => 'CORRECTION', 'corrige' => 'STOCKAGE', 'motif' => '  ']],
    'corrige une correction' => [['type' => 'CORRECTION', 'corrige' => 'CORRECTION', 'motif' => 'x']],
    'motif sur un stockage' => [['type' => 'STOCKAGE', 'motif' => 'x']],
]);

// --- Lectures ----------------------------------------------------------------------------------------------

it('déduit les corrections du bilan, des dépassements et des derniers mouvements', function () {
    // Planifié de CUL-GRI N3 : 130.
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 140);
    $lectures = app(LectureService::class);
    expect($lectures->bilan()->depassements())->toHaveCount(1);

    corrigerCulotte(TypeMouvement::EntreeFinitions, 40);
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 20);

    $case = $lectures->bilan()->ligne('CUL-GRI')->cases['N3'];
    $recents = $lectures->finitions()->derniersMouvements;

    expect([$case->recu, $case->stocke, $case->enFinitions()])->toBe([120, 0, 120])
        ->and($lectures->bilan()->depassements())->toBe([])
        ->and(array_map(fn (MouvementRecent $recent) => $recent->depassement, $recents))->toBe([false, false, true]);
});

it('déduit les corrections de stockage de la cadence, sans la rendre négative', function () {
    // Le mercredi 3 mars 2027 est un jour travaillé.
    $jour = CarbonImmutable::parse('2027-03-03 10:00');
    $cadence = fn () => app(LectureService::class)->finitions($jour)->cadences->stockage;

    $this->travelTo($jour->subMonth());
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 100);
    saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 40);

    $this->travelTo($jour);
    saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 50);
    corrigerCulotte(TypeMouvement::Stockage, 10);
    expect($cadence())->toBe(8.0);

    corrigerCulotte(TypeMouvement::Stockage, 60);
    expect($cadence())->toBe(0.0);
});

// --- Écran -------------------------------------------------------------------------------------------------

it('laisse l\'administrateur corriger depuis l\'écran Finitions', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30);

    $ecran = Livewire::actingAs($this->admin)->test(Finitions::class)
        ->assertDontSee('Motif (obligatoire)')
        ->set('type', TypeMouvement::Correction->value)
        ->assertSee('Mouvement à corriger')
        ->assertSee('Quantité à retirer')
        ->set('pieceId', pieceParReference('CUL-GRI')->id)
        ->set('tailleId', tailleParCode('N3')->id)
        ->set('corrige', TypeMouvement::EntreeFinitions->value)
        ->set('quantite', '27')
        ->call('enregistrer')
        ->assertHasErrors('motif');
    expect(Mouvement::count())->toBe(1);

    $ecran->set('motif', '30 saisies au lieu de 3')
        ->set('quantite', '31')
        ->call('enregistrer')
        ->assertHasErrors('refus')
        ->assertSee('Correction de 31 refusée : 30 seulement en finitions pour Culotte grise, N°3.')
        ->set('quantite', '27')
        ->call('enregistrer')
        ->assertHasNoErrors()
        ->assertSee('Enregistré : Correction (Entrée en finitions), Culotte grise, N°3, −27.')
        ->assertSee('30 saisies au lieu de 3')
        ->assertSet('motif', '');

    expect(cumulsDeLaCase('CUL-GRI', 'N3')['recu'])->toBe(3);
});

it('refuse la correction à l\'atelier, à l\'écran et côté serveur', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 30);

    expect($this->admin->can('corriger', Mouvement::class))->toBeTrue()
        ->and($this->atelier->can('corriger', Mouvement::class))->toBeFalse();

    Livewire::actingAs($this->atelier)->test(Finitions::class)
        ->assertDontSeeHtml('value="CORRECTION"')
        ->set('type', TypeMouvement::Correction->value)
        ->set('pieceId', pieceParReference('CUL-GRI')->id)
        ->set('tailleId', tailleParCode('N3')->id)
        ->set('quantite', '5')
        ->set('motif', 'Erreur')
        ->call('enregistrer')
        ->assertForbidden();

    expect(Mouvement::count())->toBe(1);
});
