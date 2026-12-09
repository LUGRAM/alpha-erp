<?php

use App\Domain\Planification\PlusFortReste;

function poidsParDefaut(): array
{
    // Répartition par défaut de seed-data.md (10, 15, 20, 25, 18 et 12 %), en centièmes de pourcent.
    return [1000, 1500, 2000, 2500, 1800, 1200];
}

it("répartit 530 pièces en 53, 80, 106, 132, 95 et 64 (plus fort reste, puis la plus petite taille d'abord)", function () {
    // Quotas : 53 ; 79,5 ; 106 ; 132,5 ; 95,4 ; 63,6. Les deux unités restantes vont à N5 (0,6),
    // puis à N1 plutôt qu'à N3 (0,5 chacun) parce que N1 est la plus petite taille.
    expect(PlusFortReste::repartir(530, poidsParDefaut()))->toBe([53, 80, 106, 132, 95, 64]);
});

it("sert d'abord la plus petite taille quand deux restes sont égaux", function () {
    expect(PlusFortReste::repartir(2, [1, 1, 1]))->toBe([1, 1, 0])
        ->and(PlusFortReste::repartir(1, [1, 1, 1]))->toBe([1, 0, 0]);
});

it("suit l'ordre fourni et en conserve les clés", function () {
    // 11 en deux parts égales : la seule unité en trop va au premier de la liste, pas à la plus petite clé.
    expect(PlusFortReste::repartir(11, [7 => 1, 3 => 1]))->toBe([7 => 6, 3 => 5]);
});

it("fait toujours égaler la somme des parts au total, chaque part restant à moins d'une unité de son quota", function (array $poids) {
    $somme = array_sum($poids);
    $ecarts = [];

    foreach (range(0, 1500) as $total) {
        $parts = PlusFortReste::repartir($total, $poids);

        if (array_sum($parts) !== $total) {
            $ecarts[] = "total {$total} : la somme des parts vaut ".array_sum($parts);
        }

        foreach ($poids as $i => $poidsDeLaPart) {
            // Calcul en entiers : le quota exact est $produit / $somme.
            $produit = $total * $poidsDeLaPart;
            $plancher = intdiv($produit, $somme);
            $plafond = $plancher + ($produit % $somme === 0 ? 0 : 1);

            if ($parts[$i] < $plancher || $parts[$i] > $plafond) {
                $ecarts[] = "total {$total}, part {$i} : {$parts[$i]} hors de [{$plancher}, {$plafond}]";
            }
        }
    }

    expect($ecarts)->toBe([]);
})->with([
    'répartition par défaut' => [[1000, 1500, 2000, 2500, 1800, 1200]],
    'poids égaux' => [[1, 1, 1, 1, 1, 1]],
    'poids dont la somme n\'est pas 100 %' => [[3, 3, 3]],
    'poids inégaux avec des tailles à zéro' => [[0, 7, 13, 0, 29, 1]],
    'une seule taille' => [[5]],
]);

it('donne des parts nulles pour un total nul', function () {
    expect(PlusFortReste::repartir(0, poidsParDefaut()))->toBe([0, 0, 0, 0, 0, 0]);
});

it('refuse un total négatif', function () {
    PlusFortReste::repartir(-1, poidsParDefaut());
})->throws(InvalidArgumentException::class);

it('refuse un poids négatif', function () {
    PlusFortReste::repartir(10, [1, -1, 2]);
})->throws(InvalidArgumentException::class);

it('refuse de répartir quelque chose quand tous les poids sont nuls', function () {
    PlusFortReste::repartir(10, [0, 0, 0]);
})->throws(InvalidArgumentException::class);
