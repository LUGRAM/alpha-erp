<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Décisions du propriétaire, 27 décembre 2026 : un coefficient de production par type de pièce remplace le
 * réglage unique `pieces_par_eleve`, et deux dates remplacent `date_rentree`.
 */
return new class extends Migration
{
    private const COEFFICIENTS = ['coefficient_che', 'coefficient_cul', 'coefficient_jup', 'coefficient_rob'];

    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            foreach (self::COEFFICIENTS as $colonne) {
                $table->decimal($colonne, 4, 2)->default(1);
            }
            $table->date('date_limite_stock')->nullable();      // sert à la cadence requise
            $table->date('date_rentree_classes')->nullable();   // affichée seulement
        });

        // Le réglage unique devient le coefficient de chaque type : le planifié ne change pas.
        // L'ancienne date de rentrée n'était pas une date limite de stock : les dates décidées la remplacent.
        DB::table('parametres')->update([
            ...array_fill_keys(self::COEFFICIENTS, DB::raw('pieces_par_eleve')),
            'date_limite_stock' => '2027-08-23',
            'date_rentree_classes' => '2027-09-01',
        ]);

        foreach (self::COEFFICIENTS as $colonne) {
            DB::statement("ALTER TABLE parametres ADD CONSTRAINT parametres_{$colonne}_minimum CHECK ({$colonne} >= 1)");
        }

        // La contrainte sur pieces_par_eleve disparaît avec sa colonne.
        Schema::table('parametres', fn (Blueprint $table) => $table->dropColumn(['pieces_par_eleve', 'date_rentree']));
    }

    /** Le retour perd les décimales et les écarts entre types : le plus grand coefficient, arrondi au-dessus. */
    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->date('date_rentree')->nullable();
            $table->unsignedSmallInteger('pieces_par_eleve')->default(1);
        });

        DB::table('parametres')->update([
            'date_rentree' => DB::raw('date_limite_stock'),
            'pieces_par_eleve' => DB::raw('CEIL(GREATEST('.implode(', ', self::COEFFICIENTS).'))'),
        ]);
        DB::statement('ALTER TABLE parametres ADD CONSTRAINT parametres_pieces_par_eleve_positif CHECK (pieces_par_eleve >= 1)');

        Schema::table('parametres', fn (Blueprint $table) => $table->dropColumn([
            ...self::COEFFICIENTS, 'date_limite_stock', 'date_rentree_classes',
        ]));
    }
};
