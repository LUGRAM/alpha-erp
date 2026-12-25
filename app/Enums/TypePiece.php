<?php

namespace App\Enums;

enum TypePiece: string
{
    case Chemise = 'CHE';
    case Culotte = 'CUL';
    case Jupe = 'JUP';
    case Robe = 'ROB';

    /** Le nom du type au pluriel, pour l'avancement par type du tableau de bord. */
    public function libellePluriel(): string
    {
        return match ($this) {
            self::Chemise => 'Chemises',
            self::Culotte => 'Culottes',
            self::Jupe => 'Jupes',
            self::Robe => 'Robes',
        };
    }
}
