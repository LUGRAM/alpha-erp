<?php

namespace App\Domain\Lectures;

use App\Models\Piece;

/** Le bilan d'une pièce, case par case, de N0 à N5. */
final readonly class LigneBilan
{
    /**
     * @param  array<string, BilanDeCase>  $cases  indexées par code de taille, dans l'ordre des tailles
     */
    public function __construct(
        public Piece $piece,
        public array $cases,
    ) {}

    /** Le bilan de la pièce : somme de ses cases. */
    public function total(): BilanDeCase
    {
        return array_reduce(
            $this->cases,
            fn (BilanDeCase $somme, BilanDeCase $case) => $somme->plus($case),
            BilanDeCase::vide(),
        );
    }
}
