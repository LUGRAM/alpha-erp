<?php

namespace App\Domain;

use App\Enums\CoteRobe;
use App\Enums\DetailCol;
use App\Enums\TypePiece;

/**
 * Les mots fixes des références (domain.md section 3) : type de pièce (CHE, CUL, JUP, ROB), détail du
 * col (COL, CRA), bandes de la culotte (BAN), détail de la robe (DET) et son côté (DEV, DER).
 *
 * Une seule source : ReferenceGenerator écrit ces mots dans les références, CouleurService refuse
 * qu'une couleur prenne l'un d'eux pour code (CUL-COL-… serait illisible). Un mot ajouté ici, ou un cas
 * ajouté à l'une des énumérations, est donc réservé partout à la fois.
 */
final class MotsDesReferences
{
    /** Culotte à bandes : CUL-MAR-BAN-AZU. */
    public const BANDES = 'BAN';

    /** Petit détail de la robe, de la couleur de la chemise : ROB-GRI-DET-AZU-DEV. */
    public const DETAIL = 'DET';

    /**
     * Tous les mots fixes, dans l'ordre où une référence les rencontre.
     *
     * @return list<string>
     */
    public static function tous(): array
    {
        $valeurs = fn (array $cas) => array_map(fn ($un) => $un->value, $cas);

        return [
            ...$valeurs(TypePiece::cases()),
            ...$valeurs(DetailCol::cases()),
            self::BANDES,
            self::DETAIL,
            ...$valeurs(CoteRobe::cases()),
        ];
    }

    public static function estReserve(string $mot): bool
    {
        return in_array($mot, self::tous(), true);
    }
}
