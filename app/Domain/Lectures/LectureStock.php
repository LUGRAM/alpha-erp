<?php

namespace App\Domain\Lectures;

use App\Models\Mouvement;

/** Ce que montre la page Stock : le bilan par pièce, et le dernier stockage. */
final readonly class LectureStock
{
    public function __construct(
        public Bilan $bilan,
        public ?Mouvement $dernierStockage,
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
}
