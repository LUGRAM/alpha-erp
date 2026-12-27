<?php

namespace App\Models;

use App\Domain\Planification\Coefficients;
use App\Enums\TypePiece;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Paramètres de l'application : une seule ligne (id 1, imposé par la base).
 * `coefficient_che`, `coefficient_cul`, `coefficient_jup`, `coefficient_rob` : le coefficient de production de
 * chaque type de pièce, au moins 1 (1 par défaut ; décision du propriétaire, 27 décembre 2026).
 * `date_limite_stock` : le jour où tout doit être stocké, dont dépend la cadence requise.
 * `date_rentree_classes` : affichée seulement, aucun calcul ne la lit.
 * `seuil_couverture_faible` : en pourcents, sous lequel le tableau de bord alerte (25 par défaut,
 * validé par le propriétaire le 18 décembre 2026 ; 0 supprime l'alerte).
 * `date_demarrage` : premier jour de production ; ce qui est saisi avant (l'inventaire de départ) compte
 * dans le stock mais pas dans la cadence de stockage. Vide : tout compte.
 */
#[Fillable([
    'coefficient_che', 'coefficient_cul', 'coefficient_jup', 'coefficient_rob',
    'date_limite_stock', 'date_rentree_classes', 'seuil_couverture_faible', 'date_demarrage',
])]
class Parametre extends Model
{
    public const ID = 1;

    public const COEFFICIENT_PAR_DEFAUT = '1.00';

    public const DATE_LIMITE_STOCK_PAR_DEFAUT = '2027-08-23';

    public const DATE_RENTREE_CLASSES_PAR_DEFAUT = '2027-09-01';

    public const SEUIL_COUVERTURE_FAIBLE_PAR_DEFAUT = 25;

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'date_limite_stock' => 'date',
            'date_rentree_classes' => 'date',
            'date_demarrage' => 'date',
            'coefficient_che' => 'decimal:2',
            'coefficient_cul' => 'decimal:2',
            'coefficient_jup' => 'decimal:2',
            'coefficient_rob' => 'decimal:2',
            'seuil_couverture_faible' => 'integer',
        ];
    }

    /** La colonne du coefficient d'un type de pièce : CHE => coefficient_che. */
    public static function colonneDuCoefficient(TypePiece $type): string
    {
        return 'coefficient_'.strtolower($type->value);
    }

    public function coefficients(): Coefficients
    {
        $centiemes = [];
        foreach (TypePiece::cases() as $type) {
            $centiemes[$type->value] = (int) round((float) $this->{self::colonneDuCoefficient($type)} * 100);
        }

        return new Coefficients($centiemes);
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
        $coefficients = [];
        foreach (TypePiece::cases() as $type) {
            $coefficients[self::colonneDuCoefficient($type)] = self::COEFFICIENT_PAR_DEFAUT;
        }

        return new static([
            ...$coefficients,
            'date_limite_stock' => self::DATE_LIMITE_STOCK_PAR_DEFAUT,
            'date_rentree_classes' => self::DATE_RENTREE_CLASSES_PAR_DEFAUT,
            'seuil_couverture_faible' => self::SEUIL_COUVERTURE_FAIBLE_PAR_DEFAUT,
        ]);
    }
}
