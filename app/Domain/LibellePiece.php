<?php

namespace App\Domain;

use App\Enums\CoteRobe;
use App\Enums\DetailCol;
use App\Enums\TypePiece;
use App\Models\Couleur;
use App\Models\Piece;

/**
 * Le nom d'une pièce en clair, tel que l'atelier le dit : « Chemise bleu azur, col gris », « Culotte
 * grise », « Robe grise, détails bleu azur, devant avec col ». Il se déduit des couleurs et du détail
 * de la pièce (domain.md section 3) ; la référence (CHE-AZU-COL-GRI) reste l'identifiant.
 *
 * Toutes les pièces sont féminines (chemise, culotte, jupe, robe) : la couleur s'accorde. Les noms
 * composés (« bleu azur ») et les noms de choses (« marron ») restent invariables.
 */
class LibellePiece
{
    /** Couleurs qui sont des noms de choses : invariables en genre et en nombre. */
    private const INVARIABLES = [
        'marron', 'orange', 'kaki', 'bordeaux', 'crème', 'turquoise', 'saumon', 'citron', 'cerise',
        'chocolat', 'prune', 'ocre', 'olive', 'moutarde', 'ivoire', 'émeraude', 'sable', 'caramel',
        'corail', 'indigo', 'fuchsia', 'lavande', 'framboise', 'acajou', 'argent', 'or', 'bronze',
    ];

    /** @var array<int, Couleur>|null toutes les couleurs, chargées une fois par instance */
    private ?array $couleurs = null;

    /**
     * @param  bool  $detaille  dire aussi ce que la règle ajoute sans saisie : un col (ou une cravate) d'une
     *                          autre couleur que la chemise amène des bandes de manches de cette couleur
     *                          (« Chemise bleu maya, col et bandes de manches gris », écran Combinaisons)
     */
    public function pour(Piece $piece, bool $detaille = false): string
    {
        $chemise = $this->nomDeCouleur($piece->couleur_chemise_id);
        $secondaire = $this->nomDeCouleur($piece->couleur_secondaire_id);
        $bandesDeManches = $detaille && $piece->couleur_chemise_id !== $piece->couleur_secondaire_id;

        return match ($piece->type) {
            TypePiece::Chemise => 'Chemise '.self::accorder($chemise, feminin: true).', '.match (true) {
                $piece->detail === DetailCol::Cravate->value && $bandesDeManches => 'cravate et bandes de manches '.self::accorder($secondaire, feminin: true, pluriel: true),
                $piece->detail === DetailCol::Cravate->value => 'cravate '.self::accorder($secondaire, feminin: true),
                $bandesDeManches => 'col et bandes de manches '.self::accorder($secondaire, pluriel: true),
                default => 'col '.self::accorder($secondaire),
            },
            TypePiece::Culotte => 'Culotte '.self::accorder($secondaire, feminin: true)
                .($piece->avec_bandes ? ', bandes '.self::accorder($chemise, feminin: true, pluriel: true) : ''),
            TypePiece::Jupe => 'Jupe '.self::accorder($secondaire, feminin: true),
            TypePiece::Robe => 'Robe '.self::accorder($secondaire, feminin: true)
                .', détails '.self::accorder($chemise, pluriel: true)
                .($piece->detail === CoteRobe::Derriere->value ? ', derrière sans col' : ', devant avec col'),
        };
    }

    /**
     * Accorde un nom de couleur (« Gris ») au nom qu'il qualifie : « grise », « gris », « grises ».
     */
    public static function accorder(string $couleur, bool $feminin = false, bool $pluriel = false): string
    {
        $mot = mb_strtolower(trim($couleur));

        if ($mot === '' || str_contains($mot, ' ') || str_contains($mot, '-') || in_array($mot, self::INVARIABLES, true)) {
            return $mot;
        }

        if ($feminin && ! str_ends_with($mot, 'e')) {
            $mot = match (true) {
                str_ends_with($mot, 'c') => $mot.'he',   // blanc → blanche
                str_ends_with($mot, 'et') => $mot.'te',  // violet → violette
                default => $mot.'e',                     // gris → grise, noir → noire, bleu → bleue
            };
        }

        if ($pluriel && ! str_ends_with($mot, 's') && ! str_ends_with($mot, 'x')) {
            $mot .= 's';
        }

        return $mot;
    }

    private function nomDeCouleur(?int $id): string
    {
        if ($id === null) {
            return '';
        }

        $this->couleurs ??= Couleur::query()->get()->keyBy('id')->all();

        return $this->couleurs[$id]->nom ?? '';
    }
}
