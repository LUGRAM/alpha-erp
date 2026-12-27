<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/** Saisie des mouvements : administrateur et atelier ; corrections : administrateur seul (domain.md section 7). */
class MouvementPolicy
{
    public function create(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Atelier], true);
    }

    public function corriger(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
