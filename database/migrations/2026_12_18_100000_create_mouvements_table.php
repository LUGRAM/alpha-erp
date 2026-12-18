<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mouvements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('piece_id')->constrained('pieces');
            $table->foreignId('taille_id')->constrained('tailles');
            $table->string('type', 20);
            $table->unsignedInteger('quantite');
            // Clé d'idempotence générée par l'appareil : un renvoi ne crée jamais un second mouvement.
            $table->uuid('client_uuid')->unique();
            $table->foreignId('auteur_id')->constrained('users');
            // Heure de l'appareil, qui peut précéder de beaucoup l'enregistrement (saisie hors ligne).
            $table->timestamp('saisi_le');
            // Journal en ajout seul : une date de création, jamais de date de modification.
            $table->timestamp('created_at')->useCurrent();

            // Les cumuls (reçu, stocké, en finitions) se calculent par pièce et par taille.
            $table->index(['piece_id', 'taille_id']);
        });

        DB::statement('ALTER TABLE mouvements ADD CONSTRAINT mouvements_quantite_positive CHECK (quantite > 0)');
        DB::statement("ALTER TABLE mouvements ADD CONSTRAINT mouvements_type_connu CHECK (type IN ('ENTREE_FINITIONS', 'STOCKAGE'))");

        // Journal en ajout seul : ni UPDATE ni DELETE, même par une requête directe. La fonction
        // est créée et supprimée par la migration des ajustements, qui précède celle-ci.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER mouvements_ajout_seul
                BEFORE UPDATE OR DELETE ON mouvements
                FOR EACH ROW EXECUTE FUNCTION interdire_modification_journal()
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements');
    }
};
