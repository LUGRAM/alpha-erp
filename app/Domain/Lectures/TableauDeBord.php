<?php

namespace App\Domain\Lectures;

use Carbon\CarbonImmutable;

/** Ce que montre le tableau de bord : les cartes, l'avancement par type de pièce et les alertes. */
final readonly class TableauDeBord
{
    /**
     * @param  array<string, BilanDeCase>  $parType  le bilan de chaque type de pièce (CHE, CUL, JUP, ROB)
     * @param  list<AlerteCouverture>  $alertesCouverture  de la couverture la plus faible à la moins faible
     * @param  list<DepassementDePlanifie>  $depassements  du plus gros excédent au plus petit
     * @param  int  $seuilCouvertureFaible  en pourcents, le seuil des paramètres sous lequel une pièce est en alerte
     * @param  CarbonImmutable|null  $rentreeDesClasses  affichée seulement : aucun calcul n'en dépend
     */
    public function __construct(
        public BilanDeCase $total,
        public array $parType,
        public Cadences $cadences,
        public int $effectifTotal,
        public int $nombreEcoles,
        public array $alertesCouverture,
        public array $depassements,
        public int $seuilCouvertureFaible,
        public ?CarbonImmutable $rentreeDesClasses = null,
    ) {}
}
