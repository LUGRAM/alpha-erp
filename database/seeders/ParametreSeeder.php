<?php

namespace Database\Seeders;

use App\Models\Parametre;
use Illuminate\Database\Seeder;

class ParametreSeeder extends Seeder
{
    /**
     * Valeurs initiales de seed-data.md : une pièce par élève. La date de rentrée reste vide
     * (point ouvert 3 de domain.md : le propriétaire doit fournir la date réelle). Ne touche pas
     * à des paramètres déjà enregistrés.
     */
    public function run(): void
    {
        if (! Parametre::query()->exists()) {
            Parametre::enregistrer(['pieces_par_eleve' => Parametre::PIECES_PAR_ELEVE_PAR_DEFAUT]);
        }
    }
}
