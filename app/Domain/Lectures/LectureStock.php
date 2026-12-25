<?php

namespace App\Domain\Lectures;

use App\Models\Mouvement;

/**
 * Ce que montre la page Stock : le bilan par pièce, le dernier stockage, et le seuil de couverture
 * faible des paramètres (en pourcents) qui signale les pièces en retard.
 */
final readonly class LectureStock
{
    public function __construct(
        public Bilan $bilan,
        public ?Mouvement $dernierStockage,
        public int $seuilCouvertureFaible,
    ) {}

    /** Les références planifiées : les pièces dont le planifié n'est pas nul. */
    public function references(): int
    {
        return count(array_filter($this->bilan->lignes, fn (LigneBilan $ligne) => $ligne->total()->planifie > 0));
    }

    /** Les références dont tout le planifié est stocké. */
    public function referencesCompletes(): int
    {
        return count(array_filter($this->bilan->lignes, fn (LigneBilan $ligne) => $ligne->total()->estComplete()));
    }

    /** La pièce a une couverture faible : sous le seuil des paramètres. */
    public function couvertureFaible(LigneBilan $ligne): bool
    {
        return $ligne->total()->couvertureSousLe($this->seuilCouvertureFaible);
    }
}
