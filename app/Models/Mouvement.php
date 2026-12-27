<?php

namespace App\Models;

use App\Enums\TypeMouvement;
use App\Models\Concerns\AjoutSeul;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Écriture du journal des mouvements : une entrée en finitions, un stockage ou une correction, pour une
 * pièce et une taille. Une correction porte ce qu'elle `corrige` et son `motif`. Journal en ajout seul, donc pas de date de modification. Les écritures passent par
 * MouvementService, qui porte les règles (contrôle du stockage, alerte, idempotence).
 */
#[Fillable(['piece_id', 'taille_id', 'type', 'quantite', 'client_uuid', 'auteur_id', 'saisi_le', 'corrige', 'motif'])]
class Mouvement extends Model
{
    use AjoutSeul;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'type' => TypeMouvement::class,
            'corrige' => TypeMouvement::class,
            'quantite' => 'integer',
            'saisi_le' => 'datetime',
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
