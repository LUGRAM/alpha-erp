<?php

namespace App\Models;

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
}
