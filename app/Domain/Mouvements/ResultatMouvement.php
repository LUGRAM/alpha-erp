<?php

namespace App\Domain\Mouvements;

use App\Models\Mouvement;

/**
 * Ce que renvoie MouvementService::enregistrer(). `cree` vaut faux pour un rejeu (client_uuid déjà
 * enregistré) : l'API répond alors 200 au lieu de 201. Un rejeu ne recalcule pas l'alerte.
 */
final readonly class ResultatMouvement
{
    private function __construct(
        public Mouvement $mouvement,
        public bool $cree,
        public ?AlerteDepassementPlanifie $alerte,
    ) {}

    public static function nouveau(Mouvement $mouvement, ?AlerteDepassementPlanifie $alerte = null): self
    {
        return new self($mouvement, true, $alerte);
    }

    public static function rejoue(Mouvement $mouvement): self
    {
        return new self($mouvement, false, null);
    }
}
