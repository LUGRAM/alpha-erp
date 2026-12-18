<?php

namespace App\Domain\Lectures;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Le calendrier de l'atelier (domain.md section 1) : on travaille du lundi au jeudi et le samedi. Le
 * vendredi le marché est fermé ; le dimanche est exceptionnel et n'est pas compté. Aucun jour férié
 * n'est géré. Service pur, sans accès base de données.
 */
final class JoursTravailles
{
    /** Numéros ISO : 1 lundi, 2 mardi, 3 mercredi, 4 jeudi, 6 samedi. */
    public const JOURS = [1, 2, 3, 4, 6];

    public static function estTravaille(CarbonInterface $jour): bool
    {
        return in_array($jour->dayOfWeekIso, self::JOURS, true);
    }

    /**
     * Les $nombre derniers jours travaillés, en comptant $jusquAu s'il l'est, en ordre chronologique.
     *
     * @return list<CarbonImmutable>
     */
    public static function derniers(int $nombre, CarbonInterface $jusquAu): array
    {
        $jours = [];

        for ($jour = CarbonImmutable::instance($jusquAu)->startOfDay(); count($jours) < $nombre; $jour = $jour->subDay()) {
            if (self::estTravaille($jour)) {
                array_unshift($jours, $jour);
            }
        }

        return $jours;
    }

    /**
     * Les jours travaillés restants de $depuis (compté s'il est travaillé) jusqu'à la rentrée, qui n'est
     * pas comptée : la rentrée n'est plus un jour de production.
     */
    public static function restants(CarbonInterface $depuis, CarbonInterface $rentree): int
    {
        $fin = CarbonImmutable::instance($rentree)->startOfDay();
        $restants = 0;

        for ($jour = CarbonImmutable::instance($depuis)->startOfDay(); $jour < $fin; $jour = $jour->addDay()) {
            if (self::estTravaille($jour)) {
                $restants++;
            }
        }

        return $restants;
    }
}
