<?php

namespace App\Domain\Planification;

use App\Enums\TypePiece;
use App\Models\Taille;

/**
 * La grille pièce × taille de la planification, avec ses totaux. Tous les totaux se calculent à
 * partir des cases : aucun n'est stocké.
 */
final readonly class GrillePlanification
{
    /**
     * @param  list<Taille>  $tailles  dans l'ordre des tailles (N0 à N5)
     * @param  list<LignePlanification>  $lignes  par type de pièce (chemises, culottes, jupes, robes), puis par référence
     */
    public function __construct(
        public array $tailles,
        public array $lignes,
    ) {}

    public function ligne(string $reference): ?LignePlanification
    {
        foreach ($this->lignes as $ligne) {
            if ($ligne->piece->reference === $reference) {
                return $ligne;
            }
        }

        return null;
    }

    /** @return array<string, int> total de chaque taille, indexé par code de taille */
    public function totalParTaille(): array
    {
        $totaux = [];

        foreach ($this->tailles as $taille) {
            $totaux[$taille->code] = 0;

            foreach ($this->lignes as $ligne) {
                $totaux[$taille->code] += $ligne->cellules[$taille->code]->planifie();
            }
        }

        return $totaux;
    }

    /** @return array<string, int> total de chaque type de pièce (CHE, CUL, JUP, ROB), même à zéro */
    public function totalParType(): array
    {
        $totaux = [];

        foreach (TypePiece::cases() as $type) {
            $totaux[$type->value] = 0;
        }
        foreach ($this->lignes as $ligne) {
            $totaux[$ligne->piece->type->value] += $ligne->total();
        }

        return $totaux;
    }

    public function totalGeneral(): int
    {
        return array_sum(array_map(fn (LignePlanification $ligne) => $ligne->total(), $this->lignes));
    }
}
