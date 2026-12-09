<?php

namespace App\Models\Concerns;

use App\Domain\Exceptions\JournalEnAjoutSeul;

/**
 * Marque un modèle comme écriture d'un journal en ajout seul : ni modification ni suppression
 * par Eloquent. Les requêtes directes sont arrêtées par le déclencheur PostgreSQL de la table
 * (voir la migration des ajustements) : ce trait donne l'erreur claire, le déclencheur la garantie.
 */
trait AjoutSeul
{
    public static function bootAjoutSeul(): void
    {
        static::updating(function ($ecriture): never {
            throw JournalEnAjoutSeul::modification($ecriture->getTable());
        });

        static::deleting(function ($ecriture): never {
            throw JournalEnAjoutSeul::suppression($ecriture->getTable());
        });
    }
}
