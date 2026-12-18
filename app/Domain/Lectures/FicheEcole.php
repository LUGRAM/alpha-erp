<?php

namespace App\Domain\Lectures;

use App\Models\Ecole;
use App\Models\Taille;

/** Ce que montre la fiche d'une école : ses effectifs, ses pièces par taille et ses pièces partagées. */
final readonly class FicheEcole
{
    /**
     * @param  list<Taille>  $tailles  dans l'ordre des tailles (N0 à N5)
     * @param  list<PieceDeLEcole>  $pieces  par référence ; seules les pièces à quantité non nulle
     */
    public function __construct(
        public Ecole $ecole,
        public array $tailles,
        public int $effectif,
        public int $garcons,
        public int $filles,
        public int $piecesAProduire,
        public array $pieces,
    ) {}

    /** @return array<string, int> la consommation de l'école pour chaque taille, toutes pièces confondues */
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
