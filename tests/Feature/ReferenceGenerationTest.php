<?php

use App\Domain\BaseService;
use App\Enums\DetailCol;
use App\Models\Couleur;
use App\Models\Piece;
use App\Models\User;

beforeEach(function () {
    $this->seed(\Database\Seeders\CouleurSeeder::class);
});

function creerBaseDeTest(string $chemise, string $secondaire, DetailCol $detail, bool $bandes): \App\Models\Base
{
    return app(BaseService::class)->creer([
        'couleur_chemise_id' => Couleur::where('code', $chemise)->firstOrFail()->id,
        'couleur_secondaire_id' => Couleur::where('code', $secondaire)->firstOrFail()->id,
        'detail_col' => $detail,
        'bandes_culotte' => $bandes,
    ]);
}

test('B1 AZU/GRI col sans bandes génère exactement ses cinq références', function () {
    creerBaseDeTest('AZU', 'GRI', DetailCol::Col, false);

    expect(Piece::pluck('reference')->sort()->values()->all())->toBe([
        'CHE-AZU-COL-GRI',
        'CUL-GRI',
        'JUP-GRI',
        'ROB-GRI-DET-AZU-DER',
        'ROB-GRI-DET-AZU-DEV',
    ]);
});

test('B2 MAY/MAR col sans bandes génère exactement ses cinq références', function () {
    creerBaseDeTest('MAY', 'MAR', DetailCol::Col, false);

    expect(Piece::pluck('reference')->sort()->values()->all())->toBe([
        'CHE-MAY-COL-MAR',
        'CUL-MAR',
        'JUP-MAR',
        'ROB-MAR-DET-MAY-DER',
        'ROB-MAR-DET-MAY-DEV',
    ]);
});

test('B3 BEI/MRO cravate sans bandes génère exactement ses cinq références', function () {
    creerBaseDeTest('BEI', 'MRO', DetailCol::Cravate, false);

    expect(Piece::pluck('reference')->sort()->values()->all())->toBe([
        'CHE-BEI-CRA-MRO',
        'CUL-MRO',
        'JUP-MRO',
        'ROB-MRO-DET-BEI-DER',
        'ROB-MRO-DET-BEI-DEV',
    ]);
});

test('B4 AZU/MAR col avec bandes génère exactement ses cinq références', function () {
    creerBaseDeTest('AZU', 'MAR', DetailCol::Col, true);

    expect(Piece::pluck('reference')->sort()->values()->all())->toBe([
        'CHE-AZU-COL-MAR',
        'CUL-MAR-BAN-AZU',
        'JUP-MAR',
        'ROB-MAR-DET-AZU-DER',
        'ROB-MAR-DET-AZU-DEV',
    ]);
});

test('créer B5 MAY/GRI réutilise CUL-GRI de B1 sans doublon', function () {
    creerBaseDeTest('AZU', 'GRI', DetailCol::Col, false); // B1
    creerBaseDeTest('MAY', 'GRI', DetailCol::Col, false); // B5

    expect(Piece::where('reference', 'CUL-GRI')->count())->toBe(1);
    expect(Piece::where('reference', 'JUP-GRI')->count())->toBe(1);
    expect(Piece::where('reference', 'CHE-MAY-COL-GRI')->count())->toBe(1);
});

test('deux créations simultanées de la même pièce ne créent qu\'une ligne', function () {
    // Simule la seconde requête concurrente : la ligne existe déjà quand le service tente l'INSERT.
    Piece::create([
        'reference' => 'CUL-GRI',
        'type' => \App\Enums\TypePiece::Culotte,
        'couleur_secondaire_id' => Couleur::where('code', 'GRI')->firstOrFail()->id,
        'avec_bandes' => false,
    ]);

    creerBaseDeTest('AZU', 'GRI', DetailCol::Col, false); // B1 : CUL-GRI déjà là, doit être réutilisée.

    expect(Piece::where('reference', 'CUL-GRI')->count())->toBe(1);
});

test('créer deux fois la même base ne crée ni base ni pièce en double', function () {
    $premiere = creerBaseDeTest('AZU', 'GRI', DetailCol::Col, false);
    $seconde = creerBaseDeTest('AZU', 'GRI', DetailCol::Col, false);

    expect($seconde->id)->toBe($premiere->id);
    expect(\App\Models\Base::count())->toBe(1);
    expect(Piece::count())->toBe(5);
});

test('un utilisateur atelier ne peut pas créer de couleur', function () {
    $atelier = User::factory()->create();

    expect($atelier->can('create', Couleur::class))->toBeFalse();
});

test('un administrateur peut créer une couleur', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->can('create', Couleur::class))->toBeTrue();
});
