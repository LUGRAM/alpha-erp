<?php

namespace App\Models;

use App\Enums\TenueFilles;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['nom', 'effectif_garcons', 'effectif_filles', 'base_id', 'tenue_filles'])]
class Ecole extends Model
{
    protected function casts(): array
    {
        return [
            'effectif_garcons' => 'integer',
            'effectif_filles' => 'integer',
            'tenue_filles' => TenueFilles::class,
        ];
    }

    public function base(): BelongsTo
    {
        return $this->belongsTo(Base::class);
    }

    /** Garçons et filles. */
    public function effectif(): int
    {
        return $this->effectif_garcons + $this->effectif_filles;
    }
}
