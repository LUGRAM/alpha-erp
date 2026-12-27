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

    /** La tenue dans une phrase sur l'école : « Base B4, filles en jupe ». */
    public function pourLesFilles(): string
    {
        return match ($this) {
            self::Jupe => 'filles en jupe',
            self::RobeDevant => 'filles en robe, devant avec col',
            self::RobeDerriere => 'filles en robe, derrière sans col',
        };
    }
}
