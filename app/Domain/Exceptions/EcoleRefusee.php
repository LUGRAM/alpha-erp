<?php

namespace App\Domain\Exceptions;

use InvalidArgumentException;

/**
 * Un ajout d'école refusé par EcoleService. `champ` nomme ce qui est en faute (nom, garcons, filles, ou
 * effectifs pour les deux ensemble), pour que l'écran place le message au bon endroit.
 */
class EcoleRefusee extends InvalidArgumentException
{
    public function __construct(
        public readonly string $champ,
        string $message,
    ) {
        parent::__construct($message);
    }
}
