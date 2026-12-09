<?php

use App\Domain\Exceptions\JournalEnAjoutSeul;
use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Models\Ajustement;
use App\Models\Piece;
use App\Models\Taille;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function pieceParReference(string $reference): Piece
{
    return Piece::where('reference', $reference)->firstOrFail();
}

function tailleParCode(string $code): Taille
{
    return Taille::where('code', $code)->firstOrFail();
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->service = app(PlanificationService::class);
    $this->admin = User::factory()->admin()->create();
});

it('laisse le total inchangé avec −5 sur N2 et +5 sur N3, et le fait apparaître dans l\'historique', function () {
    $culotte = pieceParReference('CUL-MRO');
    $avant = $this->service->grille();

    $this->service->ajuster($culotte, tailleParCode('N2'), -5, MotifAjustement::MesuresReelles, $this->admin);
    $this->service->ajuster($culotte, tailleParCode('N3'), 5, MotifAjustement::MesuresReelles, $this->admin);

    $apres = $this->service->grille();
    $ligne = $apres->ligne('CUL-MRO');
    $ajustees = array_keys(array_filter($ligne->cellules, fn ($cellule) => $cellule->estAjustee()));

    expect($apres->totalGeneral())->toBe($avant->totalGeneral())
        ->and($apres->totalGeneral())->toBe(4535)
        ->and($ligne->total())->toBe(215)
        ->and($ligne->cellules['N2']->planifie())->toBe(38)   // 43 calculés − 5
        ->and($ligne->cellules['N3']->planifie())->toBe(59)   // 54 calculés + 5
        ->and($ajustees)->toBe(['N2', 'N3']);

    $historique = $this->service->historique();

    expect($historique)->toHaveCount(2)
        ->and($historique->pluck('delta')->all())->toBe([5, -5])   // le plus récent d'abord
        ->and($historique->map(fn (Ajustement $a) => $a->piece->reference.' '.$a->taille->code)->all())
        ->toBe(['CUL-MRO N3', 'CUL-MRO N2']);
});

it('porte le planifié de CUL-MRO N3 à 60 et le total de la pièce à 221 après +6 (scénario de seed-data.md)', function () {
    $this->service->ajuster(pieceParReference('CUL-MRO'), tailleParCode('N3'), 6, MotifAjustement::MesuresReelles, $this->admin);

    $ligne = $this->service->grille()->ligne('CUL-MRO');

    expect($ligne->cellules['N3']->calcule)->toBe(54)
        ->and($ligne->cellules['N3']->planifie())->toBe(60)
        ->and($ligne->total())->toBe(221);
});

it('ne marque comme ajustée que la case modifiée', function () {
    $this->service->ajuster(pieceParReference('CUL-MRO'), tailleParCode('N3'), 6, MotifAjustement::MargeSecurite, $this->admin);

    $ligne = $this->service->grille()->ligne('CUL-MRO');

    expect($ligne->cellules['N3']->estAjustee())->toBeTrue()
        ->and($ligne->cellules['N3']->ajustement)->toBe(6)
        ->and($ligne->cellules['N2']->estAjustee())->toBeFalse()
        ->and($ligne->cellules['N2']->ajustement)->toBe(0);
});

it('additionne les ajustements successifs d\'une même case', function () {
    $culotte = pieceParReference('CUL-MRO');
    $n3 = tailleParCode('N3');

    $this->service->ajuster($culotte, $n3, 4, MotifAjustement::MesuresReelles, $this->admin);
    $this->service->ajuster($culotte, $n3, 3, MotifAjustement::MargeSecurite, $this->admin);
    $this->service->ajuster($culotte, $n3, -1, MotifAjustement::Autre, $this->admin);

    expect($this->service->grille()->ligne('CUL-MRO')->cellules['N3']->planifie())->toBe(60);   // 54 + 4 + 3 − 1
});

it('ne marque pas comme ajustée une case dont les ajustements s\'annulent', function () {
    $culotte = pieceParReference('CUL-MRO');
    $n3 = tailleParCode('N3');

    $this->service->ajuster($culotte, $n3, 5, MotifAjustement::MargeSecurite, $this->admin);
    $this->service->ajuster($culotte, $n3, -5, MotifAjustement::MargeSecurite, $this->admin);

    $cellule = $this->service->grille()->ligne('CUL-MRO')->cellules['N3'];

    expect($cellule->estAjustee())->toBeFalse()
        ->and($cellule->planifie())->toBe(54)
        ->and($this->service->historique())->toHaveCount(2);   // le journal garde les deux écritures
});

it('fait apparaître dans la grille une pièce sans besoin calculé qui reçoit un ajustement', function () {
    // Aucune école B1 en jupe : JUP-GRI n'a aucun besoin calculé.
    expect($this->service->grille()->ligne('JUP-GRI'))->toBeNull();

    $this->service->ajuster(pieceParReference('JUP-GRI'), tailleParCode('N3'), 10, MotifAjustement::MargeSecurite, $this->admin);

    $grille = $this->service->grille();
    $ligne = $grille->ligne('JUP-GRI');

    expect($ligne)->not->toBeNull()
        ->and($ligne->totalCalcule())->toBe(0)
        ->and($ligne->total())->toBe(10)
        ->and($ligne->cellules['N3']->estAjustee())->toBeTrue()
        ->and($grille->totalGeneral())->toBe(4545);
});

it('enregistre le motif, le commentaire, l\'auteur et la date de l\'ajustement', function () {
    $ajustement = $this->service->ajuster(
        pieceParReference('CUL-MRO'),
        tailleParCode('N2'),
        -5,
        MotifAjustement::MesuresReelles,
        $this->admin,
        'Mesures prises sur 30 élèves',
    );

    $ajustement = Ajustement::findOrFail($ajustement->id);

    expect($ajustement->delta)->toBe(-5)
        ->and($ajustement->motif)->toBe(MotifAjustement::MesuresReelles)
        ->and($ajustement->commentaire)->toBe('Mesures prises sur 30 élèves')
        ->and($ajustement->auteur_id)->toBe($this->admin->id)
        ->and($ajustement->created_at)->not->toBeNull();
});

it('refuse un ajustement nul et n\'enregistre rien', function () {
    expect(fn () => $this->service->ajuster(
        pieceParReference('CUL-MRO'),
        tailleParCode('N2'),
        0,
        MotifAjustement::Autre,
        $this->admin,
    ))->toThrow(InvalidArgumentException::class);

    expect(Ajustement::count())->toBe(0);
});

it('limite l\'historique et peut le filtrer par pièce', function () {
    $n2 = tailleParCode('N2');
    $this->service->ajuster(pieceParReference('CUL-MRO'), $n2, 1, MotifAjustement::Autre, $this->admin);
    $this->service->ajuster(pieceParReference('CUL-GRI'), $n2, 2, MotifAjustement::Autre, $this->admin);
    $this->service->ajuster(pieceParReference('CUL-MRO'), $n2, 3, MotifAjustement::Autre, $this->admin);

    expect($this->service->historique(limite: 2)->pluck('delta')->all())->toBe([3, 2])
        ->and($this->service->historique(pieceParReference('CUL-MRO'))->pluck('delta')->all())->toBe([3, 1]);
});

it('liste les quatre motifs de domain.md', function () {
    expect(array_map(fn (MotifAjustement $motif) => $motif->value, MotifAjustement::cases()))
        ->toBe(['MESURES_REELLES', 'EFFECTIF_MODIFIE', 'MARGE_SECURITE', 'AUTRE']);
});

// --- Journal en ajout seul -------------------------------------------------------------------

it('interdit de modifier ou de supprimer un ajustement par le modèle', function () {
    $ajustement = $this->service->ajuster(pieceParReference('CUL-MRO'), tailleParCode('N2'), -5, MotifAjustement::Autre, $this->admin);

    expect(fn () => $ajustement->update(['commentaire' => 'modifié']))->toThrow(JournalEnAjoutSeul::class)
        ->and(fn () => $ajustement->delete())->toThrow(JournalEnAjoutSeul::class)
        ->and(fn () => Ajustement::destroy($ajustement->id))->toThrow(JournalEnAjoutSeul::class);

    expect(Ajustement::count())->toBe(1)
        ->and(Ajustement::first()->commentaire)->toBeNull();
});

it('interdit aussi en base de modifier ou de supprimer un ajustement, même par une requête directe', function () {
    $ajustement = $this->service->ajuster(pieceParReference('CUL-MRO'), tailleParCode('N2'), -5, MotifAjustement::Autre, $this->admin);

    // Chaque tentative tourne dans un point de sauvegarde : PostgreSQL abandonne sinon toute la transaction du test.
    expect(fn () => DB::transaction(fn () => DB::table('ajustements')->where('id', $ajustement->id)->update(['delta' => 99])))
        ->toThrow(QueryException::class, 'en ajout seul');
    expect(fn () => DB::transaction(fn () => DB::table('ajustements')->where('id', $ajustement->id)->delete()))
        ->toThrow(QueryException::class, 'en ajout seul');
    expect(fn () => DB::transaction(fn () => DB::table('ajustements')->delete()))
        ->toThrow(QueryException::class, 'en ajout seul');

    expect((int) DB::table('ajustements')->where('id', $ajustement->id)->value('delta'))->toBe(-5);
});

it('refuse en base un ajustement nul', function () {
    expect(fn () => DB::transaction(fn () => DB::table('ajustements')->insert([
        'piece_id' => pieceParReference('CUL-MRO')->id,
        'taille_id' => tailleParCode('N2')->id,
        'delta' => 0,
        'motif' => 'AUTRE',
        'auteur_id' => $this->admin->id,
        'created_at' => now(),
    ])))->toThrow(QueryException::class);
});

it('ne garde ni date de modification ni total dans la table des ajustements', function () {
    expect(Schema::getColumnListing('ajustements'))->toBe([
        'id', 'piece_id', 'taille_id', 'delta', 'motif', 'commentaire', 'auteur_id', 'created_at',
    ]);
});

// --- Droits (point ouvert 2 de domain.md : administrateur seul, en attendant la décision) ---------

it('réserve la création d\'ajustements à l\'administrateur', function () {
    $atelier = User::factory()->create();

    expect($this->admin->can('create', Ajustement::class))->toBeTrue()
        ->and($atelier->can('create', Ajustement::class))->toBeFalse();
});
