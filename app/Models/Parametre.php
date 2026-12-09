<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Paramètres de l'application : une seule ligne (id 1, imposé par la base).
 * `pieces_par_eleve` : point ouvert 5 de domain.md, 1 par défaut.
 * `date_rentree` : point ouvert 3, à fournir par le propriétaire.
 */
#[Fillable(['date_rentree', 'pieces_par_eleve'])]
class Parametre extends Model
{
    public const ID = 1;

    public const PIECES_PAR_ELEVE_PAR_DEFAUT = 1;

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'date_rentree' => 'date',
            'pieces_par_eleve' => 'integer',
        ];
    }

    /** Les paramètres enregistrés, ou les valeurs par défaut tant que rien ne l'est (sans rien écrire). */
    public static function courant(): static
    {
        return static::query()->find(self::ID)
            ?? new static(['pieces_par_eleve' => self::PIECES_PAR_ELEVE_PAR_DEFAUT]);
    }

    /** Met à jour la ligne unique de paramètres, en la créant au besoin. */
    public static function enregistrer(array $valeurs): static
    {
        $parametre = static::query()->find(self::ID)
            ?? (new static(['pieces_par_eleve' => self::PIECES_PAR_ELEVE_PAR_DEFAUT]))->forceFill(['id' => self::ID]);

        $parametre->fill($valeurs)->save();

        return $parametre;
    }
}
