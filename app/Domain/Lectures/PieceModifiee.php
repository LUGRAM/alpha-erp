<?php

namespace App\Domain\Lectures;

use App\Models\Piece;

/**
 * Une pièce dont la quantité change pour une école si sa base ou la tenue des filles change, avec ce que
 * l'atelier en a déjà reçu en finitions et le planifié de la pièce, toutes écoles confondues, après le
 * changement.
 */
final readonly class PieceModifiee
{
    public function __construct(
        public Piece $piece,
        public int $avant,
        public int $apres,
        public int $recu,
        public int $planifieApres,
    ) {}

    /** Ce qui serait reçu au-delà du nouveau planifié : un dépassement, signalé sans bloquer (domain.md section 6). */
    public function depassement(): int
    {
        return max(0, $this->recu - $this->planifieApres);
    }
}
