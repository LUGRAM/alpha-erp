<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'ordre', 'repartition_defaut'])]
class Taille extends Model
{
    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'repartition_defaut' => 'decimal:2',
        ];
    }
}
