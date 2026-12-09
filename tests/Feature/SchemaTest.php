<?php

use Illuminate\Support\Facades\Schema;

it('ne stocke aucun total : stock, planifié, en finitions, couverture… se calculent depuis les journaux', function () {
    // Règle non négociable du projet : une colonne « stock » (ou équivalent) sur une table est un bug.
    $interdites = [
        'stock', 'stocke', 'planifie', 'recu', 'en_finitions', 'couverture',
        'charge_restante', 'reste_a_recevoir', 'quantite_calculee', 'total',
    ];

    $trouvees = [];
    foreach (Schema::getTables() as $table) {
        foreach (Schema::getColumnListing($table['name']) as $colonne) {
            if (in_array($colonne, $interdites, true)) {
                $trouvees[] = "{$table['name']}.{$colonne}";
            }
        }
    }

    expect($trouvees)->toBe([]);
});
