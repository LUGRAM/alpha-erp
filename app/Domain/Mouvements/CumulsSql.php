<?php

namespace App\Domain\Mouvements;

/**
 * Le reçu et le stocké en SQL, corrections déduites (domain.md section 5). Seule écriture de cette règle :
 * toute requête agrégée sur le journal des mouvements s'en sert.
 */
final class CumulsSql
{
    /** Reçu en finitions = entrées − corrections d'entrées. */
    public const RECU = "SUM(CASE WHEN type = 'ENTREE_FINITIONS' THEN quantite WHEN type = 'CORRECTION' AND corrige = 'ENTREE_FINITIONS' THEN -quantite ELSE 0 END)";

    /** Stocké = stockages − corrections de stockages. */
    public const STOCKE = "SUM(CASE WHEN type = 'STOCKAGE' THEN quantite WHEN type = 'CORRECTION' AND corrige = 'STOCKAGE' THEN -quantite ELSE 0 END)";
}
