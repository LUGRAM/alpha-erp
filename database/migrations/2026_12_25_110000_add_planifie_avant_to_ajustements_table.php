<?php

use App\Domain\PlanificationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Décision du propriétaire (25 décembre 2026) : l'historique des ajustements affiche « avant → après ».
 * `planifie_avant` est le planifié de la case au moment de l'ajustement, écrit une seule fois à la
 * création. C'est une trace historique, pas un total : aucun calcul ne la lit (domain.md section 5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ajustements', function (Blueprint $table) {
            $table->integer('planifie_avant')->nullable();
        });

        $this->reconstituerLesTracesExistantes();

        DB::statement('ALTER TABLE ajustements ALTER COLUMN planifie_avant SET NOT NULL');
    }

    public function down(): void
    {
        Schema::table('ajustements', function (Blueprint $table) {
            $table->dropColumn('planifie_avant');
        });
    }

    /**
     * Les ajustements déjà écrits (base de développement : aucune donnée de production n'existe encore)
     * n'ont pas de trace. On la reconstitue au mieux : le besoin calculé d'aujourd'hui plus les écarts
     * précédents de la même case. Le journal étant en ajout seul, son déclencheur est suspendu le temps
     * de ce remplissage, dans la transaction de la migration. Une base neuve n'a rien à reconstituer.
     */
    private function reconstituerLesTracesExistantes(): void
    {
        $ajustements = DB::table('ajustements')
            ->join('pieces', 'pieces.id', '=', 'ajustements.piece_id')
            ->join('tailles', 'tailles.id', '=', 'ajustements.taille_id')
            ->orderBy('ajustements.id')
            ->get(['ajustements.id', 'ajustements.piece_id', 'ajustements.taille_id', 'ajustements.delta', 'pieces.reference', 'tailles.code']);

        if ($ajustements->isEmpty()) {
            return;
        }

        $grille = app(PlanificationService::class)->grille();
        $cumuls = [];

        DB::statement('ALTER TABLE ajustements DISABLE TRIGGER ajustements_ajout_seul');

        foreach ($ajustements as $ajustement) {
            $case = "{$ajustement->piece_id}-{$ajustement->taille_id}";
            $calcule = $grille->ligne($ajustement->reference)?->cellules[$ajustement->code]->calcule ?? 0;

            DB::table('ajustements')->where('id', $ajustement->id)->update(['planifie_avant' => $calcule + ($cumuls[$case] ?? 0)]);

            $cumuls[$case] = ($cumuls[$case] ?? 0) + (int) $ajustement->delta;
        }

        DB::statement('ALTER TABLE ajustements ENABLE TRIGGER ajustements_ajout_seul');
    }
};
