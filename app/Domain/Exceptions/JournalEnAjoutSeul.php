<?php

namespace App\Domain\Exceptions;

use LogicException;

/**
 * Levée quand le code tente de modifier ou de supprimer une écriture d'un journal en ajout seul
 * (ajustements, et plus tard mouvements). Une correction est une écriture inverse.
 */
class JournalEnAjoutSeul extends LogicException
{
    public static function modification(string $journal): self
    {
        return new self("Le journal « {$journal} » est en ajout seul : une écriture ne se modifie pas. Corrigez par une écriture inverse.");
    }

    public static function suppression(string $journal): self
    {
        return new self("Le journal « {$journal} » est en ajout seul : une écriture ne se supprime pas. Corrigez par une écriture inverse.");
    }
}
