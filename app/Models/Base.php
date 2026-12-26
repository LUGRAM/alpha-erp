<?php

namespace App\Models;

use App\Domain\LibellePiece;
use App\Enums\DetailCol;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['couleur_chemise_id', 'couleur_secondaire_id', 'detail_col', 'bandes_culotte'])]
class Base extends Model
{
    protected function casts(): array
    {
        return [
            'detail_col' => DetailCol::class,
            'bandes_culotte' => 'boolean',
        ];
    }

    public function couleurChemise(): BelongsTo
    {
        return $this->belongsTo(Couleur::class, 'couleur_chemise_id');
    }

    public function couleurSecondaire(): BelongsTo
    {
        return $this->belongsTo(Couleur::class, 'couleur_secondaire_id');
    }

    protected function code(): Attribute
    {
        return Attribute::make(
            get: fn () => 'B'.$this->id,
        );
    }

    /**
     * La base en clair : « Bleu azur / gris », « Beige / marron, cravate », « Bleu azur / bleu marine,
     * bandes bleu azur ». Le col n'est pas dit (c'est le cas courant), la cravate et les bandes le sont.
     */
    public function libelle(): string
    {
        $chemise = $this->couleurChemise->nom;

        return $chemise.' / '.mb_strtolower($this->couleurSecondaire->nom)
            .($this->detail_col === DetailCol::Cravate ? ', cravate' : '')
            .($this->bandes_culotte ? ', bandes '.LibellePiece::accorder($chemise, feminin: true, pluriel: true) : '');
    }
}
