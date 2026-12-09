<?php

namespace App\Enums;

enum MotifAjustement: string
{
    case MesuresReelles = 'MESURES_REELLES';
    case EffectifModifie = 'EFFECTIF_MODIFIE';
    case MargeSecurite = 'MARGE_SECURITE';
    case Autre = 'AUTRE';
}
