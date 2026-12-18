<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            // Premier jour de production suivi dans le logiciel (décision du propriétaire, 18 décembre 2026) :
            // les mouvements saisis avant, c'est-à-dire l'inventaire de départ, comptent dans le stock mais pas
            // dans la cadence de stockage.
            $table->date('date_demarrage')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn('date_demarrage');
        });
    }
};
