<?php

namespace App\Models;

use App\Enums\MotifAjustement;
use App\Models\Concerns\AjoutSeul;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Écriture du journal des ajustements : une variation signée du planifié d'une pièce et d'une
 * taille. Journal en ajout seul, donc pas de date de modification.
 */
#[Fillable(['piece_id', 'taille_id', 'delta', 'motif', 'commentaire', 'auteur_id'])]
class Ajustement extends Model
{
    use AjoutSeul;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'delta' => 'integer',
            'motif' => MotifAjustement::class,
        ];
    }

    public function piece(): BelongsTo
    {
        return $this->belongsTo(Piece::class);
    }

    public function taille(): BelongsTo
    {
        return $this->belongsTo(Taille::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}
