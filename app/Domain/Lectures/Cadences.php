<?php

namespace App\Domain\Lectures;

use Carbon\CarbonImmutable;

/**
 * Les deux cadences de stockage (domain.md section 5), en pièces par jour travaillé.
 *
 * `stockage` : les stockages des cinq derniers jours travaillés, divisés par leur nombre. Les jours
 * d'avant la date de démarrage ne comptent pas (l'inventaire de départ n'est pas une cadence) : les
 * premiers jours, la moyenne porte donc sur moins de cinq jours (`joursDeCadence`), et vaut 0 tant que
 * le démarrage n'est pas arrivé.
 * `requise` : la charge restante ÷ les jours travaillés restants avant la date limite de stock. Elle
 * est nulle (inconnue) sans cette date, ou quand elle est atteinte ou dépassée (aucun jour restant).
 */
final readonly class Cadences
{
    public function __construct(
        public float $stockage,
        public int $joursDeCadence,
        public ?float $requise,
        public ?int $joursTravaillesRestants,
        public ?CarbonImmutable $dateLimiteStock,
        public ?CarbonImmutable $dateDemarrage,
    ) {}
}
