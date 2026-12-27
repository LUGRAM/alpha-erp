<?php

use App\Domain\Planification\Coefficients;
use App\Enums\TypePiece;

it('multiplie l\'effectif par le coefficient du type et arrondit à l\'entier supérieur', function (int $effectif, int $centiemes, int $attendu) {
    $coefficients = new Coefficients(['CHE' => $centiemes, 'CUL' => 100, 'JUP' => 100, 'ROB' => 100]);

    expect($coefficients->quantite($effectif, TypePiece::Chemise))->toBe($attendu)
        ->and($coefficients->quantite($effectif, TypePiece::Culotte))->toBe($effectif);
})->with([
    'coefficient 1' => [215, 100, 215],
    'demi-pièce arrondie au-dessus' => [215, 150, 323],
    'compte juste, sans erreur de flottant (100 × 1,1)' => [100, 110, 110],
    'un centième de trop suffit' => [1, 101, 2],
    'effectif nul' => [0, 150, 0],
]);

it('lit le type dans la référence', function () {
    expect(TypePiece::deLaReference('ROB-GRI-DET-AZU-DEV'))->toBe(TypePiece::Robe)
        ->and(TypePiece::deLaReference('CUL-GRI'))->toBe(TypePiece::Culotte);
});
