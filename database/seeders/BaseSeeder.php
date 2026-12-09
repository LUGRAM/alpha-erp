<?php

namespace Database\Seeders;

use App\Domain\BaseService;
use App\Enums\DetailCol;
use App\Models\Couleur;
use Illuminate\Database\Seeder;

class BaseSeeder extends Seeder
{
    public function run(BaseService $bases): void
    {
        $couleur = fn (string $code) => Couleur::where('code', $code)->firstOrFail();

        // B1 AZU/GRI COL sans bandes
        $bases->creer([
            'couleur_chemise_id' => $couleur('AZU')->id,
            'couleur_secondaire_id' => $couleur('GRI')->id,
            'detail_col' => DetailCol::Col,
            'bandes_culotte' => false,
        ]);

        // B2 MAY/MAR COL sans bandes
        $bases->creer([
            'couleur_chemise_id' => $couleur('MAY')->id,
            'couleur_secondaire_id' => $couleur('MAR')->id,
            'detail_col' => DetailCol::Col,
            'bandes_culotte' => false,
        ]);

        // B3 BEI/MRO CRA sans bandes
        $bases->creer([
            'couleur_chemise_id' => $couleur('BEI')->id,
            'couleur_secondaire_id' => $couleur('MRO')->id,
            'detail_col' => DetailCol::Cravate,
            'bandes_culotte' => false,
        ]);

        // B4 AZU/MAR COL avec bandes
        $bases->creer([
            'couleur_chemise_id' => $couleur('AZU')->id,
            'couleur_secondaire_id' => $couleur('MAR')->id,
            'detail_col' => DetailCol::Col,
            'bandes_culotte' => true,
        ]);
    }
}
