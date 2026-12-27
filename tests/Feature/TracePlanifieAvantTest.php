<?php

use App\Domain\LectureService;
use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Enums\TypeMouvement;
use App\Livewire\Planification;
use App\Models\Ajustement;
use App\Models\Parametre;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Livewire\Livewire;

/**
 * `ajustements.planifie_avant` (décision du propriétaire, 25 décembre 2026) : le planifié de la case au
 * moment de l'ajustement, pour afficher « 54 → 60 » dans l'historique. C'est une trace historique, pas
 * un total : elle est écrite une fois, avec l'ajustement, et aucun calcul ne la lit (domain.md section 5).
 */
beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $this->service = app(PlanificationService::class);
});

/**
 * Tout ce qui se calcule à partir du planifié : grille, planifié d'une case, bilan (stock, couverture,
 * charge restante), tableau de bord (alertes, dépassements, cadence requise), Stock et Finitions.
 */
function toutCeQuiSeCalcule(): array
{
    $planification = app(PlanificationService::class);
    $lectures = app(LectureService::class);
    $lundi = CarbonImmutable::parse('2026-12-28');

    $grille = $planification->grille();
    $bilan = $lectures->bilan();
    $tableau = $lectures->tableauDeBord($lundi);
    $stock = $lectures->stock();

    return [
        'grille' => array_map(fn ($ligne) => [$ligne->piece->reference, array_map(fn ($cellule) => [$cellule->calcule, $cellule->ajustement, $cellule->planifie()], $ligne->cellules)], $grille->lignes),
        'totalGrille' => $grille->totalGeneral(),
        'planifieCase' => $planification->planifie(pieceParReference('CUL-MRO'), tailleParCode('N3')),
        'bilan' => array_map(fn ($ligne) => [
            $ligne->piece->reference,
            $ligne->total()->planifie,
            $ligne->total()->stocke,
            $ligne->total()->couverture(),
            $ligne->total()->couverturePourcent(),
            $ligne->total()->chargeRestante(),
        ], $bilan->lignes),
        'alertes' => array_map(fn ($alerte) => [$alerte->piece->reference, $alerte->pourcent], $tableau->alertesCouverture),
        'depassements' => array_map(fn ($depassement) => [$depassement->piece->reference, $depassement->taille->code, $depassement->excedent], $tableau->depassements),
        'cadenceRequise' => $tableau->cadences->requise,
        'references' => [$stock->references(), $stock->referencesCompletes()],
        'finitions' => $lectures->finitions($lundi)->bilan->total(),
    ];
}

/** Réécrit en base la trace de tous les ajustements, en suspendant le déclencheur du journal (le test est annulé ensuite). */
function falsifierLesTraces(int $valeur): void
{
    DB::statement('ALTER TABLE ajustements DISABLE TRIGGER ajustements_ajout_seul');
    DB::table('ajustements')->update(['planifie_avant' => $valeur]);
    DB::statement('ALTER TABLE ajustements ENABLE TRIGGER ajustements_ajout_seul');
}

it('écrit à la création le planifié sur lequel l\'écart a été calculé', function () {
    $culotte = pieceParReference('CUL-MRO');
    $n3 = tailleParCode('N3');

    $premier = $this->service->ajusterA($culotte, $n3, 60, MotifAjustement::MesuresReelles, $this->admin);
    $second = $this->service->ajuster($culotte, $n3, -4, MotifAjustement::Autre, $this->admin);

    expect([$premier->planifie_avant, $premier->delta, $premier->planifieApres()])->toBe([54, 6, 60])
        ->and([$second->planifie_avant, $second->delta, $second->planifieApres()])->toBe([60, -4, 56])
        ->and(Ajustement::find($second->id)->planifie_avant)->toBe(60);
});

it('ne fait dépendre aucun calcul de planifie_avant', function () {
    Parametre::enregistrer(['date_limite_stock' => '2027-01-04']);
    jouerScenarioDeRecette();                        // ajustement CUL-MRO N3 +6, mouvements, stock
    stockerUnePartDe('JUP-MAR', 30);
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 200);   // un dépassement
    $this->service->ajusterA(pieceParReference('JUP-MAR'), tailleParCode('N2'), 100, MotifAjustement::MargeSecurite, $this->admin);

    $avant = toutCeQuiSeCalcule();

    falsifierLesTraces(999999);

    expect(DB::table('ajustements')->pluck('planifie_avant')->unique()->all())->toBe([999999])
        ->and(toutCeQuiSeCalcule())->toEqual($avant);
});

it('affiche dans l\'historique la trace telle qu\'elle a été écrite, sans la recalculer', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00'));
    $this->service->ajusterA(pieceParReference('CUL-MRO'), tailleParCode('N3'), 60, MotifAjustement::MesuresReelles, $this->admin);

    Livewire::actingAs($this->admin)->test(Planification::class)
        ->assertSee('54 → 60 · +6 · Mesures réelles · 28 nov.');

    // La trace falsifiée change l'affichage de l'historique, mais pas le planifié de la grille (60).
    falsifierLesTraces(40);

    Livewire::actingAs($this->admin)->test(Planification::class)
        ->assertSee('40 → 46 · +6 · Mesures réelles · 28 nov.')
        ->assertSeeHtml('title="Calculé 54, ajusté +6"')
        ->assertSee(Number::format(60).'<span class="sr-only"> (ajusté +6)</span>', false);
});

it('ne lit planifie_avant dans aucun service de calcul', function () {
    $sources = [
        app_path('Domain/LectureService.php'),
        app_path('Domain/MouvementService.php'),
        ...glob(app_path('Domain/Lectures/*.php')),
        ...glob(app_path('Domain/Planification/*.php')),
        ...glob(app_path('Domain/Mouvements/*.php')),
    ];

    foreach ($sources as $source) {
        expect(file_get_contents($source))->not->toContain('planifie_avant', $source);
    }

    // Dans PlanificationService, une seule occurrence : l'écriture de la trace à la création de l'ajustement.
    expect(substr_count(file_get_contents(app_path('Domain/PlanificationService.php')), "'planifie_avant' =>"))->toBe(1);
});
