<?php

namespace App\Domain\Lectures;

/** Ce que changeraient, pour une école, d'autres effectifs, une autre base ou une autre tenue des filles (fiche école). */
final readonly class ApercuModificationEcole
{
    /**
     * @param  list<PieceModifiee>  $pieces  les pièces dont la quantité change pour l'école, par référence
     */
    public function __construct(
        public int $piecesAvant,
        public int $piecesApres,
        public array $pieces,
    ) {}

    /** @return list<PieceModifiee> les pièces déjà reçues au-delà de leur nouveau planifié */
    public function depassements(): array
    {
        return array_values(array_filter($this->pieces, fn (PieceModifiee $piece) => $piece->depassement() > 0));
    }
}
