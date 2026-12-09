<?php

namespace App\Models;

use App\Enums\TypePiece;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'reference',
    'type',
    'couleur_chemise_id',
    'couleur_secondaire_id',
    'detail',
    'avec_bandes',
])]
class Piece extends Model
{
    protected function casts(): array
    {
        return [
            'type' => TypePiece::class,
            'avec_bandes' => 'boolean',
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
}
