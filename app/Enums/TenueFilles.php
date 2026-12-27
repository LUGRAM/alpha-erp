<?php

namespace App\Enums;

enum TenueFilles: string
{
    case Jupe = 'JUPE';
    case RobeDevant = 'ROBE_DEV';
    case RobeDerriere = 'ROBE_DER';

    /** La tenue telle qu'elle se dit à l'atelier : « Jupe », « Robe, devant avec col »… */
    public function libelle(): string
    {
        return match ($this) {
            self::Jupe => 'Jupe',
            self::RobeDevant => 'Robe, devant avec col',
            self::RobeDerriere => 'Robe, derrière sans col',
        };
    }
}
