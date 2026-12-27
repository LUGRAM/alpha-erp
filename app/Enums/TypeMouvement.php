<?php

namespace App\Enums;

/**
 * Les mouvements de l'atelier (entrée en finitions, stockage) et la correction, réservée à
 * l'administrateur, qui retire une quantité saisie par erreur (domain.md section 6, règle 7).
 */
enum TypeMouvement: string
{
    case EntreeFinitions = 'ENTREE_FINITIONS';
    case Stockage = 'STOCKAGE';
    case Correction = 'CORRECTION';

    /** @return list<self> les mouvements de l'atelier, qui sont aussi ceux qu'une correction peut corriger */
    public static function deLAtelier(): array
    {
        return [self::EntreeFinitions, self::Stockage];
    }

    public function libelle(): string
    {
        return match ($this) {
            self::EntreeFinitions => 'Entrée en finitions',
            self::Stockage => 'Finitions → Stock',
            self::Correction => 'Correction',
        };
    }
}
