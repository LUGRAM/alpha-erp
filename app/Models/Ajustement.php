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
 *
 * `planifie_avant` est le planifié de la case au moment de l'écriture : une trace historique pour
 * l'affichage « avant → après », que les calculs ne relisent jamais (domain.md section 5).
 */
#[Fillable(['piece_id', 'taille_id', 'delta', 'planifie_avant', 'motif', 'commentaire', 'auteur_id'])]
class Ajustement extends Model
{
    use AjoutSeul;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'delta' => 'integer',
            'planifie_avant' => 'integer',
            'motif' => MotifAjustement::class,
        ];
    }

    /** Le planifié juste après l'ajustement, pour l'affichage « avant → après » : une trace, pas un calcul. */
    public function planifieApres(): int
    {
        return $this->planifie_avant + $this->delta;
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
