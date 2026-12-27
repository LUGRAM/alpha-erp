<?php

namespace App\Domain\Lectures;

use App\Models\Piece;

/** Une pièce de la tenue d'une école et qui la porte : les garçons, ou les filles (domain.md section 4). */
final readonly class LigneDeTenue
{
    public const GARCONS = 'garcons';

    public const FILLES = 'filles';

    /**
     * @param  string  $groupe  self::GARCONS ou self::FILLES
     * @param  bool  $commeLesGarcons  les filles portent la même pièce que les garçons (la chemise, en jupe)
     */
    public function __construct(
        public string $groupe,
        public Piece $piece,
        public bool $commeLesGarcons = false,
    ) {}
}
