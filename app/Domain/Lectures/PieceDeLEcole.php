<?php

namespace App\Domain\Lectures;

use App\Models\Ecole;
use App\Models\Piece;

/** Une pièce que consomme une école : combien, par taille, qui la porte et avec quelles autres écoles elle est partagée. */
final readonly class PieceDeLEcole
{
    /**
     * @param  list<string>  $portePar  'garcons' et/ou 'filles'
     * @param  array<string, int>  $parTaille  indexé par code de taille, dans l'ordre des tailles
     * @param  list<Ecole>  $autresEcoles  les autres écoles qui consomment la même pièce
     */
    public function __construct(
        public Piece $piece,
        public array $portePar,
        public int $total,
        public array $parTaille,
        public array $autresEcoles,
    ) {}
}
