<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pieces', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('type', 3);
            $table->foreignId('couleur_chemise_id')->nullable()->constrained('couleurs');
            $table->foreignId('couleur_secondaire_id')->nullable()->constrained('couleurs');
            $table->string('detail', 3)->nullable();
            $table->boolean('avec_bandes')->default(false);
            $table->timestamps();

            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pieces');
    }
};
