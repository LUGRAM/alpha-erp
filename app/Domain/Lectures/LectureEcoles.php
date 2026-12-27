<?php

namespace App\Domain\Lectures;

use App\Models\Ecole;

/** Ce que montre l'écran Écoles et effectifs : les écoles et leurs totaux, les bases, les pièces partagées. */
final readonly class LectureEcoles
{
    /**
     * @param  list<Ecole>  $ecoles  par nom, avec leur base et ses couleurs
     * @param  list<BaseEtSesEcoles>  $bases  toutes les bases, par code, même sans école
     * @param  list<PiecePartagee>  $piecesPartagees  les pièces portées par au moins deux écoles, par référence
     */
    public function __construct(
        public array $ecoles,
        public int $garcons,
        public int $filles,
        public array $bases,
        public array $piecesPartagees,
    ) {}

    public function effectif(): int
    {
        return $this->garcons + $this->filles;
    }
}
