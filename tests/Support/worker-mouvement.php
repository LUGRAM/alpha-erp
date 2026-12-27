<?php

/**
 * Processus de travail du test de concurrence (ConcurrenceStockageTest) : enregistre un mouvement
 * par MouvementService, comme le ferait une requête distincte, dans son propre processus et sa
 * propre connexion PostgreSQL.
 *
 * Protocole : le processus s'annonce (« pret ») une fois l'application démarrée, attend « go » sur
 * son entrée standard, enregistre le mouvement, puis écrit une ligne JSON avec le résultat.
 * Argument : un JSON {piece_id, taille_id, type, quantite, client_uuid, auteur_id}, et {corrige, motif}
 * pour une correction.
 */

use App\Domain\Exceptions\CorrectionImpossible;
use App\Domain\Exceptions\StockageSuperieurEnFinitions;
use App\Domain\MouvementService;
use App\Enums\TypeMouvement;
use App\Models\Piece;
use App\Models\Taille;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Garde-fou : ce processus écrit des mouvements, jamais ailleurs que dans la base de test.
if (DB::connection()->getDatabaseName() !== 'alpha_erp_test') {
    fwrite(STDERR, 'Base inattendue : '.DB::connection()->getDatabaseName()."\n");
    exit(2);
}

$args = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);

fwrite(STDOUT, "pret\n");
fflush(STDOUT);
fgets(STDIN);   // attend « go » : les deux processus partent ensemble

try {
    $service = $app->make(MouvementService::class);
    $piece = Piece::findOrFail($args['piece_id']);
    $taille = Taille::findOrFail($args['taille_id']);
    $type = TypeMouvement::from($args['type']);
    $auteur = User::findOrFail($args['auteur_id']);

    $resultat = $type === TypeMouvement::Correction
        ? $service->corriger($piece, $taille, TypeMouvement::from($args['corrige']), $args['quantite'], $args['motif'], $args['client_uuid'], $auteur)
        : $service->enregistrer($piece, $taille, $type, $args['quantite'], $args['client_uuid'], $auteur);

    $sortie = ['statut' => $resultat->cree ? 'cree' : 'rejoue', 'mouvement_id' => $resultat->mouvement->id];
} catch (StockageSuperieurEnFinitions|CorrectionImpossible $refus) {
    $sortie = ['statut' => 'refuse', 'code' => $refus->codeMetier(), 'disponible' => $refus->disponible];
}

fwrite(STDOUT, json_encode($sortie)."\n");
