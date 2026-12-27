<?php

namespace App\Domain\Lectures;

use App\Models\Ecole;
use App\Models\Piece;

/** Une pièce que portent au moins deux écoles : sa production est regroupée. */
final readonly class PiecePartagee
{
    /**
     * @param  list<Ecole>  $ecoles  par nom
     */
    public function __construct(
        public Piece $piece,
        public array $ecoles,
    ) {}
}
