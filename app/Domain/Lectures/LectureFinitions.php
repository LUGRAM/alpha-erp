<?php

namespace App\Domain\Lectures;

/** Ce que montre la page Finitions : le bilan par pièce, les cadences et les derniers mouvements. */
final readonly class LectureFinitions
{
    /**
     * @param  list<MouvementRecent>  $derniersMouvements  du plus récent au plus ancien
     */
    public function __construct(
        public Bilan $bilan,
        public Cadences $cadences,
        public array $derniersMouvements,
    ) {}
}
