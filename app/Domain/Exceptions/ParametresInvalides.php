<?php

namespace App\Domain\Exceptions;

use InvalidArgumentException;

/**
 * Des paramètres refusés par ParametreService. `champ` nomme ce qui est en faute (dateDemarrage,
 * coefficients.CHE, seuilCouvertureFaible, repartition…), pour que l'écran place le message au bon endroit.
 */
class ParametresInvalides extends InvalidArgumentException
{
    public function __construct(
        public readonly string $champ,
        string $message,
    ) {
        parent::__construct($message);
    }
}
