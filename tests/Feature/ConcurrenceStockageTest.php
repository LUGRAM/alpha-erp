<?php

use App\Domain\MouvementService;
use App\Enums\TypeMouvement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Concurrence réelle : chaque mouvement est enregistré par son propre processus PHP, avec sa propre
 * connexion PostgreSQL, donc dans sa propre transaction. Un test en un seul processus ne prouverait
 * rien : deux requêtes simultanées se verraient l'une l'autre sans jamais se concurrencer.
 *
 * Ces tests valident leurs données (COMMIT) pour que les processus les voient, puis vident la base
 * à la fin. Un déclencheur temporaire ralentit l'insertion des stockages : sans verrou, les deux
 * processus liraient la même quantité en finitions avant que l'un d'eux n'enregistre.
 */

/** Données de départ validées en base : 10 pièces CUL-GRI N3 en finitions, et le déclencheur de ralentissement. */
function preparerBaseValidee(): array
{
    test()->seed(DatabaseSeeder::class);

    $atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
    $piece = pieceParReference('CUL-GRI');
    $taille = tailleParCode('N3');

    app(MouvementService::class)->enregistrer(
        $piece, $taille, TypeMouvement::EntreeFinitions, 10, (string) Str::uuid(), $atelier,
    );

    DB::unprepared(<<<'SQL'
        CREATE FUNCTION test_pause_stockage() RETURNS trigger AS $$
        BEGIN
            PERFORM pg_sleep(0.8);
            RETURN NEW;
        END;
        $$ LANGUAGE plpgsql
        SQL);
    DB::unprepared(<<<'SQL'
        CREATE TRIGGER test_pause_stockage
            BEFORE INSERT ON mouvements
            FOR EACH ROW WHEN (NEW.type IN ('STOCKAGE', 'CORRECTION'))
            EXECUTE FUNCTION test_pause_stockage()
        SQL);

    DB::commit();   // termine la transaction du test : les autres connexions voient désormais les données

    return ['piece_id' => $piece->id, 'taille_id' => $taille->id, 'auteur_id' => $atelier->id];
}

function viderBaseValidee(): void
{
    DB::unprepared('DROP TRIGGER IF EXISTS test_pause_stockage ON mouvements');
    DB::unprepared('DROP FUNCTION IF EXISTS test_pause_stockage()');

    $tables = array_filter(array_column(Schema::getTables(), 'name'), fn (string $table) => $table !== 'migrations');
    DB::unprepared('TRUNCATE '.implode(', ', array_map(fn (string $table) => '"'.$table.'"', $tables)).' RESTART IDENTITY CASCADE');
}

/** Lit une ligne sur un flux, sans attendre indéfiniment. */
function lireUneLigne($flux, int $secondes): string
{
    $lecture = [$flux];
    $ecriture = $exception = null;

    if (stream_select($lecture, $ecriture, $exception, $secondes) === 0) {
        throw new RuntimeException("Aucune réponse du processus en {$secondes} s.");
    }

    return (string) fgets($flux);
}

/**
 * Lance un processus par travail, attend que tous soient prêts, les libère ensemble, puis renvoie
 * le résultat JSON de chacun.
 *
 * @param  list<array<string, mixed>>  $travaux
 * @return list<array<string, mixed>>
 */
function lancerEnParallele(array $travaux): array
{
    $connexion = config('database.connections.'.config('database.default'));

    // La base est transmise explicitement : le processus fils ne doit jamais retomber sur celle de .env.
    $environnement = array_merge(getenv(), [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'pgsql',
        'DB_HOST' => (string) $connexion['host'],
        'DB_PORT' => (string) $connexion['port'],
        'DB_DATABASE' => (string) $connexion['database'],
        'DB_USERNAME' => (string) $connexion['username'],
        'DB_PASSWORD' => (string) $connexion['password'],
        'DB_URL' => '',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
    ]);

    $processus = [];
    foreach ($travaux as $i => $travail) {
        $processus[$i] = ['pipes' => []];
        $processus[$i]['handle'] = proc_open(
            [PHP_BINARY, base_path('tests/Support/worker-mouvement.php'), json_encode($travail, JSON_THROW_ON_ERROR)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $processus[$i]['pipes'],
            base_path(),
            $environnement,
        );
    }

    try {
        foreach ($processus as $i => $p) {
            $annonce = trim(lireUneLigne($p['pipes'][1], 120));
            if ($annonce !== 'pret') {
                throw new RuntimeException("Le processus {$i} n'a pas démarré : ".stream_get_contents($p['pipes'][2]));
            }
        }

        // Départ commun : les deux processus ont démarré l'application et attendent ce signal.
        foreach ($processus as $p) {
            fwrite($p['pipes'][0], "go\n");
        }
        foreach ($processus as $p) {
            fclose($p['pipes'][0]);
            stream_set_blocking($p['pipes'][1], false);
        }

        $sorties = array_fill_keys(array_keys($processus), '');
        $limite = microtime(true) + 90;
        do {
            $enCours = false;
            foreach ($processus as $i => $p) {
                $sorties[$i] .= (string) stream_get_contents($p['pipes'][1]);
                $enCours = $enCours || proc_get_status($p['handle'])['running'];
            }
            if ($enCours) {
                usleep(20_000);
            }
        } while ($enCours && microtime(true) < $limite);

        $resultats = [];
        foreach ($processus as $i => $p) {
            $sorties[$i] .= (string) stream_get_contents($p['pipes'][1]);
            $lignes = array_values(array_filter(array_map('trim', explode("\n", $sorties[$i]))));
            $derniere = end($lignes);
            $resultat = is_string($derniere) ? json_decode($derniere, true) : null;

            if (! is_array($resultat)) {
                throw new RuntimeException("Le processus {$i} n'a rien renvoyé d'exploitable : {$sorties[$i]} ".stream_get_contents($p['pipes'][2]));
            }

            $resultats[] = $resultat;
        }

        return $resultats;
    } finally {
        foreach ($processus as $p) {
            if (proc_get_status($p['handle'])['running']) {
                proc_terminate($p['handle']);
            }
            proc_close($p['handle']);
        }
    }
}

it('laisse passer un seul de deux stockages concurrents de 8 sur 10 en finitions', function () {
    $base = preparerBaseValidee();

    try {
        $stockage = fn () => $base + ['type' => 'STOCKAGE', 'quantite' => 8, 'client_uuid' => (string) Str::uuid()];

        $resultats = lancerEnParallele([$stockage(), $stockage()]);

        $statuts = array_column($resultats, 'statut');
        sort($statuts);
        $refus = collect($resultats)->firstWhere('statut', 'refuse');

        expect($statuts)->toBe(['cree', 'refuse'])
            ->and($refus['code'])->toBe('STOCKAGE_SUPERIEUR_EN_FINITIONS')
            ->and($refus['disponible'])->toBe(2)
            ->and((int) DB::table('mouvements')->where('type', 'STOCKAGE')->count())->toBe(1)
            ->and((int) DB::table('mouvements')->where('type', 'STOCKAGE')->sum('quantite'))->toBe(8);
    } finally {
        viderBaseValidee();
    }
});

it('ne crée qu\'un mouvement quand le même client_uuid arrive dans deux requêtes simultanées', function () {
    $base = preparerBaseValidee();

    try {
        $stockage = $base + ['type' => 'STOCKAGE', 'quantite' => 8, 'client_uuid' => (string) Str::uuid()];

        $resultats = lancerEnParallele([$stockage, $stockage]);

        $statuts = array_column($resultats, 'statut');
        sort($statuts);

        expect($statuts)->toBe(['cree', 'rejoue'])
            ->and(array_unique(array_column($resultats, 'mouvement_id')))->toHaveCount(1)
            ->and((int) DB::table('mouvements')->where('type', 'STOCKAGE')->count())->toBe(1);
    } finally {
        viderBaseValidee();
    }
});

it('laisse passer un seul d\'un stockage et d\'une correction concurrents sur les mêmes pièces', function () {
    $base = preparerBaseValidee();

    try {
        $resultats = lancerEnParallele([
            $base + ['type' => 'STOCKAGE', 'quantite' => 8, 'client_uuid' => (string) Str::uuid()],
            $base + ['type' => 'CORRECTION', 'corrige' => 'ENTREE_FINITIONS', 'motif' => 'Erreur', 'quantite' => 8, 'client_uuid' => (string) Str::uuid()],
        ]);

        $statuts = array_column($resultats, 'statut');
        sort($statuts);

        expect($statuts)->toBe(['cree', 'refuse'])
            ->and(collect($resultats)->firstWhere('statut', 'refuse')['disponible'])->toBe(2)
            ->and(cumulsDeLaCase('CUL-GRI', 'N3')['enFinitions'])->toBe(2);
    } finally {
        viderBaseValidee();
    }
});
