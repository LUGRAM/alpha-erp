<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ajustements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('piece_id')->constrained('pieces');
            $table->foreignId('taille_id')->constrained('tailles');
            $table->integer('delta');
            $table->string('motif', 20);
            $table->text('commentaire')->nullable();
            $table->foreignId('auteur_id')->constrained('users');
            // Journal en ajout seul : une date de création, jamais de date de modification.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['piece_id', 'taille_id']);
        });

        DB::statement('ALTER TABLE ajustements ADD CONSTRAINT ajustements_delta_non_nul CHECK (delta <> 0)');

        // Journal en ajout seul : ni UPDATE ni DELETE, même par une requête directe. La fonction est
        // générique : la table des mouvements (phase 3) y branchera son propre déclencheur. Elle est
        // supprimée ici, par la migration qui la crée, donc après les tables qui l'utilisent au retour arrière.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION interdire_modification_journal() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Le journal % est en ajout seul : % interdit.', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = 'restrict_violation';
            END;
            $$ LANGUAGE plpgsql
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER ajustements_ajout_seul
                BEFORE UPDATE OR DELETE ON ajustements
                FOR EACH ROW EXECUTE FUNCTION interdire_modification_journal()
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustements');

        DB::unprepared('DROP FUNCTION IF EXISTS interdire_modification_journal()');
    }
};
