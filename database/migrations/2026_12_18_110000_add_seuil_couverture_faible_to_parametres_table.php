<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            // En pourcents : une pièce dont la couverture (stocké ÷ planifié) passe sous ce seuil déclenche
            // une alerte au tableau de bord. Valeur de départ à confirmer avec le propriétaire.
            $table->unsignedSmallInteger('seuil_couverture_faible')->default(25);
        });

        DB::statement('ALTER TABLE parametres ADD CONSTRAINT parametres_seuil_couverture_borne CHECK (seuil_couverture_faible BETWEEN 0 AND 100)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE parametres DROP CONSTRAINT IF EXISTS parametres_seuil_couverture_borne');

        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn('seuil_couverture_faible');
        });
    }
};
