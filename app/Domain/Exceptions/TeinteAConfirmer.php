<?php

namespace App\Domain\Exceptions;

use RuntimeException;

/**
 * La teinte d'une couleur déjà portée par des pièces ne change qu'après confirmation (décision du
 * propriétaire du 26 décembre 2026). CouleurService n'a rien écrit ; le message dit combien de pièces
 * et d'écoles la portent, et l'écran le montre avant de renvoyer la modification confirmée.
 */
class TeinteAConfirmer extends RuntimeException
{
    public function __construct(
        public readonly int $pieces,
        public readonly int $ecoles,
        string $message,
    ) {
        parent::__construct($message);
    }
}
