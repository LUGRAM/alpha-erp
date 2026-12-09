<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecoles', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->unsignedInteger('effectif_garcons')->default(0);
            $table->unsignedInteger('effectif_filles')->default(0);
            $table->foreignId('base_id')->constrained('bases');
            $table->string('tenue_filles', 10);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecoles');
    }
};
