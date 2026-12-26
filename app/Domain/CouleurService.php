<?php

namespace App\Domain;

use App\Domain\Exceptions\CouleurRefusee;
use App\Domain\Exceptions\TeinteAConfirmer;
use App\Models\Base;
use App\Models\Couleur;
use App\Models\Ecole;
use App\Models\Piece;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * La palette (domain.md section 2) : ajout, modification et suppression d'une couleur, par
 * l'administrateur seul (CouleurPolicy). Décision du propriétaire du 25 décembre 2026.
 *
 * Le code d'une couleur entre dans les références des pièces (CHE-AZU-COL-GRI) : une couleur utilisée
 * par une base ne change plus de code et ne se supprime pas. Son nom reste modifiable ; sa teinte aussi,
 * après confirmation, puisqu'elle change pour toutes les pièces et les écoles qui la portent (décision
 * du 26 décembre 2026). Un code ne reprend jamais un mot fixe des références (MotsDesReferences).
 */
class CouleurService
{
    public function creer(string $code, string $nom, string $hex): Couleur
    {
        [$code, $nom, $hex] = self::normaliser($code, $nom, $hex);
        $this->verifier($code, $nom, $hex);

        try {
            return Couleur::query()->create(['code' => $code, 'nom' => $nom, 'hex' => $hex]);
        } catch (UniqueConstraintViolationException $doublon) {
            // Deux ajouts simultanés : l'unicité en base tranche.
            throw self::doublon($doublon, $code, $nom);
        }
    }

    /**
     * @param  bool  $teinteConfirmee  la nouvelle teinte d'une couleur portée par des pièces a été confirmée ;
     *                                 sans cela, TeinteAConfirmer est levée et rien n'est écrit
     */
    public function modifier(Couleur $couleur, string $code, string $nom, string $hex, bool $teinteConfirmee = false): Couleur
    {
        [$code, $nom, $hex] = self::normaliser($code, $nom, $hex);

        try {
            return DB::transaction(function () use ($couleur, $code, $nom, $hex, $teinteConfirmee) {
                // Verrou sur la couleur : une base créée au même moment avec elle attend la fin de la
                // modification (clé étrangère), ou la modification attend la base, puis la voit.
                $couleur = Couleur::query()->lockForUpdate()->findOrFail($couleur->id);

                if ($code !== $couleur->code && $this->estUtilisee($couleur)) {
                    throw new CouleurRefusee('code', "Le code {$couleur->code} ne peut plus changer : la couleur {$couleur->nom} est "
                        .$this->usage($couleur).', et ce code est dans des références de pièces. Le nom reste modifiable, la teinte aussi après confirmation.');
                }

                $this->verifier($code, $nom, $hex, $couleur);

                if ($hex !== $couleur->hex && ! $teinteConfirmee && $this->estUtilisee($couleur)) {
                    throw $this->teinteAConfirmer($couleur, $hex);
                }

                $couleur->update(['code' => $code, 'nom' => $nom, 'hex' => $hex]);

                return $couleur;
            });
        } catch (UniqueConstraintViolationException $doublon) {
            throw self::doublon($doublon, $code, $nom);
        }
    }

    public function supprimer(Couleur $couleur): void
    {
        DB::transaction(function () use ($couleur) {
            $couleur = Couleur::query()->lockForUpdate()->findOrFail($couleur->id);

            if ($this->estUtilisee($couleur)) {
                throw new CouleurRefusee('couleur', "La couleur {$couleur->nom} ne peut pas être supprimée : elle est {$this->usage($couleur)}.");
            }

            $couleur->delete();
        });
    }

    /**
     * Les codes des bases qui utilisent cette couleur, pour la chemise ou pour le reste de la tenue.
     *
     * @return list<string>
     */
    public function basesQuiUtilisent(Couleur $couleur): array
    {
        return Base::query()
            ->where(fn ($requete) => $requete->where('couleur_chemise_id', $couleur->id)->orWhere('couleur_secondaire_id', $couleur->id))
            ->orderBy('id')
            ->get()
            ->map(fn (Base $base) => $base->code)
            ->all();
    }

    /** Une couleur est utilisée dès qu'une base ou une pièce la nomme : son code est alors dans des références. */
    public function estUtilisee(Couleur $couleur): bool
    {
        return $this->basesQuiUtilisent($couleur) !== []
            || Piece::query()
                ->where(fn ($requete) => $requete->where('couleur_chemise_id', $couleur->id)->orWhere('couleur_secondaire_id', $couleur->id))
                ->exists();
    }

    /**
     * Le code en majuscules, le nom sans espaces superflus, la teinte en « #RRGGBB » (le « # » peut manquer
     * à la saisie). strtoupper ne touche qu'aux lettres a à z : un « é » ou un « ı » reste tel quel, et la
     * vérification le refuse (décision du 26 décembre 2026 : après normalisation, A à Z seulement).
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private static function normaliser(string $code, string $nom, string $hex): array
    {
        $hex = strtoupper(trim($hex));

        return [
            strtoupper(trim($code)),
            (string) preg_replace('/\s+/u', ' ', trim($nom)),
            $hex !== '' && ! str_starts_with($hex, '#') ? '#'.$hex : $hex,
        ];
    }

    /** Les règles de la saisie, la couleur modifiée exclue des comparaisons d'unicité. */
    private function verifier(string $code, string $nom, string $hex, ?Couleur $couleur = null): void
    {
        $autres = fn () => Couleur::query()->when($couleur, fn ($requete) => $requete->whereKeyNot($couleur->id));

        if (! preg_match('/^[A-Z]{3}$/', $code)) {
            throw new CouleurRefusee('code', 'Le code fait 3 lettres de A à Z, sans accent, chiffre ni espace (par exemple VER).');
        }

        if (MotsDesReferences::estReserve($code)) {
            throw new CouleurRefusee('code', "Le code {$code} est réservé : ".implode(', ', MotsDesReferences::tous()).' sont les mots fixes des références des pièces.');
        }

        if ($homonyme = $autres()->where('code', $code)->first()) {
            throw new CouleurRefusee('code', "Le code {$code} est déjà celui de la couleur {$homonyme->nom}.");
        }

        if ($nom === '') {
            throw new CouleurRefusee('nom', 'Indiquez le nom de la couleur.');
        }

        if ($homonyme = $autres()->whereRaw('lower(nom) = lower(?)', [$nom])->first()) {
            throw new CouleurRefusee('nom', "Le nom {$nom} est déjà celui de la couleur {$homonyme->code}.");
        }

        if (! preg_match('/^#[0-9A-F]{6}$/', $hex)) {
            throw new CouleurRefusee('hex', 'La teinte est une couleur hexadécimale : # suivi de 6 chiffres ou lettres de A à F (par exemple #3A9AD9).');
        }
    }

    /**
     * Ce qui utilise la couleur : « utilisée par la base B1 », « utilisée par les bases B1, B4 », « utilisée
     * par des pièces » ; null si rien ne l'utilise.
     */
    public function usage(Couleur $couleur): ?string
    {
        $bases = $this->basesQuiUtilisent($couleur);

        return match (count($bases)) {
            0 => $this->estUtilisee($couleur) ? 'utilisée par des pièces' : null,
            1 => 'utilisée par la base '.$bases[0],
            default => 'utilisée par les bases '.implode(', ', $bases),
        };
    }

    /** « Nouvelle teinte pour Bleu azur : elle est portée par 7 pièces et 2 écoles. … » */
    private function teinteAConfirmer(Couleur $couleur, string $hex): TeinteAConfirmer
    {
        $portee = fn (Builder $requete) => $requete->where('couleur_chemise_id', $couleur->id)->orWhere('couleur_secondaire_id', $couleur->id);
        $pieces = Piece::query()->where($portee)->count();
        $ecoles = Ecole::query()->whereIn('base_id', Base::query()->where($portee)->select('id'))->count();

        $compte = fn (int $nombre, string $singulier, string $pluriel, string $aucun) => match ($nombre) {
            0 => $aucun,
            1 => "1 {$singulier}",
            default => "{$nombre} {$pluriel}",
        };

        return new TeinteAConfirmer($pieces, $ecoles, "Nouvelle teinte pour {$couleur->nom} ({$couleur->hex} → {$hex}) : elle est portée par "
            .$compte($pieces, 'pièce', 'pièces', 'aucune pièce').' et '.$compte($ecoles, 'école', 'écoles', 'aucune école')
            .'. Leurs pastilles changeront ; les références restent les mêmes.');
    }

    private static function doublon(UniqueConstraintViolationException $doublon, string $code, string $nom): CouleurRefusee
    {
        return str_contains($doublon->getMessage(), 'couleurs_nom_unique')
            ? new CouleurRefusee('nom', "Le nom {$nom} vient d'être donné à une autre couleur.")
            : new CouleurRefusee('code', "Le code {$code} vient d'être donné à une autre couleur.");
    }
}
