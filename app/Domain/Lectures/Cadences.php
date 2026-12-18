<?php

namespace App\Domain\Lectures;

use Carbon\CarbonImmutable;

/**
 * Les deux cadences de stockage (domain.md section 5), en pièces par jour travaillé.
 *
 * `stockage` : les stockages des cinq derniers jours travaillés ÷ 5.
 * `requise` : la charge restante ÷ les jours travaillés restants jusqu'à la rentrée. Elle est nulle
 * (inconnue) sans date de rentrée, ou quand la rentrée est atteinte ou dépassée (aucun jour restant).
 */
final readonly class Cadences
{
    public function __construct(
        public float $stockage,
        public ?float $requise,
        public ?int $joursTravaillesRestants,
        public ?CarbonImmutable $dateRentree,
    ) {}
}
