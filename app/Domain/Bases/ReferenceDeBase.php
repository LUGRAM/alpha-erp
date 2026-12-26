<?php

namespace App\Domain\Bases;

use App\Models\Piece;

/**
 * Une référence qu'une base produirait : nouvelle, ou déjà là (et alors réutilisée, donc regroupée
 * avec celle des autres écoles).
 */
final class ReferenceDeBase
{
    /**
     * @param  Piece  $piece  la pièce enregistrée, ou une pièce non enregistrée si la référence est nouvelle
     * @param  list<string>  $bases  les codes des bases qui produisent déjà cette référence
     */
    public function __construct(
        public readonly Piece $piece,
        public readonly bool $existe,
        public readonly array $bases,
    ) {}
}
