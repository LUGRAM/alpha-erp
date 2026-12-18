<?php

namespace App\Domain\Lectures;

use App\Models\Mouvement;

/**
 * Un mouvement de la liste « Derniers mouvements ». `depassement` : c'est une entrée en finitions après
 * laquelle sa case se trouve au-dessus du planifié (ajustements compris).
 */
final readonly class MouvementRecent
{
    public function __construct(
        public Mouvement $mouvement,
        public bool $depassement,
    ) {}
}
