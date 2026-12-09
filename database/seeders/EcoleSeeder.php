<?php

namespace Database\Seeders;

use App\Domain\BaseService;
use App\Enums\DetailCol;
use App\Enums\TenueFilles;
use App\Models\Couleur;
use App\Models\Ecole;
use Illuminate\Database\Seeder;

class EcoleSeeder extends Seeder
{
    public function run(BaseService $bases): void
    {
        $couleur = fn (string $code) => Couleur::where('code', $code)->firstOrFail();

        $baseDe = fn (string $chemise, string $secondaire, DetailCol $detail, bool $bandes) => $bases->creer([
            'couleur_chemise_id' => $couleur($chemise)->id,
            'couleur_secondaire_id' => $couleur($secondaire)->id,
            'detail_col' => $detail,
            'bandes_culotte' => $bandes,
        ]);

        $ecoles = [
            ['nom' => 'École A', 'garcons' => 520, 'filles' => 530, 'base' => $baseDe('AZU', 'GRI', DetailCol::Col, false), 'tenue' => TenueFilles::RobeDevant],
            ['nom' => 'École B', 'garcons' => 310, 'filles' => 310, 'base' => $baseDe('MAY', 'MAR', DetailCol::Col, false), 'tenue' => TenueFilles::Jupe],
            ['nom' => 'École C', 'garcons' => 215, 'filles' => 215, 'base' => $baseDe('BEI', 'MRO', DetailCol::Cravate, false), 'tenue' => TenueFilles::RobeDerriere],
            ['nom' => 'École D', 'garcons' => 270, 'filles' => 270, 'base' => $baseDe('AZU', 'MAR', DetailCol::Col, true), 'tenue' => TenueFilles::Jupe],
        ];

        foreach ($ecoles as $ecole) {
            Ecole::firstOrCreate(
                ['nom' => $ecole['nom']],
                [
                    'effectif_garcons' => $ecole['garcons'],
                    'effectif_filles' => $ecole['filles'],
                    'base_id' => $ecole['base']->id,
                    'tenue_filles' => $ecole['tenue'],
                ]
            );
        }
    }
}
