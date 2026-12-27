<?php

namespace App\Enums;

enum TypePiece: string
{
    case Chemise = 'CHE';
    case Culotte = 'CUL';
    case Jupe = 'JUP';
    case Robe = 'ROB';

    /** Le type d'une pièce d'après sa référence, qui commence toujours par lui (domain.md section 3). */
    public static function deLaReference(string $reference): self
    {
        return self::from(strstr($reference, '-', true) ?: $reference);
    }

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
