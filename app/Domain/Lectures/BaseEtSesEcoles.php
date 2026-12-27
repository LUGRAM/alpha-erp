<?php

namespace App\Domain\Lectures;

use App\Models\Base;
use App\Models\Ecole;

/** Une base de couleurs et les écoles qui l'ont reçue. */
final readonly class BaseEtSesEcoles
{
    /**
     * @param  list<Ecole>  $ecoles  par nom
     */
    public function __construct(
        public Base $base,
        public array $ecoles,
    ) {}
}
