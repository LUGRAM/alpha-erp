<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/** Les paramètres (date de rentrée, pièces par élève, seuil, répartition par taille) : administrateur seul. */
class ParametrePolicy
{
    public function update(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
