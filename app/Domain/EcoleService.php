<?php

namespace App\Domain;

use App\Domain\Exceptions\EcoleRefusee;
use App\Enums\TenueFilles;
use App\Models\Base;
use App\Models\Ecole;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Les écoles (domain.md section 2) : ajoutées par l'administrateur (EcolePolicy, point ouvert 2). Une
 * école n'a que des effectifs, une base et une tenue des filles ; ses pièces et leurs quantités se
 * calculent (PlanificationService), rien n'est écrit pour elles.
 */
class EcoleService
{
    public function creer(string $nom, int $garcons, int $filles, Base $base, TenueFilles $tenue): Ecole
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
        if ($homonyme = Ecole::query()->whereRaw('lower(nom) = lower(?)', [$nom])->first()) {
            throw new EcoleRefusee('nom', "L'école {$homonyme->nom} existe déjà.");
        }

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
}
