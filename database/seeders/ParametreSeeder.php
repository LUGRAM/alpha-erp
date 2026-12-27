<?php

namespace Database\Seeders;

use App\Models\Parametre;
use Illuminate\Database\Seeder;

class ParametreSeeder extends Seeder
{
    /**
     * Valeurs initiales de seed-data.md, celles de Parametre par défaut : coefficients de production à 1,
     * date limite de stock et rentrée des classes. Ne touche pas à des paramètres déjà enregistrés.
     */
    public function run(): void
    {
        if (! Parametre::query()->exists()) {
            Parametre::enregistrer([]);
        }
    }
}
