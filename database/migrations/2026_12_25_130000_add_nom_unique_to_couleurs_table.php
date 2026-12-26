<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deux couleurs ne portent pas le même nom, à la casse près (« Gris » et « gris ») : les libellés des
 * pièces se construisent avec ce nom. CouleurService le vérifie et donne le message ; l'index tranche
 * deux ajouts simultanés.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX couleurs_nom_unique ON couleurs (lower(nom))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS couleurs_nom_unique');
    }
};
