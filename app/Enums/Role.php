<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Atelier = 'atelier';

    /** Le nom affiché sous l'utilisateur connecté, dans le menu. */
    public function libelle(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Atelier => 'Atelier',
        };
    }
}
