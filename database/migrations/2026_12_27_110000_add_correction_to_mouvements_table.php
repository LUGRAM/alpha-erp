<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le mouvement CORRECTION (décision du propriétaire, 27 décembre 2026) : il retire une quantité saisie par
 * erreur. `corrige` dit quel cumul il diminue (les entrées en finitions ou les stockages), `motif` pourquoi.
 * Les deux sont obligatoires pour une correction, et absents des autres mouvements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mouvements', function (Blueprint $table) {
            $table->string('corrige', 20)->nullable();
            $table->string('motif')->nullable();
        });

        DB::statement('ALTER TABLE mouvements DROP CONSTRAINT mouvements_type_connu');
        DB::statement("ALTER TABLE mouvements ADD CONSTRAINT mouvements_type_connu CHECK (type IN ('ENTREE_FINITIONS', 'STOCKAGE', 'CORRECTION'))");
        // Un CHECK dont le résultat est NULL passe : chaque branche teste donc explicitement NULL.
        DB::statement(<<<'SQL'
            ALTER TABLE mouvements ADD CONSTRAINT mouvements_correction_complete CHECK (
                CASE WHEN type = 'CORRECTION'
                    THEN corrige IS NOT NULL AND corrige IN ('ENTREE_FINITIONS', 'STOCKAGE')
                        AND motif IS NOT NULL AND btrim(motif) <> ''
                    ELSE corrige IS NULL AND motif IS NULL
                END
            )
            SQL);
    }

    /** Impossible s'il existe une correction : le journal est en ajout seul, rien ne se supprime. */
    public function down(): void
    {
        DB::statement('ALTER TABLE mouvements DROP CONSTRAINT mouvements_type_connu');
        DB::statement("ALTER TABLE mouvements ADD CONSTRAINT mouvements_type_connu CHECK (type IN ('ENTREE_FINITIONS', 'STOCKAGE'))");
        DB::statement('ALTER TABLE mouvements DROP CONSTRAINT mouvements_correction_complete');

        Schema::table('mouvements', fn (Blueprint $table) => $table->dropColumn(['corrige', 'motif']));
    }
};
