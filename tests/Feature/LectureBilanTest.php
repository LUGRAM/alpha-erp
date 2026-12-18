<?php

use App\Domain\LectureService;
use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Enums\TypeMouvement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->lecture = app(LectureService::class);
});

// --- Le bilan : planifié, reçu, stocké, calculés depuis les journaux ----------------------------

it('ne montre rien de reçu ni de stocké avant le premier mouvement, et tout le planifié à faire', function () {
    $total = $this->lecture->bilan()->total();

    expect($total->planifie)->toBe(4535)
        ->and($total->recu)->toBe(0)
        ->and($total->stocke)->toBe(0)
        ->and($total->enFinitions())->toBe(0)
        ->and($total->chargeRestante())->toBe(4535)
        ->and($total->resteARecevoir())->toBe(4535)
        ->and($total->couverture())->toBe(0.0);
});

it('rend chaque chiffre attendu après le scénario de recette de seed-data.md', function () {
    jouerScenarioDeRecette();

    $total = $this->lecture->bilan()->total();

    // Planifié 4 535 + 6 d'ajustement ; reçu 30 + 60 ; stocké 20 ; en finitions 90 − 20.
    expect($total->planifie)->toBe(4541)
        ->and($total->recu)->toBe(90)
        ->and($total->stocke)->toBe(20)
        ->and($total->enFinitions())->toBe(70)
        ->and($total->chargeRestante())->toBe(4521)
        ->and($total->resteARecevoir())->toBe(4451);
});

it('rend les chiffres de la robe grise du scénario, par pièce puis par taille', function () {
    jouerScenarioDeRecette();

    $robe = $this->lecture->bilan()->ligne('ROB-GRI-DET-AZU-DEV');
    $n2 = $robe->cases['N2'];

    expect($robe->total()->planifie)->toBe(530)
        ->and($robe->total()->recu)->toBe(30)
        ->and($robe->total()->stocke)->toBe(20)
        ->and($robe->total()->enFinitions())->toBe(10)
        ->and($robe->total()->chargeRestante())->toBe(510)
        ->and($robe->total()->resteARecevoir())->toBe(500)
        // Étape 2 : « couverture N2 = 20/106 ».
        ->and($n2->planifie)->toBe(106)
        ->and($n2->stocke)->toBe(20)
        ->and($n2->couverture())->toEqualWithDelta(20 / 106, 1e-9);
});

it('rend les chiffres de la culotte marron du scénario : planifié 60 en N3, total 221', function () {
    jouerScenarioDeRecette();

    $culotte = $this->lecture->bilan()->ligne('CUL-MRO');

    expect($culotte->total()->planifie)->toBe(221)
        ->and($culotte->cases['N3']->planifie)->toBe(60)
        ->and($culotte->total()->recu)->toBe(60)
        ->and($culotte->total()->enFinitions())->toBe(60);
});

it('totalise par type de pièce', function () {
    jouerScenarioDeRecette();

    $parType = $this->lecture->bilan()->parType();

    expect(array_keys($parType))->toBe(['CHE', 'CUL', 'JUP', 'ROB'])
        ->and(array_map(fn ($bilan) => $bilan->planifie, $parType))->toBe(['CHE' => 1895, 'CUL' => 1321, 'JUP' => 580, 'ROB' => 745])
        ->and(array_map(fn ($bilan) => $bilan->stocke, $parType))->toBe(['CHE' => 0, 'CUL' => 0, 'JUP' => 0, 'ROB' => 20])
        ->and(array_map(fn ($bilan) => $bilan->recu, $parType))->toBe(['CHE' => 0, 'CUL' => 60, 'JUP' => 0, 'ROB' => 30]);
});

it('range les pièces par type, puis par référence', function () {
    $references = array_map(fn ($ligne) => $ligne->piece->reference, $this->lecture->bilan()->lignes);

    expect($references)->toBe([
        'CHE-AZU-COL-GRI', 'CHE-AZU-COL-MAR', 'CHE-BEI-CRA-MRO', 'CHE-MAY-COL-MAR',
        'CUL-GRI', 'CUL-MAR', 'CUL-MAR-BAN-AZU', 'CUL-MRO',
        'JUP-MAR',
        'ROB-GRI-DET-AZU-DEV', 'ROB-MRO-DET-BEI-DER',
    ]);
});

it('garde dans le bilan une pièce qui a des mouvements mais aucun planifié', function () {
    // JUP-GRI : aucune école B1 en jupe, donc rien de planifié, mais l'atelier en reçoit quand même.
    saisir('JUP-GRI', 'N3', TypeMouvement::EntreeFinitions, 5);

    $bilan = $this->lecture->bilan();
    $jupe = $bilan->ligne('JUP-GRI');

    expect($jupe)->not->toBeNull()
        ->and($jupe->total()->planifie)->toBe(0)
        ->and($jupe->total()->recu)->toBe(5)
        ->and($jupe->total()->couverture())->toBeNull()   // pas de couverture quand rien n'est planifié
        ->and($bilan->total()->recu)->toBe(5)
        ->and($bilan->total()->planifie)->toBe(4535);
});

it('ne calcule la couverture que s\'il y a un planifié, et la laisse dépasser 100 %', function () {
    stockerUnePartDe('JUP-MAR', 100);
    saisir('JUP-MAR', 'N3', TypeMouvement::EntreeFinitions, 10);
    saisir('JUP-MAR', 'N3', TypeMouvement::Stockage, 10);

    // 580 planifiés, 590 stockés : la couverture dépasse 1, le reste devient négatif.
    $jupe = $this->lecture->bilan()->ligne('JUP-MAR')->total();

    expect($jupe->stocke)->toBe(590)
        ->and($jupe->couverture())->toEqualWithDelta(590 / 580, 1e-9)
        ->and($jupe->chargeRestante())->toBe(-10);
});

// --- Dépassements du planifié -------------------------------------------------------------------

it('signale le dépassement de l\'étape 5, puis plus rien après l\'ajustement de l\'étape 6', function () {
    jouerScenarioDeRecette(avecAjustement: false);

    $depassements = $this->lecture->bilan()->depassements();

    expect($depassements)->toHaveCount(1)
        ->and($depassements[0]->piece->reference)->toBe('CUL-MRO')
        ->and($depassements[0]->taille->code)->toBe('N3')
        ->and($depassements[0]->planifie)->toBe(54)
        ->and($depassements[0]->recu)->toBe(60)
        ->and($depassements[0]->excedent)->toBe(6);

    // Étape 6 : l'ajustement relève le planifié à 60, la case ne dépasse plus.
    app(PlanificationService::class)->ajuster(
        pieceParReference('CUL-MRO'),
        tailleParCode('N3'),
        6,
        MotifAjustement::MesuresReelles,
        User::where('email', 'admin@alpha-erp.test')->firstOrFail(),
    );

    expect($this->lecture->bilan()->depassements())->toBe([]);
});

it('classe les dépassements du plus gros au plus petit', function () {
    saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 60);   // 54 planifiés : +6
    saisir('CUL-GRI', 'N2', TypeMouvement::EntreeFinitions, 150);  // 104 planifiés : +46
    saisir('JUP-GRI', 'N3', TypeMouvement::EntreeFinitions, 5);    // 0 planifié : +5

    $excedents = array_map(fn ($depassement) => [$depassement->piece->reference, $depassement->excedent], $this->lecture->bilan()->depassements());

    expect($excedents)->toBe([['CUL-GRI', 46], ['CUL-MRO', 6], ['JUP-GRI', 5]]);
});

// --- Stock ---------------------------------------------------------------------------------------

it('compte les références planifiées et celles dont la couverture est complète', function () {
    $avant = $this->lecture->stock();

    expect($avant->references())->toBe(11)
        ->and($avant->referencesCompletes())->toBe(0)
        ->and($avant->dernierStockage)->toBeNull();

    stockerUnePartDe('JUP-MAR', 100);

    $apres = $this->lecture->stock();

    expect($apres->references())->toBe(11)
        ->and($apres->referencesCompletes())->toBe(1)
        ->and($apres->bilan->ligne('JUP-MAR')->total()->couverture())->toBe(1.0);
});

it('ne compte pas une pièce sans planifié parmi les références', function () {
    saisir('JUP-GRI', 'N3', TypeMouvement::EntreeFinitions, 5);

    expect($this->lecture->stock()->references())->toBe(11);
});

it('donne les trois couvertures les plus faibles, de la plus faible à la moins faible', function () {
    stockerAvecTroisFaiblesCouvertures();

    $faibles = $this->lecture->stock()->bilan->couverturesLesPlusFaibles(3);

    expect(array_map(fn ($ligne) => $ligne->piece->reference, $faibles))
        ->toBe(['CUL-MAR-BAN-AZU', 'JUP-MAR', 'CHE-AZU-COL-MAR']);

    $couvertures = array_map(fn ($ligne) => $ligne->total()->couverture(), $faibles);

    expect($couvertures[0])->toBeLessThan($couvertures[1])
        ->and($couvertures[1])->toBeLessThan($couvertures[2])
        ->and($couvertures[2])->toBeLessThan(0.45);
});

it('classe à couverture égale par type puis par référence, et ignore les pièces sans planifié', function () {
    saisir('JUP-GRI', 'N3', TypeMouvement::EntreeFinitions, 5);
    saisir('JUP-GRI', 'N3', TypeMouvement::Stockage, 5);

    $faibles = $this->lecture->bilan()->couverturesLesPlusFaibles(3);

    // Toutes à 0 % : l'ordre est celui du bilan, et JUP-GRI (sans planifié) n'y figure pas.
    expect(array_map(fn ($ligne) => $ligne->piece->reference, $faibles))
        ->toBe(['CHE-AZU-COL-GRI', 'CHE-AZU-COL-MAR', 'CHE-BEI-CRA-MRO']);
});

it('donne le dernier stockage, pas la dernière entrée en finitions', function () {
    jouerScenarioDeRecette();
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 40);   // plus récent, mais ce n'est pas un stockage

    $dernier = $this->lecture->stock()->dernierStockage;

    expect($dernier->type)->toBe(TypeMouvement::Stockage)
        ->and($dernier->piece->reference)->toBe('ROB-GRI-DET-AZU-DEV')
        ->and($dernier->taille->code)->toBe('N2')
        ->and($dernier->quantite)->toBe(20);
});

// --- Finitions -----------------------------------------------------------------------------------

it('donne le reçu, l\'en-finitions, le stocké et le reste à recevoir de la page Finitions', function () {
    jouerScenarioDeRecette();

    $total = $this->lecture->finitions()->bilan->total();

    expect($total->recu)->toBe(90)
        ->and($total->enFinitions())->toBe(70)
        ->and($total->stocke)->toBe(20)
        ->and($total->resteARecevoir())->toBe(4451);
});

it('liste les derniers mouvements du plus récent au plus ancien', function () {
    jouerScenarioDeRecette();

    $derniers = $this->lecture->finitions()->derniersMouvements;

    expect(array_map(fn ($recent) => [$recent->mouvement->piece->reference, $recent->mouvement->taille->code, $recent->mouvement->type->value, $recent->mouvement->quantite], $derniers))
        ->toBe([
            ['CUL-MRO', 'N3', 'ENTREE_FINITIONS', 60],
            ['ROB-GRI-DET-AZU-DEV', 'N2', 'STOCKAGE', 20],
            ['ROB-GRI-DET-AZU-DEV', 'N2', 'ENTREE_FINITIONS', 30],
        ]);
});

it('limite le nombre de derniers mouvements', function () {
    jouerScenarioDeRecette();

    expect($this->lecture->finitions(limiteMouvements: 2)->derniersMouvements)->toHaveCount(2);
});

it('marque « dépassement » l\'entrée qui laisse sa case au-dessus du planifié, avec les ajustements', function () {
    jouerScenarioDeRecette(avecAjustement: false);

    // Planifié 54, reçu 60 : l'entrée de l'étape 5 est en dépassement.
    expect(array_map(fn ($recent) => $recent->depassement, $this->lecture->finitions()->derniersMouvements))
        ->toBe([true, false, false]);

    app(PlanificationService::class)->ajuster(
        pieceParReference('CUL-MRO'),
        tailleParCode('N3'),
        6,
        MotifAjustement::MesuresReelles,
        User::where('email', 'admin@alpha-erp.test')->firstOrFail(),
    );

    // Étape 6 : planifié 60, plus de dépassement.
    expect(array_map(fn ($recent) => $recent->depassement, $this->lecture->finitions()->derniersMouvements))
        ->toBe([false, false, false]);
});

it('ne marque en dépassement que les entrées qui suivent le franchissement du planifié', function () {
    saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 30);   // 30 reçus pour 54 : normal
    saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 30);   // 60 : franchit le planifié
    saisir('CUL-MRO', 'N2', TypeMouvement::EntreeFinitions, 10);   // autre case : normal
    saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 1);    // 61 : la case reste au-dessus

    $drapeaux = array_map(fn ($recent) => $recent->depassement, $this->lecture->finitions()->derniersMouvements);

    expect($drapeaux)->toBe([true, false, true, false]);   // du plus récent au plus ancien
});

it('ne marque jamais un stockage en dépassement', function () {
    saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 60);
    saisir('CUL-MRO', 'N3', TypeMouvement::Stockage, 60);

    expect($this->lecture->finitions()->derniersMouvements[0]->depassement)->toBeFalse();
});

it('n\'a besoin que d\'un nombre de requêtes fixe, quel que soit le nombre de mouvements', function () {
    $compter = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->lecture->finitions();
        $this->lecture->stock();
        $requetes = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $requetes;
    };

    // Avec quelques mouvements, puis avec des centaines de plus : le nombre de requêtes ne bouge pas.
    // (À vide, il est plus petit : les relations des mouvements ne se chargent que s'il y en a.)
    jouerScenarioDeRecette();
    $avec = $compter();

    stockerAvecTroisFaiblesCouvertures();

    expect($compter())->toBe($avec)
        ->and($avec)->toBeLessThanOrEqual(30);
});
