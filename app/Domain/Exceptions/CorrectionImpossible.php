<?php

namespace App\Domain\Exceptions;

use App\Enums\TypeMouvement;
use App\Models\Piece;
use App\Models\Taille;
use RuntimeException;

/**
 * Une correction rendrait l'en-finitions ou le stock négatif (domain.md section 6, règle 7). Porte la
 * quantité qui peut encore être retirée, que l'écran ou l'API affiche (HTTP 422).
 */
class CorrectionImpossible extends RuntimeException
{
    public const CODE = 'CORRECTION_IMPOSSIBLE';

    public function __construct(
        public readonly Piece $piece,
        public readonly Taille $taille,
        public readonly TypeMouvement $corrige,
        public readonly int $demande,
        public readonly int $disponible,
    ) {
        parent::__construct(
            "Correction de {$demande} refusée : {$disponible} seulement ".
            ($corrige === TypeMouvement::Stockage ? 'en stock' : 'en finitions').
            " pour {$piece->reference} {$taille->code}."
        );
    }

    /** Le code métier de la réponse 422. */
    public function codeMetier(): string
    {
        return self::CODE;
    }
}
