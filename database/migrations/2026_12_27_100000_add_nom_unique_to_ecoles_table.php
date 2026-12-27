<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deux écoles ne portent pas le même nom, à la casse près : les listes et les pièces partagées les
 * désignent par leur nom. EcoleService le vérifie et donne le message ; l'index tranche deux ajouts
 * simultanés.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX ecoles_nom_unique ON ecoles (lower(nom))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ecoles_nom_unique');
    }
};
