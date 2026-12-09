<?php

namespace App\Domain\Planification;

use InvalidArgumentException;

/**
 * Répartit un total entier entre des parts proportionnelles à des poids, par la méthode du plus fort
 * reste : chaque part reçoit d'abord la partie entière de son quota, puis les unités qui restent vont
 * aux parts dont le reste est le plus fort. La somme des parts égale exactement le total.
 *
 * Service pur, sans accès base de données. Le calcul se fait en entiers : pas d'erreur d'arrondi
 * flottant, deux restes égaux sont réellement égaux, et le départage est donc déterministe.
 */
final class PlusFortReste
{
    /**
     * @param  array<int|string, int>  $poids  poids entiers ≥ 0, dans l'ordre de service : à reste égal,
     *                                         le premier de la liste est servi d'abord (les tailles se
     *                                         passent de N0 à N5 : la plus petite taille d'abord)
     * @return array<int|string, int> les parts, avec les clés de $poids
     *
     * @throws InvalidArgumentException total ou poids négatif ; somme des poids nulle pour un total non nul
     */
    public static function repartir(int $total, array $poids): array
    {
        if ($total < 0) {
            throw new InvalidArgumentException("Le total à répartir ne peut pas être négatif ({$total}).");
        }
        foreach ($poids as $cle => $poidsDeLaPart) {
            if ($poidsDeLaPart < 0) {
                throw new InvalidArgumentException("Le poids de la part « {$cle} » ne peut pas être négatif ({$poidsDeLaPart}).");
            }
        }

        if ($total === 0) {
            return array_map(fn () => 0, $poids);
        }

        $somme = array_sum($poids);
        if ($somme <= 0) {
            throw new InvalidArgumentException('La somme des poids doit être positive pour répartir un total non nul.');
        }

        $parts = [];
        $restes = [];
        $distribue = 0;

        foreach ($poids as $cle => $poidsDeLaPart) {
            $produit = $total * $poidsDeLaPart;   // quota exact = $produit / $somme
            $parts[$cle] = intdiv($produit, $somme);
            $restes[$cle] = $produit % $somme;
            $distribue += $parts[$cle];
        }

        // Ordre de service : restes décroissants, puis ordre d'origine à reste égal.
        $ordreDeService = array_keys($poids);
        $rang = array_flip($ordreDeService);
        usort($ordreDeService, fn ($a, $b) => [$restes[$b], $rang[$a]] <=> [$restes[$a], $rang[$b]]);

        foreach (array_slice($ordreDeService, 0, $total - $distribue) as $cle) {
            $parts[$cle]++;
        }

        return $parts;
    }
}
