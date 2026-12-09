<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Point ouvert 2 de domain.md : qui peut ajuster la planification ? Administrateur seul en attendant
 * la décision du propriétaire. Pour ouvrir le droit à d'autres rôles, ce fichier est le seul à changer.
 */
class AjustementPolicy
{
    public function create(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
