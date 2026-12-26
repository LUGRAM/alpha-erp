<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Qui peut créer une base de couleurs ? Administrateur par défaut, en attendant le point ouvert 2 de
 * domain.md (section 7). Pour ouvrir le droit à d'autres rôles, ce fichier est le seul à changer.
 */
class BasePolicy
{
    public function create(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
