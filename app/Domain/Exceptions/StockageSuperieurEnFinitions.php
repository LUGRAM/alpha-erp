<?php

namespace App\Domain\Exceptions;

use App\Models\Piece;
use App\Models\Taille;
use RuntimeException;

/**
 * Un stockage dépasserait la quantité en finitions de sa pièce et de sa taille (domain.md section 6,
 * règle 1). Porte la quantité disponible, que l'écran ou l'API affiche (HTTP 422).
 */
class StockageSuperieurEnFinitions extends RuntimeException
{
    public const CODE = 'STOCKAGE_SUPERIEUR_EN_FINITIONS';

    public function __construct(
        public readonly Piece $piece,
        public readonly Taille $taille,
        public readonly int $demande,
        public readonly int $disponible,
    ) {
        parent::__construct(
            "Stockage de {$demande} refusé : {$disponible} seulement en finitions pour {$piece->reference} {$taille->code}."
        );
    }

    /** Le code métier de la réponse 422. */
    public function codeMetier(): string
    {
        return self::CODE;
    }
}
