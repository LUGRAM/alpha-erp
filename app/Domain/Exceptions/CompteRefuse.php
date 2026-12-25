<?php

namespace App\Domain\Exceptions;

use InvalidArgumentException;

/**
 * Une opération sur un compte refusée par CompteService. `champ` nomme ce qui est en faute
 * (email, motDePasse, role, actif), pour que l'écran place le message au bon endroit.
 */
class CompteRefuse extends InvalidArgumentException
{
    public function __construct(
        public readonly string $champ,
        string $message,
    ) {
        parent::__construct($message);
    }
}
