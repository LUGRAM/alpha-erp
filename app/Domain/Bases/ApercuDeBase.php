<?php

namespace App\Domain\Bases;

use App\Models\Base;

/**
 * Ce que produirait une combinaison de couleurs (écran Combinaisons), sans rien écrire.
 */
final class ApercuDeBase
{
    /**
     * @param  string  $code  le code qui sera attribué, ou celui de la base qui a déjà cette combinaison
     * @param  Base|null  $existante  la base qui a déjà exactement cette combinaison
     * @param  list<ReferenceDeBase>  $references  les cinq références, dans l'ordre chemise, culotte, jupe, robes
     */
    public function __construct(
        public readonly string $code,
        public readonly ?Base $existante,
        public readonly array $references,
    ) {}

    /** La référence de la chemise, pour l'exemple de référence avec taille. */
    public function referenceChemise(): string
    {
        return $this->references[0]->piece->reference;
    }
}
