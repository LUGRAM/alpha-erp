<?php

namespace App\Domain\Lectures;

use App\Models\Piece;

/** Une pièce dont la couverture (stocké ÷ planifié) est passée sous le seuil des paramètres. */
final readonly class AlerteCouverture
{
    public function __construct(
        public Piece $piece,
        public float $couverture,
    ) {}
}
