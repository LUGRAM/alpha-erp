<?php

namespace App\Domain\Mouvements;

/**
 * Le reçu en finitions dépasse le planifié (domain.md section 6, règle 2). Une alerte, jamais un
 * refus : une erreur de planification ne doit pas arrêter l'atelier.
 */
final readonly class AlerteDepassementPlanifie
{
    public const CODE = 'DEPASSEMENT_PLANIFIE';

    public function __construct(
        public int $excedent,
        public int $planifie,
        public int $recu,
    ) {}

    public function codeMetier(): string
    {
        return self::CODE;
    }
}
