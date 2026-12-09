<?php

namespace App\Domain\Planification;

/**
 * Une case de la grille : le besoin calculé et la somme des ajustements de la pièce et de la taille.
 * Rien n'est stocké : le planifié est toujours calculé à la lecture.
 */
final readonly class CellulePlanification
{
    public function __construct(
        public int $calcule,
        public int $ajustement,
    ) {}

    /** Planifié = calculé + somme des ajustements (domain.md section 5). */
    public function planifie(): int
    {
        return $this->calcule + $this->ajustement;
    }

    /** Vrai quand les ajustements changent réellement la case (des ajustements qui s'annulent ne la changent pas). */
    public function estAjustee(): bool
    {
        return $this->ajustement !== 0;
    }
}
