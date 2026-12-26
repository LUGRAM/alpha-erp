<?php

namespace App\Domain\Exceptions;

use InvalidArgumentException;

/**
 * Une opération sur une couleur refusée par CouleurService. `champ` nomme ce qui est en faute (code,
 * nom, hex, ou couleur pour une suppression), pour que l'écran place le message au bon endroit.
 */
class CouleurRefusee extends InvalidArgumentException
{
    public function __construct(
        public readonly string $champ,
        string $message,
    ) {
        parent::__construct($message);
    }
}
