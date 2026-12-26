<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le code d'une base est « B » suivi de son identifiant. Jusqu'ici, recréer une base existante (les
 * données de démonstration le font) tentait un INSERT refusé par l'unicité, qui consommait quand même
 * un numéro : après B1 à B4, la base suivante aurait reçu B9. BaseService cherche désormais avant
 * d'insérer ; cette migration ramène la séquence juste après la dernière base, pour que la prochaine
 * reçoive le code qui suit. Sans effet sur une base de données saine.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            SELECT setval(
                pg_get_serial_sequence('bases', 'id'),
                COALESCE((SELECT MAX(id) FROM bases), 1),
                (SELECT MAX(id) FROM bases) IS NOT NULL
            )
            SQL);
    }

    public function down(): void
    {
        // Rien à défaire : les numéros sautés ne sont attribués à aucune base.
    }
};
