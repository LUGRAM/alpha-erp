<?php

namespace Database\Seeders;

use App\Models\Couleur;
use Illuminate\Database\Seeder;

class CouleurSeeder extends Seeder
{
    public function run(): void
    {
        $couleurs = [
            ['code' => 'AZU', 'nom' => 'Bleu azur', 'hex' => '#3A9AD9'],
            ['code' => 'MAY', 'nom' => 'Bleu maya', 'hex' => '#73C2FB'],
            ['code' => 'MAR', 'nom' => 'Bleu marine', 'hex' => '#1F2F5C'],
            ['code' => 'GRI', 'nom' => 'Gris', 'hex' => '#8A8D91'],
            ['code' => 'BEI', 'nom' => 'Beige', 'hex' => '#D8C3A5'],
            ['code' => 'MRO', 'nom' => 'Marron', 'hex' => '#6B4226'],
        ];

        foreach ($couleurs as $couleur) {
            Couleur::firstOrCreate(['code' => $couleur['code']], $couleur);
        }
    }
}
