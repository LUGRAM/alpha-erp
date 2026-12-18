<?php

namespace App\Domain\Mouvements;

/**
 * Les cumuls d'une pièce et d'une taille, calculés depuis le journal (domain.md section 5) :
 * rien n'est stocké. En finitions = reçu − stocké.
 */
final readonly class CumulsDeLaCase
{
    public function __construct(
        public int $recu,
        public int $stocke,
    ) {}

    public function enFinitions(): int
    {
        return $this->recu - $this->stocke;
    }
}
