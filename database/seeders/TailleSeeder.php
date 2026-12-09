<?php

namespace Database\Seeders;

use App\Models\Taille;
use Illuminate\Database\Seeder;

class TailleSeeder extends Seeder
{
    /**
     * Répartition par défaut de seed-data.md. Modifiable : point ouvert 1 de domain.md
     * (répartition par taille éditable ou issue des ventes passées, à trancher par le
     * propriétaire). Stockée en base, pas en constante, pour rester facile à changer.
     */
    public function run(): void
    {
        $tailles = [
            ['code' => 'N0', 'ordre' => 0, 'repartition_defaut' => 10],
            ['code' => 'N1', 'ordre' => 1, 'repartition_defaut' => 15],
            ['code' => 'N2', 'ordre' => 2, 'repartition_defaut' => 20],
            ['code' => 'N3', 'ordre' => 3, 'repartition_defaut' => 25],
            ['code' => 'N4', 'ordre' => 4, 'repartition_defaut' => 18],
            ['code' => 'N5', 'ordre' => 5, 'repartition_defaut' => 12],
        ];

        foreach ($tailles as $taille) {
            Taille::firstOrCreate(['code' => $taille['code']], $taille);
        }
    }
}
