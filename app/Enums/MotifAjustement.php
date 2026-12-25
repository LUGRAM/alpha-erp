<?php

namespace App\Enums;

enum MotifAjustement: string
{
    case MesuresReelles = 'MESURES_REELLES';
    case EffectifModifie = 'EFFECTIF_MODIFIE';
    case MargeSecurite = 'MARGE_SECURITE';
    case Autre = 'AUTRE';

    public function libelle(): string
    {
        return match ($this) {
            self::MesuresReelles => 'Mesures réelles',
            self::EffectifModifie => 'Effectif modifié',
            self::MargeSecurite => 'Marge de sécurité',
            self::Autre => 'Autre',
        };
    }
}
