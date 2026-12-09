<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametres', function (Blueprint $table) {
            // Une seule ligne, d'id 1 : fixée par la contrainte ci-dessous, pas par une séquence.
            $table->unsignedTinyInteger('id')->primary();
            $table->date('date_rentree')->nullable();
            $table->unsignedSmallInteger('pieces_par_eleve')->default(1);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE parametres ADD CONSTRAINT parametres_ligne_unique CHECK (id = 1)');
        DB::statement('ALTER TABLE parametres ADD CONSTRAINT parametres_pieces_par_eleve_positif CHECK (pieces_par_eleve >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('parametres');
    }
};
