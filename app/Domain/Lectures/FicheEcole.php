<?php

namespace App\Domain\Lectures;

use App\Models\Ecole;
use App\Models\Taille;

/** Ce que montre la fiche d'une école : ses effectifs, sa tenue, ses pièces par taille et ses pièces partagées. */
final readonly class FicheEcole
{
    /**
     * @param  list<Taille>  $tailles  dans l'ordre des tailles (N0 à N5)
     * @param  list<PieceDeLEcole>  $pieces  par référence ; seules les pièces à quantité non nulle
     * @param  list<LigneDeTenue>  $tenue  ce que portent les garçons, puis les filles, que l'école en compte ou non
     */
    public function __construct(
        public Ecole $ecole,
        public array $tailles,
        public int $effectif,
        public int $garcons,
        public int $filles,
        public int $piecesAProduire,
        public array $pieces,
        public array $tenue = [],
    ) {}

    /** @return list<PieceDeLEcole> les pièces partagées avec d'autres écoles d'abord, puis les autres, chacune par référence */
    public function piecesPartageesDabord(): array
    {
        return [
            ...array_filter($this->pieces, fn (PieceDeLEcole $piece) => $piece->autresEcoles !== []),
            ...array_filter($this->pieces, fn (PieceDeLEcole $piece) => $piece->autresEcoles === []),
        ];
    }

    /** @return array<string, int> ce qu'il faut produire pour l'école dans chaque taille, toutes pièces confondues */
    public function totalParTaille(): array
    {
        $totaux = [];

        foreach ($this->tailles as $taille) {
            $totaux[$taille->code] = 0;

            foreach ($this->pieces as $piece) {
                $totaux[$taille->code] += $piece->parTaille[$taille->code];
            }
        }

        return $totaux;
    }
}
