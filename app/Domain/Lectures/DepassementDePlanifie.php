<?php

namespace App\Domain\Lectures;

use App\Models\Piece;
use App\Models\Taille;

/** Une case dont le reçu dépasse le planifié, ajustements compris (domain.md section 6, règle 2). */
final readonly class DepassementDePlanifie
{
    public function __construct(
        public Piece $piece,
        public Taille $taille,
        public int $planifie,
        public int $recu,
        public int $excedent,
    ) {}
}
