<?php

namespace App\Domain;

use App\Domain\Exceptions\CorrectionImpossible;
use App\Domain\Exceptions\StockageSuperieurEnFinitions;
use App\Domain\Mouvements\AlerteDepassementPlanifie;
use App\Domain\Mouvements\CumulsDeLaCase;
use App\Domain\Mouvements\CumulsSql;
use App\Domain\Mouvements\ResultatMouvement;
use App\Enums\TypeMouvement;
use App\Models\Mouvement;
use App\Models\Piece;
use App\Models\Taille;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Les mouvements d'atelier : entrée en finitions et stockage (domain.md section 6, règles 1 à 4),
 * et leur correction par l'administrateur (règle 7 ; le droit est celui de MouvementPolicy::corriger).
 *
 * Ce service est la seule porte d'écriture du journal des mouvements, et il n'offre ni modification
 * ni suppression : le journal est en ajout seul (trait AjoutSeul sur le modèle, déclencheur
 * PostgreSQL sur la table). Le Livewire du web et l'API mobile l'appellent, sans réécrire ses règles.
 */
class MouvementService
{
    public function __construct(private readonly PlanificationService $planification) {}

    /**
     * Enregistre un mouvement.
     *
     * - Règle 3 : un `client_uuid` déjà enregistré renvoie le mouvement existant, sans rien contrôler
     *   ni créer (c'est ce qui rend sûr un renvoi après coupure, ou un double clic).
     * - Règle 1 : un stockage qui dépasserait l'en-finitions de la pièce et de la taille est refusé.
     * - Règle 2 : une entrée qui fait dépasser le planifié est acceptée et renvoie une alerte.
     *
     * @throws StockageSuperieurEnFinitions règle 1
     * @throws InvalidArgumentException quantité non positive ou `client_uuid` qui n'est pas un UUID
     */
    public function enregistrer(
        Piece $piece,
        Taille $taille,
        TypeMouvement $type,
        int $quantite,
        string $clientUuid,
        User $auteur,
        ?CarbonInterface $saisiLe = null,
    ): ResultatMouvement {
        if (! in_array($type, TypeMouvement::deLAtelier(), true)) {
            throw new InvalidArgumentException('Une correction passe par corriger(), avec son motif.');
        }

        return $this->ecrire($piece, $taille, $quantite, $clientUuid, function () use ($piece, $taille, $type, $quantite, $clientUuid, $auteur, $saisiLe) {
            $cumuls = $this->cumuls($piece, $taille);

            if ($type === TypeMouvement::Stockage && $quantite > $cumuls->enFinitions()) {
                throw new StockageSuperieurEnFinitions($piece, $taille, $quantite, $cumuls->enFinitions());
            }

            $mouvement = Mouvement::create([
                'piece_id' => $piece->id,
                'taille_id' => $taille->id,
                'type' => $type,
                'quantite' => $quantite,
                'client_uuid' => $clientUuid,
                'auteur_id' => $auteur->id,
                'saisi_le' => $saisiLe ?? now(),
            ]);

            $alerte = $type === TypeMouvement::EntreeFinitions
                ? $this->alerteDepassement($piece, $taille, $cumuls->recu + $quantite)
                : null;

            return ResultatMouvement::nouveau($mouvement, $alerte);
        });
    }

    /**
     * Corrige un mouvement saisi par erreur (règle 7) : une écriture de plus, qui retire une quantité des
     * entrées en finitions ou des stockages. Retirer un stockage remet les pièces en finitions. Le journal
     * garde l'erreur, la correction et son motif. Une quantité oubliée, elle, s'ajoute par un mouvement
     * ordinaire : une correction ne fait que retirer.
     *
     * @param  TypeMouvement  $corrige  le cumul à diminuer : EntreeFinitions ou Stockage
     *
     * @throws CorrectionImpossible l'en-finitions ou le stock deviendrait négatif
     * @throws InvalidArgumentException motif vide, cumul inconnu, quantité non positive ou `client_uuid` invalide
     */
    public function corriger(
        Piece $piece,
        Taille $taille,
        TypeMouvement $corrige,
        int $quantite,
        string $motif,
        string $clientUuid,
        User $auteur,
    ): ResultatMouvement {
        $motif = trim($motif);

        if ($motif === '') {
            throw new InvalidArgumentException('Une correction demande un motif.');
        }
        if (! in_array($corrige, TypeMouvement::deLAtelier(), true)) {
            throw new InvalidArgumentException('Une correction porte sur une entrée en finitions ou sur un stockage.');
        }

        return $this->ecrire($piece, $taille, $quantite, $clientUuid, function () use ($piece, $taille, $corrige, $quantite, $motif, $clientUuid, $auteur) {
            $cumuls = $this->cumuls($piece, $taille);

            // Retirer une entrée diminue l'en-finitions ; retirer un stockage diminue le stock.
            $disponible = $corrige === TypeMouvement::Stockage ? $cumuls->stocke : $cumuls->enFinitions();
            if ($quantite > $disponible) {
                throw new CorrectionImpossible($piece, $taille, $corrige, $quantite, $disponible);
            }

            return ResultatMouvement::nouveau(Mouvement::create([
                'piece_id' => $piece->id,
                'taille_id' => $taille->id,
                'type' => TypeMouvement::Correction,
                'corrige' => $corrige,
                'motif' => $motif,
                'quantite' => $quantite,
                'client_uuid' => $clientUuid,
                'auteur_id' => $auteur->id,
                'saisi_le' => now(),
            ]));
        });
    }

    /**
     * Le chemin commun de toute écriture : contrôle de forme, rejeu d'un client_uuid connu, transaction et
     * verrou sur la paire (pièce, taille), puis $ecriture, qui contrôle et enregistre.
     *
     * @param  Closure(): ResultatMouvement  $ecriture
     */
    private function ecrire(Piece $piece, Taille $taille, int $quantite, string $clientUuid, Closure $ecriture): ResultatMouvement
    {
        if ($quantite <= 0) {
            throw new InvalidArgumentException("La quantité d'un mouvement doit être positive ({$quantite}).");
        }
        if (! Str::isUuid($clientUuid)) {
            throw new InvalidArgumentException("Le client_uuid doit être un UUID (« {$clientUuid} »).");
        }

        // Rejeu : avant tout contrôle, car un stockage déjà accepté serait refusé une seconde fois.
        if ($existant = Mouvement::where('client_uuid', $clientUuid)->first()) {
            return ResultatMouvement::rejoue($existant);
        }

        try {
            return DB::transaction(function () use ($piece, $taille, $clientUuid, $ecriture) {
                // Verrou sur la paire (pièce, taille), levé à la fin de la transaction. Deux saisies sur la même
                // paire passent l'une après l'autre : la seconde lit les cumuls que la première a laissés. Aucune
                // ligne ne représente la paire, d'où un verrou consultatif plutôt qu'un SELECT … FOR UPDATE.
                DB::selectOne('SELECT pg_advisory_xact_lock(?::int, ?::int)', [$piece->id, $taille->id]);

                // Une requête simultanée avec le même client_uuid a pu passer avant nous : le rejeu prime.
                if ($existant = Mouvement::where('client_uuid', $clientUuid)->first()) {
                    return ResultatMouvement::rejoue($existant);
                }

                return $ecriture();
            });
        } catch (UniqueConstraintViolationException) {
            // Le même client_uuid vient d'être enregistré par une requête simultanée : on renvoie son mouvement.
            return ResultatMouvement::rejoue(Mouvement::where('client_uuid', $clientUuid)->firstOrFail());
        }
    }

    /**
     * Les cumuls d'une pièce et d'une taille, calculés depuis le journal par une seule requête agrégée.
     */
    public function cumuls(Piece $piece, Taille $taille): CumulsDeLaCase
    {
        $ligne = DB::table('mouvements')
            ->where('piece_id', $piece->id)
            ->where('taille_id', $taille->id)
            ->selectRaw('COALESCE('.CumulsSql::RECU.', 0) AS recu, COALESCE('.CumulsSql::STOCKE.', 0) AS stocke')
            ->first();

        return new CumulsDeLaCase(recu: (int) $ligne->recu, stocke: (int) $ligne->stocke);
    }

    /** Une alerte quand le reçu cumulé dépasse le planifié de la case (ajustements compris). */
    private function alerteDepassement(Piece $piece, Taille $taille, int $recu): ?AlerteDepassementPlanifie
    {
        $planifie = $this->planification->planifie($piece, $taille);

        return $recu > $planifie
            ? new AlerteDepassementPlanifie(excedent: $recu - $planifie, planifie: $planifie, recu: $recu)
            : null;
    }
}
