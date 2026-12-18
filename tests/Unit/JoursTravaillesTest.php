<?php

use App\Domain\Lectures\JoursTravailles;
use Carbon\CarbonImmutable;

/** @param list<CarbonImmutable> $jours */
function datesDe(array $jours): array
{
    return array_map(fn (CarbonImmutable $jour) => $jour->toDateString(), $jours);
}

/*
 * Calendrier de référence : lundi 21 décembre 2026 … lundi 4 janvier 2027.
 * Jours travaillés : lundi, mardi, mercredi, jeudi, samedi. Le vendredi le marché est fermé ; le
 * dimanche est exceptionnel et non compté (domain.md section 1).
 */

it('travaille du lundi au jeudi et le samedi, jamais le vendredi ni le dimanche', function (string $date, string $jour, bool $attendu) {
    $jourDeLaSemaine = CarbonImmutable::parse($date);

    expect($jourDeLaSemaine->locale('fr')->dayName)->toBe($jour)   // garde-fou : la date est bien le jour annoncé
        ->and(JoursTravailles::estTravaille($jourDeLaSemaine))->toBe($attendu);
})->with([
    'lundi' => ['2026-12-21', 'lundi', true],
    'mardi' => ['2026-12-22', 'mardi', true],
    'mercredi' => ['2026-12-23', 'mercredi', true],
    'jeudi' => ['2026-12-24', 'jeudi', true],
    'vendredi' => ['2026-12-25', 'vendredi', false],
    'samedi' => ['2026-12-26', 'samedi', true],
    'dimanche' => ['2026-12-27', 'dimanche', false],
]);

it('donne les cinq derniers jours travaillés, vendredis et dimanches écartés', function () {
    // Jusqu'au lundi 28 : le dimanche 27 et le vendredi 25 sont sautés.
    expect(datesDe(JoursTravailles::derniers(5, CarbonImmutable::parse('2026-12-28'))))
        ->toBe(['2026-12-22', '2026-12-23', '2026-12-24', '2026-12-26', '2026-12-28']);
});

it('compte le jour même s\'il est travaillé, pas s\'il ne l\'est pas', function () {
    // Un dimanche : on part du samedi.
    expect(datesDe(JoursTravailles::derniers(5, CarbonImmutable::parse('2026-12-27'))))
        ->toBe(['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-26']);

    // Un vendredi : on part du jeudi, et le dimanche 20 est sauté.
    expect(datesDe(JoursTravailles::derniers(5, CarbonImmutable::parse('2026-12-25'))))
        ->toBe(['2026-12-19', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24']);
});

it('ignore l\'heure du jour', function () {
    expect(datesDe(JoursTravailles::derniers(2, CarbonImmutable::parse('2026-12-28 23:59:59'))))
        ->toBe(['2026-12-26', '2026-12-28']);
});

it('compte les jours travaillés restants jusqu\'à la rentrée, rentrée exclue', function (string $depuis, string $rentree, int $attendu) {
    expect(JoursTravailles::restants(CarbonImmutable::parse($depuis), CarbonImmutable::parse($rentree)))->toBe($attendu);
})->with([
    'deux semaines, vendredis et dimanches ignorés' => ['2026-12-21', '2027-01-04', 10],   // 4 + samedi + 4 + samedi
    'depuis un lundi, une semaine plus tard' => ['2026-12-28', '2027-01-04', 5],
    'depuis un dimanche : il ne compte pas' => ['2026-12-27', '2027-01-04', 5],
    'le dernier samedi avant la rentrée' => ['2027-01-02', '2027-01-04', 1],
    'rentrée un vendredi : la semaine jusqu\'au jeudi' => ['2026-12-21', '2026-12-25', 4],
    'rentrée le jour même' => ['2026-12-28', '2026-12-28', 0],
    'rentrée déjà passée' => ['2026-12-28', '2026-12-21', 0],
]);

it('compte comme une énumération jour par jour, quelles que soient les dates', function () {
    mt_srand(2027);
    $ecarts = [];

    for ($i = 0; $i < 200; $i++) {
        $depuis = CarbonImmutable::parse('2026-12-01')->addDays(mt_rand(0, 400));
        $rentree = $depuis->addDays(mt_rand(0, 120));

        $attendu = 0;
        for ($jour = $depuis; $jour < $rentree; $jour = $jour->addDay()) {
            $attendu += in_array($jour->dayOfWeekIso, [1, 2, 3, 4, 6], true) ? 1 : 0;
        }

        $obtenu = JoursTravailles::restants($depuis, $rentree);
        if ($obtenu !== $attendu) {
            $ecarts[] = "{$depuis->toDateString()} → {$rentree->toDateString()} : {$obtenu} au lieu de {$attendu}";
        }
    }

    expect($ecarts)->toBe([]);
});
