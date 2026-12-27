<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Qui peut ajuster la planification ? L'administrateur seul (domain.md section 7, décision du propriétaire du 27 décembre 2026).
 */
class AjustementPolicy
{
    public function create(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
