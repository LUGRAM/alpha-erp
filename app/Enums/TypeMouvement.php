<?php

namespace App\Enums;

/**
 * Les deux mouvements seulement (domain.md section 8). Pas de type « correction » : la correction
 * d'un mouvement erroné est le point ouvert 4, à trancher par le propriétaire.
 */
enum TypeMouvement: string
{
    case EntreeFinitions = 'ENTREE_FINITIONS';
    case Stockage = 'STOCKAGE';

    public function libelle(): string
    {
        return match ($this) {
            self::EntreeFinitions => 'Entrée en finitions',
            self::Stockage => 'Finitions → Stock',
        };
    }
}
