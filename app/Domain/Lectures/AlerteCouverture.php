<?php

namespace App\Domain\Lectures;

use App\Models\Piece;

/**
 * Une pièce dont la couverture (stocké ÷ planifié) est passée sous le seuil des paramètres. `pourcent` :
 * la même couverture en pourcents entiers arrondis vers le bas, celle qu'affichent les écrans.
 */
final readonly class AlerteCouverture
{
    public function __construct(
        public Piece $piece,
        public float $couverture,
        public int $pourcent,
    ) {}
}
