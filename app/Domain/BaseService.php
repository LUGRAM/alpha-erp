<?php

namespace App\Domain;

use App\Domain\Bases\ApercuDeBase;
use App\Domain\Bases\CreationDeBase;
use App\Domain\Bases\ReferenceDeBase;
use App\Enums\DetailCol;
use App\Models\Base;
use App\Models\Couleur;
use App\Models\Piece;
use Illuminate\Support\Facades\DB;

/**
 * Crée une base et ses cinq pièces dérivées, en réutilisant celles qui existent déjà
 * (domain.md section 3), et montre avant la création ce qu'elle produira (écran Combinaisons).
 *
 * L'unicité en base tranche les créations simultanées. `createOrFirst` tente l'INSERT dans un
 * savepoint : en cas de violation d'unicité, seul le savepoint est annulé (indispensable sous
 * PostgreSQL, où une violation avorte sinon toute la transaction englobante) et la ligne déjà
 * écrite par l'autre requête est renvoyée.
 */
class BaseService
{
    public function __construct(private readonly ReferenceGenerator $references = new ReferenceGenerator) {}

    /**
     * Crée la base, ou renvoie celle qui a déjà cette combinaison (wasRecentlyCreated vaut alors false).
     * Ses pièces sont créées ou réutilisées dans la même transaction : pas de base sans ses pièces.
     */
    public function creer(array $data): Base
    {
        return $this->creerAvecBilan($data)->base;
    }

    /** Comme creer(), en disant quelles références la base a créées et lesquelles elle réutilise. */
    public function creerAvecBilan(array $data): CreationDeBase
    {
        $detailCol = $data['detail_col'] instanceof DetailCol ? $data['detail_col'] : DetailCol::from($data['detail_col']);
        $combinaison = [
            'couleur_chemise_id' => $data['couleur_chemise_id'],
            'couleur_secondaire_id' => $data['couleur_secondaire_id'],
            'detail_col' => $detailCol->value,
            'bandes_culotte' => (bool) ($data['bandes_culotte'] ?? false),
        ];

        return DB::transaction(function () use ($combinaison, $detailCol) {
            // Chercher avant d'insérer : un INSERT refusé par l'unicité consomme quand même un numéro
            // de la séquence, et le code suivant sauterait (B9 après B4). createOrFirst ne sert plus
            // qu'à départager deux créations simultanées.
            $base = Base::where($combinaison)->first() ?? Base::createOrFirst($combinaison);

            $nouvelles = [];
            $reutilisees = [];

            foreach ($this->references->piecesPourBase(
                Couleur::findOrFail($base->couleur_chemise_id),
                Couleur::findOrFail($base->couleur_secondaire_id),
                $detailCol,
                $base->bandes_culotte,
            ) as $specification) {
                $piece = Piece::where('reference', $specification['reference'])->first()
                    ?? Piece::createOrFirst(['reference' => $specification['reference']], $specification);

                if ($piece->wasRecentlyCreated) {
                    $nouvelles[] = $piece->reference;
                } else {
                    $reutilisees[] = $piece->reference;
                }
            }

            return new CreationDeBase($base, $base->wasRecentlyCreated, $nouvelles, $reutilisees);
        });
    }

    /**
     * Ce que produirait cette combinaison, sans rien écrire : le code de la base (celui qui sera
     * attribué, ou celui de la base qui a déjà cette combinaison) et ses cinq références, chacune
     * « nouvelle » ou « existe déjà », avec les bases qui la produisent déjà.
     */
    public function apercu(Couleur $chemise, Couleur $secondaire, DetailCol $detailCol, bool $bandesCulotte): ApercuDeBase
    {
        $existante = Base::query()->where([
            'couleur_chemise_id' => $chemise->id,
            'couleur_secondaire_id' => $secondaire->id,
            'detail_col' => $detailCol->value,
            'bandes_culotte' => $bandesCulotte,
        ])->first();

        $specifications = $this->references->piecesPourBase($chemise, $secondaire, $detailCol, $bandesCulotte);
        $pieces = Piece::query()
            ->whereIn('reference', array_column($specifications, 'reference'))
            ->get()
            ->keyBy('reference');
        $basesParReference = $this->basesParReference();

        $references = array_map(
            fn (array $specification) => new ReferenceDeBase(
                // Une pièce qui n'existe pas encore est décrite sans être enregistrée (son libellé en a besoin).
                piece: $pieces[$specification['reference']] ?? new Piece($specification),
                existe: isset($pieces[$specification['reference']]),
                bases: $basesParReference[$specification['reference']] ?? [],
            ),
            $specifications,
        );

        return new ApercuDeBase($existante?->code ?? $this->prochainCode(), $existante, $references);
    }

    /**
     * Le code que recevra la prochaine base : le prochain numéro de la séquence des identifiants. C'est
     * une annonce ; si deux bases étaient créées en même temps, la confirmation donne le code réel.
     */
    public function prochainCode(): string
    {
        $sequence = DB::scalar("SELECT pg_get_serial_sequence('bases', 'id')");
        $etat = DB::selectOne("SELECT last_value, is_called FROM {$sequence}");

        return 'B'.($etat->is_called ? $etat->last_value + 1 : $etat->last_value);
    }

    /**
     * Pour chaque référence, les codes des bases qui la produisent (une pièce n'a pas de base : elle est
     * partagée par toutes celles dont les couleurs la dérivent).
     *
     * @return array<string, list<string>>
     */
    private function basesParReference(): array
    {
        $couleurs = Couleur::query()->get()->keyBy('id');
        $parReference = [];

        foreach (Base::query()->orderBy('id')->get() as $base) {
            foreach ($this->references->piecesPourBase(
                $couleurs[$base->couleur_chemise_id],
                $couleurs[$base->couleur_secondaire_id],
                $base->detail_col,
                $base->bandes_culotte,
            ) as $specification) {
                $parReference[$specification['reference']][] = $base->code;
            }
        }

        return $parReference;
    }
}
