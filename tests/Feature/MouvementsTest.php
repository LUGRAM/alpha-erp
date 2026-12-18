<?php

use App\Domain\Exceptions\JournalEnAjoutSeul;
use App\Domain\Exceptions\StockageSuperieurEnFinitions;
use App\Domain\Mouvements\ResultatMouvement;
use App\Domain\MouvementService;
use App\Domain\PlanificationService;
use App\Enums\MotifAjustement;
use App\Enums\TypeMouvement;
use App\Models\Mouvement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Enregistre un mouvement comme le ferait l'atelier ; sans client_uuid, un nouveau est tiré. */
function saisir(string $reference, string $taille, TypeMouvement $type, int $quantite, ?string $clientUuid = null): ResultatMouvement
{
    return app(MouvementService::class)->enregistrer(
        pieceParReference($reference),
        tailleParCode($taille),
        $type,
        $quantite,
        $clientUuid ?? (string) Str::uuid(),
        User::where('email', 'atelier@alpha-erp.test')->firstOrFail(),
    );
}

/** @return array{recu: int, stocke: int, enFinitions: int} */
function cumulsDeLaCase(string $reference, string $taille): array
{
    $cumuls = app(MouvementService::class)->cumuls(pieceParReference($reference), tailleParCode($taille));

    return ['recu' => $cumuls->recu, 'stocke' => $cumuls->stocke, 'enFinitions' => $cumuls->enFinitions()];
}

/** Le refus levé par le callback ; échoue si le callback n'en lève pas. */
function refusDeStockage(Closure $callback): StockageSuperieurEnFinitions
{
    try {
        $callback();
    } catch (StockageSuperieurEnFinitions $refus) {
        return $refus;
    }

    throw new RuntimeException('Le stockage aurait dû être refusé.');
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

// --- Règle 1 : on ne stocke que ce qui est en finitions -----------------------------------------

it('enregistre une entrée en finitions puis un stockage (étapes 1 et 2 de seed-data.md)', function () {
    saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::EntreeFinitions, 30);

    expect(cumulsDeLaCase('ROB-GRI-DET-AZU-DEV', 'N2'))->toBe(['recu' => 30, 'stocke' => 0, 'enFinitions' => 30]);

    saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 20);

    expect(cumulsDeLaCase('ROB-GRI-DET-AZU-DEV', 'N2'))->toBe(['recu' => 30, 'stocke' => 20, 'enFinitions' => 10]);
});

it('refuse de stocker 15 quand 10 sont en finitions, avec la quantité disponible (étape 3)', function () {
    saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::EntreeFinitions, 30);
    saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 20);

    $refus = refusDeStockage(fn () => saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 15));

    expect($refus->disponible)->toBe(10)
        ->and($refus->demande)->toBe(15)
        ->and($refus->codeMetier())->toBe('STOCKAGE_SUPERIEUR_EN_FINITIONS')
        ->and($refus->getMessage())->toContain('ROB-GRI-DET-AZU-DEV', 'N2', '10')
        ->and(Mouvement::count())->toBe(2)
        ->and(cumulsDeLaCase('ROB-GRI-DET-AZU-DEV', 'N2'))->toBe(['recu' => 30, 'stocke' => 20, 'enFinitions' => 10]);
});

it('refuse de stocker 10 quand 8 sont en finitions : disponible 8, rien d\'enregistré', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 8);

    $refus = refusDeStockage(fn () => saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 10));

    expect($refus->disponible)->toBe(8)
        ->and(Mouvement::count())->toBe(1)
        ->and(Mouvement::where('type', 'STOCKAGE')->count())->toBe(0);
});

it('accepte un stockage égal à ce qui est en finitions, puis refuse le suivant avec 0 disponible', function () {
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 8);
    saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 8);

    $refus = refusDeStockage(fn () => saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 1));

    expect($refus->disponible)->toBe(0)
        ->and(cumulsDeLaCase('CUL-GRI', 'N3')['enFinitions'])->toBe(0);
});

it('refuse de stocker quand rien n\'est entré en finitions', function () {
    $refus = refusDeStockage(fn () => saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 1));

    expect($refus->disponible)->toBe(0)
        ->and(Mouvement::count())->toBe(0);
});

it('contrôle chaque pièce et chaque taille séparément', function () {
    saisir('CUL-GRI', 'N2', TypeMouvement::EntreeFinitions, 10);

    // Même pièce, autre taille ; autre pièce, même taille : rien n'est en finitions à ces deux endroits.
    expect(refusDeStockage(fn () => saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 1))->disponible)->toBe(0)
        ->and(refusDeStockage(fn () => saisir('CUL-MAR', 'N2', TypeMouvement::Stockage, 1))->disponible)->toBe(0);

    saisir('CUL-GRI', 'N2', TypeMouvement::Stockage, 10);

    expect(cumulsDeLaCase('CUL-GRI', 'N2')['enFinitions'])->toBe(0);
});

it('ne laisse aucun stockage dépasser l\'en-finitions, quelle que soit la suite de mouvements', function () {
    mt_srand(2027);
    $ecarts = [];

    for ($i = 0; $i < 60; $i++) {
        $type = mt_rand(0, 2) === 0 ? TypeMouvement::EntreeFinitions : TypeMouvement::Stockage;
        $quantite = mt_rand(1, 25);

        try {
            saisir('CUL-GRI', 'N4', $type, $quantite);
        } catch (StockageSuperieurEnFinitions) {
            // Refus attendu quand le stockage dépasse l'en-finitions : on vérifie l'invariant plus bas.
        }

        $cumuls = cumulsDeLaCase('CUL-GRI', 'N4');
        if ($cumuls['enFinitions'] < 0 || $cumuls['stocke'] > $cumuls['recu']) {
            $ecarts[] = "mouvement {$i} : ".json_encode($cumuls);
        }
    }

    expect($ecarts)->toBe([])
        ->and(Mouvement::count())->toBeGreaterThan(5);
});

// --- Règle 2 : un dépassement du planifié alerte, sans bloquer -----------------------------------

it('accepte une entrée qui dépasse le planifié et signale l\'excédent (étape 5)', function () {
    // CUL-MRO N3 : planifié 54.
    $resultat = saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 60);

    expect($resultat->cree)->toBeTrue()
        ->and($resultat->alerte)->not->toBeNull()
        ->and($resultat->alerte->codeMetier())->toBe('DEPASSEMENT_PLANIFIE')
        ->and($resultat->alerte->excedent)->toBe(6)
        ->and($resultat->alerte->planifie)->toBe(54)
        ->and($resultat->alerte->recu)->toBe(60)
        ->and(Mouvement::count())->toBe(1);   // l'alerte ne bloque rien
});

it('ne signale rien tant que le reçu ne dépasse pas le planifié', function () {
    $dansLeCadre = saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 54);   // pile le planifié
    $audela = saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 1);

    expect($dansLeCadre->alerte)->toBeNull()
        ->and($audela->alerte->excedent)->toBe(1);
});

it('compte les entrées déjà reçues dans l\'excédent', function () {
    $premiere = saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 30);
    $seconde = saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 30);

    expect($premiere->alerte)->toBeNull()
        ->and($seconde->alerte->excedent)->toBe(6)    // 60 reçus pour 54 planifiés
        ->and($seconde->alerte->recu)->toBe(60);
});

it('compare le reçu au planifié ajusté (étape 6)', function () {
    $admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    app(PlanificationService::class)->ajuster(
        pieceParReference('CUL-MRO'), tailleParCode('N3'), 6, MotifAjustement::MesuresReelles, $admin,
    );

    // Planifié 60 : 60 reçus ne dépassent plus rien, un de plus dépasse de 1.
    $pile = saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 60);
    $audela = saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 1);

    expect($pile->alerte)->toBeNull()
        ->and($audela->alerte->excedent)->toBe(1)
        ->and($audela->alerte->planifie)->toBe(60);
});

it('signale tout l\'excédent pour une pièce sans planifié', function () {
    // JUP-GRI : aucune école B1 en jupe, planifié 0.
    $resultat = saisir('JUP-GRI', 'N3', TypeMouvement::EntreeFinitions, 5);

    expect($resultat->alerte->excedent)->toBe(5)
        ->and($resultat->alerte->planifie)->toBe(0)
        ->and(Mouvement::count())->toBe(1);
});

it('ne signale jamais d\'alerte de dépassement pour un stockage', function () {
    saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 60);

    expect(saisir('CUL-MRO', 'N3', TypeMouvement::Stockage, 60)->alerte)->toBeNull();
});

// --- Règle 3 : idempotence par client_uuid ------------------------------------------------------

it('ne crée qu\'un mouvement quand le même client_uuid est envoyé deux fois (étape 4)', function () {
    saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::EntreeFinitions, 30);
    $uuid = (string) Str::uuid();

    $premier = saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 20, $uuid);
    $rejeu = saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 20, $uuid);

    // Le rejeu aurait été refusé (10 seulement en finitions) : l'idempotence passe avant le contrôle.
    expect($premier->cree)->toBeTrue()
        ->and($rejeu->cree)->toBeFalse()
        ->and($rejeu->mouvement->id)->toBe($premier->mouvement->id)
        ->and(Mouvement::count())->toBe(2)
        ->and(cumulsDeLaCase('ROB-GRI-DET-AZU-DEV', 'N2')['stocke'])->toBe(20);
});

it('rejoue une entrée sans rien enregistrer ni recalculer d\'alerte', function () {
    $uuid = (string) Str::uuid();

    $premiere = saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 60, $uuid);
    $rejeu = saisir('CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 60, $uuid);

    expect($premiere->alerte->excedent)->toBe(6)
        ->and($rejeu->cree)->toBeFalse()
        ->and($rejeu->alerte)->toBeNull()
        ->and(Mouvement::count())->toBe(1);
});

it('renvoie le mouvement existant même si le rejeu porte une autre quantité', function () {
    $uuid = (string) Str::uuid();

    $premier = saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 8, $uuid);
    $rejeu = saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 99, $uuid);

    expect($rejeu->mouvement->id)->toBe($premier->mouvement->id)
        ->and($rejeu->mouvement->quantite)->toBe(8)
        ->and(Mouvement::count())->toBe(1);
});

it('ne mémorise pas un stockage refusé : le même client_uuid peut être renvoyé après une entrée', function () {
    $uuid = (string) Str::uuid();

    refusDeStockage(fn () => saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 5, $uuid));
    saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 5);
    $resultat = saisir('CUL-GRI', 'N3', TypeMouvement::Stockage, 5, $uuid);

    expect($resultat->cree)->toBeTrue()
        ->and(cumulsDeLaCase('CUL-GRI', 'N3')['stocke'])->toBe(5);
});

// --- Forme des mouvements -----------------------------------------------------------------------

it('enregistre type, quantité, auteur, client_uuid et heure de saisie de l\'appareil', function () {
    $uuid = (string) Str::uuid();
    $atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
    $saisiLe = CarbonImmutable::parse('2026-12-18 08:30:00');

    $resultat = app(MouvementService::class)->enregistrer(
        pieceParReference('CUL-GRI'), tailleParCode('N3'), TypeMouvement::EntreeFinitions, 12, $uuid, $atelier, $saisiLe,
    );

    $mouvement = Mouvement::findOrFail($resultat->mouvement->id);

    expect($mouvement->type)->toBe(TypeMouvement::EntreeFinitions)
        ->and($mouvement->quantite)->toBe(12)
        ->and($mouvement->client_uuid)->toBe($uuid)
        ->and($mouvement->auteur_id)->toBe($atelier->id)
        ->and($mouvement->piece->reference)->toBe('CUL-GRI')
        ->and($mouvement->taille->code)->toBe('N3')
        ->and($mouvement->saisi_le->toDateTimeString())->toBe('2026-12-18 08:30:00')
        ->and($mouvement->created_at)->not->toBeNull();
});

it('prend l\'heure courante quand l\'appareil n\'envoie pas d\'heure de saisie', function () {
    $this->freezeTime();

    $resultat = saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 1);

    expect(Mouvement::findOrFail($resultat->mouvement->id)->saisi_le->toDateTimeString())->toBe(now()->toDateTimeString());
});

it('refuse une quantité nulle ou négative et n\'enregistre rien', function (int $quantite) {
    expect(fn () => saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, $quantite))
        ->toThrow(InvalidArgumentException::class);

    expect(Mouvement::count())->toBe(0);
})->with([0, -3]);

it('refuse un client_uuid qui n\'est pas un UUID', function () {
    expect(fn () => saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 1, 'pas-un-uuid'))
        ->toThrow(InvalidArgumentException::class);

    expect(Mouvement::count())->toBe(0);
});

it('autorise l\'administrateur et l\'atelier à saisir des mouvements', function () {
    $admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();

    expect($admin->can('create', Mouvement::class))->toBeTrue()
        ->and($atelier->can('create', Mouvement::class))->toBeTrue();
});

// --- Règle 4 : journal en ajout seul ------------------------------------------------------------

it('ne propose aucun moyen de modifier ou de supprimer un mouvement par le modèle', function () {
    $mouvement = saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 8)->mouvement;

    expect(fn () => $mouvement->update(['quantite' => 9]))->toThrow(JournalEnAjoutSeul::class)
        ->and(fn () => $mouvement->delete())->toThrow(JournalEnAjoutSeul::class)
        ->and(fn () => Mouvement::destroy($mouvement->id))->toThrow(JournalEnAjoutSeul::class);

    expect(Mouvement::findOrFail($mouvement->id)->quantite)->toBe(8);
});

it('interdit aussi en base de modifier ou de supprimer un mouvement, même par une requête directe', function () {
    $mouvement = saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 8)->mouvement;

    // Chaque tentative tourne dans un point de sauvegarde : PostgreSQL abandonne sinon toute la transaction du test.
    expect(fn () => DB::transaction(fn () => DB::table('mouvements')->where('id', $mouvement->id)->update(['quantite' => 9])))
        ->toThrow(QueryException::class, 'en ajout seul');
    expect(fn () => DB::transaction(fn () => Mouvement::query()->update(['quantite' => 9])))
        ->toThrow(QueryException::class, 'en ajout seul');
    expect(fn () => DB::transaction(fn () => DB::table('mouvements')->delete()))
        ->toThrow(QueryException::class, 'en ajout seul');

    expect((int) DB::table('mouvements')->where('id', $mouvement->id)->value('quantite'))->toBe(8);
});

it('refuse en base un client_uuid en double, une quantité nulle et un type inconnu', function () {
    $mouvement = saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 8)->mouvement;

    $ligne = fn (array $surcharge) => array_merge([
        'piece_id' => $mouvement->piece_id,
        'taille_id' => $mouvement->taille_id,
        'type' => 'ENTREE_FINITIONS',
        'quantite' => 1,
        'client_uuid' => (string) Str::uuid(),
        'auteur_id' => $mouvement->auteur_id,
        'saisi_le' => now(),
        'created_at' => now(),
    ], $surcharge);

    expect(fn () => DB::transaction(fn () => DB::table('mouvements')->insert($ligne(['client_uuid' => $mouvement->client_uuid]))))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('mouvements')->insert($ligne(['quantite' => 0]))))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('mouvements')->insert($ligne(['type' => 'CORRECTION']))))
        ->toThrow(QueryException::class);

    expect(Mouvement::count())->toBe(1);
});

it('ne garde dans la table des mouvements ni date de modification ni total', function () {
    expect(Schema::getColumnListing('mouvements'))->toBe([
        'id', 'piece_id', 'taille_id', 'type', 'quantite', 'client_uuid', 'auteur_id', 'saisi_le', 'created_at',
    ]);
});

it('liste les deux types de mouvement de domain.md, et pas de correction (point ouvert 4)', function () {
    expect(array_map(fn (TypeMouvement $type) => $type->value, TypeMouvement::cases()))
        ->toBe(['ENTREE_FINITIONS', 'STOCKAGE']);
});
