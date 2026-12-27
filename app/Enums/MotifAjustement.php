<?php

namespace App\Enums;

/**
 * Pourquoi un planifié est ajusté. Un changement d'effectif n'est pas un motif : il se corrige sur la fiche
 * de l'école, et le planifié se recalcule. Un ajustement en plus le compterait deux fois.
 */
enum MotifAjustement: string
{
    case MesuresReelles = 'MESURES_REELLES';
    case MargeSecurite = 'MARGE_SECURITE';
    case Autre = 'AUTRE';

    public function libelle(): string
    {
        return match ($this) {
            self::MesuresReelles => 'Mesures réelles',
            self::MargeSecurite => 'Marge de sécurité',
            self::Autre => 'Autre',
        };
    }
}
