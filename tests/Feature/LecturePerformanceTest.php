<?php

use App\Domain\LectureService;
use App\Models\Ecole;
use App\Models\Mouvement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Insère plus de 20 000 mouvements d'un coup, en SQL : 176 par case (pièce × taille), dont 121 entrées
 * en finitions et 55 stockages, répartis sur les 30 derniers jours. Hors du service, pour que la
 * préparation reste rapide : seule compte la lecture, que ce test chronomètre.
 */
function insererVingtMilleMouvements(): void
{
    $auteur = DB::table('users')->where('email', 'atelier@alpha-erp.test')->value('id');
    $cases = DB::table('pieces')->crossJoin('tailles')->get(['pieces.id as piece_id', 'tailles.id as taille_id']);

    foreach ($cases as $case) {
        foreach ([['ENTREE_FINITIONS', 121], ['STOCKAGE', 55]] as [$type, $nombre]) {
            DB::insert(
                "INSERT INTO mouvements (piece_id, taille_id, type, quantite, client_uuid, auteur_id, saisi_le, created_at)
                 SELECT ?::bigint, ?::bigint, ?::varchar, 1, gen_random_uuid(), ?::bigint, now() - ((g % 30) || ' days')::interval, now()
                 FROM generate_series(1, ?::int) g",
                [$case->piece_id, $case->taille_id, $type, $auteur, $nombre],
            );
        }
    }
}

/** Le meilleur de trois exécutions après une exécution à blanc, en millisecondes. */
function meilleurTemps(Closure $lecture): float
{
    $lecture();

    $temps = [];
    for ($i = 0; $i < 3; $i++) {
        $debut = hrtime(true);
        $lecture();
        $temps[] = (hrtime(true) - $debut) / 1_000_000;
    }

    return min($temps);
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    insererVingtMilleMouvements();
    $this->lecture = app(LectureService::class);
});

it('a bien plus de 20 000 mouvements à lire', function () {
    expect(Mouvement::count())->toBeGreaterThanOrEqual(20_000);
});

it('lit chaque écran en moins de 300 ms avec 20 000 mouvements', function (string $lecture) {
    $service = $this->lecture;
    $ecole = Ecole::where('nom', 'École D')->firstOrFail();

    $appel = match ($lecture) {
        'bilan' => fn () => $service->bilan(),
        'stock' => fn () => $service->stock(),
        'finitions' => fn () => $service->finitions(),
        'tableauDeBord' => fn () => $service->tableauDeBord(),
        'ficheEcole' => fn () => $service->ficheEcole($ecole),
    };

    expect(meilleurTemps($appel))->toBeLessThan(300.0);
})->with(['bilan', 'stock', 'finitions', 'tableauDeBord', 'ficheEcole']);

it('garde un nombre de requêtes borné, quel que soit le nombre de mouvements', function (string $lecture) {
    $service = $this->lecture;
    $ecole = Ecole::where('nom', 'École D')->firstOrFail();

    DB::flushQueryLog();
    DB::enableQueryLog();
    match ($lecture) {
        'stock' => $service->stock(),
        'finitions' => $service->finitions(),
        'tableauDeBord' => $service->tableauDeBord(),
        'ficheEcole' => $service->ficheEcole($ecole),
    };
    $requetes = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($requetes)->toBeLessThanOrEqual(30);
})->with(['stock', 'finitions', 'tableauDeBord', 'ficheEcole']);

it('lit le bilan des 20 000 mouvements sans perdre un seul reçu ni un seul stocké', function () {
    $total = $this->lecture->bilan()->total();

    // 19 pièces × 6 tailles × (121 entrées, 55 stockages) d'une pièce chacun.
    expect($total->recu)->toBe(19 * 6 * 121)
        ->and($total->stocke)->toBe(19 * 6 * 55)
        ->and($total->enFinitions())->toBe(19 * 6 * (121 - 55));
});
