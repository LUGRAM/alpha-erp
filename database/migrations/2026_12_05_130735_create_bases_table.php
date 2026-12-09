<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('couleur_chemise_id')->constrained('couleurs');
            $table->foreignId('couleur_secondaire_id')->constrained('couleurs');
            $table->string('detail_col', 3);
            $table->boolean('bandes_culotte')->default(false);
            $table->timestamps();

            $table->unique(
                ['couleur_chemise_id', 'couleur_secondaire_id', 'detail_col', 'bandes_culotte'],
                'bases_combinaison_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bases');
    }
};
