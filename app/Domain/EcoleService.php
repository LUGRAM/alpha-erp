<?php

namespace App\Domain;

use App\Domain\Exceptions\EcoleRefusee;
use App\Enums\TenueFilles;
use App\Models\Base;
use App\Models\Ecole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Les écoles (domain.md section 2) : ajoutées et modifiées par l'administrateur (EcolePolicy, point
 * ouvert 2). Une école n'a que des effectifs, une base et une tenue des filles ; ses pièces et leurs
 * quantités se calculent (PlanificationService), rien n'est écrit pour elles : changer ses
 * effectifs, sa base ou sa tenue change aussitôt le planifié, sans toucher aux journaux.
 */
class EcoleService
{
    public function creer(string $nom, int $garcons, int $filles, Base $base, TenueFilles $tenue): Ecole
    {
        $nom = $this->verifier($nom, $garcons, $filles);

        try {
            return Ecole::query()->create([
                'nom' => $nom,
                'effectif_garcons' => $garcons,
                'effectif_filles' => $filles,
                'base_id' => $base->id,
                'tenue_filles' => $tenue,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Deux ajouts simultanés du même nom : l'index unique tranche.
            throw new EcoleRefusee('nom', "L'école {$nom} vient d'être ajoutée.");
        }
    }

    /**
     * Corrige le nom ou les effectifs d'une école, ou change sa base ou la tenue des filles (fiche école).
     * Les pièces déjà en finitions ou en stock y restent, les ajustements aussi : seul le planifié change.
     * Une demande qui ne change rien est refusée, ce qui rend un second envoi visible.
     */
    public function modifier(Ecole $ecole, string $nom, int $garcons, int $filles, Base $base, TenueFilles $tenue): Ecole
    {
        $nom = $this->verifier($nom, $garcons, $filles, $ecole);

        try {
            return DB::transaction(function () use ($ecole, $nom, $garcons, $filles, $base, $tenue) {
                // Verrou sur la ligne : deux modifications simultanées se suivent, la seconde voit la première.
                $actuelle = Ecole::query()->lockForUpdate()->findOrFail($ecole->id);

                $actuelle->fill([
                    'nom' => $nom,
                    'effectif_garcons' => $garcons,
                    'effectif_filles' => $filles,
                    'base_id' => $base->id,
                    'tenue_filles' => $tenue,
                ]);

                if (! $actuelle->isDirty()) {
                    throw new EcoleRefusee('modification', "Rien à modifier : {$nom} a déjà ces informations.");
                }

                $actuelle->save();

                return $actuelle->setRelation('base', $base);
            });
        } catch (UniqueConstraintViolationException) {
            throw new EcoleRefusee('nom', "L'école {$nom} vient d'être ajoutée.");
        }
    }

    /**
     * Les règles communes à l'ajout et à la modification ; rend le nom sans espaces superflus.
     *
     * @param  Ecole|null  $sauf  l'école modifiée, qui peut garder son nom
     */
    private function verifier(string $nom, int $garcons, int $filles, ?Ecole $sauf = null): string
    {
        $nom = (string) preg_replace('/\s+/u', ' ', trim($nom));

        if ($nom === '') {
            throw new EcoleRefusee('nom', 'Indiquez le nom de l\'école.');
        }

        if ($garcons < 0) {
            throw new EcoleRefusee('garcons', 'Le nombre de garçons ne peut pas être négatif.');
        }

        if ($filles < 0) {
            throw new EcoleRefusee('filles', 'Le nombre de filles ne peut pas être négatif.');
        }

        // Choix d'implémentation, facile à lever : une école sans élève ne consomme rien, c'est une erreur de saisie.
        if ($garcons + $filles === 0) {
            throw new EcoleRefusee('effectifs', 'Une école compte au moins un élève : indiquez ses garçons ou ses filles.');
        }

        // Deux écoles du même nom, à la casse près, seraient impossibles à distinguer dans les listes.
        $homonyme = Ecole::query()
            ->whereRaw('lower(nom) = lower(?)', [$nom])
            ->when($sauf, fn ($requete) => $requete->whereKeyNot($sauf->id))
            ->first();

        if ($homonyme) {
            throw new EcoleRefusee('nom', "L'école {$homonyme->nom} existe déjà.");
        }

        return $nom;
    }
}
