<?php

namespace App\Domain\Planification;

use App\Enums\TypePiece;

/**
 * Les coefficients de production, un par type de pièce (domain.md section 5) : la quantité à produire est
 * l'effectif concerné × le coefficient du type, arrondie à l'entier supérieur. C'est la seule place de cette
 * règle.
 *
 * Service pur, sans accès base de données. Le calcul se fait en centièmes entiers : avec des flottants,
 * 100 × 1,1 donnerait 111 une fois arrondi au-dessus.
 */
final readonly class Coefficients
{
    /** @param  array<string, int>  $centiemes  type de pièce (CHE, CUL, JUP, ROB) => coefficient en centièmes */
    public function __construct(private array $centiemes) {}

    public function quantite(int $effectif, TypePiece $type): int
    {
        return intdiv($effectif * $this->centiemes[$type->value] + 99, 100);
    }
}
