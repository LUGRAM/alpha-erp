<?php

namespace App\Enums;

enum DetailCol: string
{
    case Col = 'COL';
    case Cravate = 'CRA';

    /** Le détail tel qu'il se choisit sur l'écran Combinaisons. */
    public function libelle(): string
    {
        return match ($this) {
            self::Col => 'Col',
            self::Cravate => 'Cravate collée',
        };
    }
}
