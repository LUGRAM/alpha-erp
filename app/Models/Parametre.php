<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Paramètres de l'application : une seule ligne (id 1, imposé par la base).
 * `pieces_par_eleve` : point ouvert 5 de domain.md, 1 par défaut.
 * `date_rentree` : point ouvert 3, à fournir par le propriétaire.
 * `seuil_couverture_faible` : en pourcents, sous lequel le tableau de bord alerte (25 par défaut,
 * valeur de départ à confirmer avec le propriétaire ; 0 supprime l'alerte).
 * `date_demarrage` : premier jour de production ; ce qui est saisi avant (l'inventaire de départ) compte
 * dans le stock mais pas dans la cadence de stockage. Vide : tout compte.
 */
#[Fillable(['date_rentree', 'pieces_par_eleve', 'seuil_couverture_faible', 'date_demarrage'])]
class Parametre extends Model
{
    public const ID = 1;

    public const PIECES_PAR_ELEVE_PAR_DEFAUT = 1;

    public const SEUIL_COUVERTURE_FAIBLE_PAR_DEFAUT = 25;

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'date_rentree' => 'date',
            'date_demarrage' => 'date',
            'pieces_par_eleve' => 'integer',
            'seuil_couverture_faible' => 'integer',
        ];
    }

    /** Les paramètres enregistrés, ou les valeurs par défaut tant que rien ne l'est (sans rien écrire). */
    public static function courant(): static
    {
        return static::query()->find(self::ID) ?? static::parDefaut();
    }

    /** Met à jour la ligne unique de paramètres, en la créant au besoin. */
    public static function enregistrer(array $valeurs): static
    {
        $parametre = static::query()->find(self::ID) ?? static::parDefaut()->forceFill(['id' => self::ID]);

        $parametre->fill($valeurs)->save();

        return $parametre;
    }

    private static function parDefaut(): static
    {
        return new static([
            'pieces_par_eleve' => self::PIECES_PAR_ELEVE_PAR_DEFAUT,
            'seuil_couverture_faible' => self::SEUIL_COUVERTURE_FAIBLE_PAR_DEFAUT,
        ]);
    }
}
