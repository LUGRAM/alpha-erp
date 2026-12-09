<?php

namespace App\Domain\Planification;

use App\Models\Piece;

/** Une ligne de la grille : une pièce et ses cases, de N0 à N5. */
final readonly class LignePlanification
{
    /**
     * @param  array<string, CellulePlanification>  $cellules  indexées par code de taille (N0 à N5), dans l'ordre des tailles
     */
    public function __construct(
        public Piece $piece,
        public array $cellules,
    ) {}

    /** Total de la pièce : somme des planifiés de toutes les tailles. */
    public function total(): int
    {
        return array_sum(array_map(fn (CellulePlanification $cellule) => $cellule->planifie(), $this->cellules));
    }

    /** Besoin calculé de la pièce, avant ajustements. */
    public function totalCalcule(): int
    {
        return array_sum(array_map(fn (CellulePlanification $cellule) => $cellule->calcule, $this->cellules));
    }
}
