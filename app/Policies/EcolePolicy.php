<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Ecole;
use App\Models\User;

/**
 * Qui peut ajouter ou modifier une école ? L'administrateur seul (domain.md section 7, décision du propriétaire du 27 décembre 2026).
 */
class EcolePolicy
{
    public function create(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    /** Changer le nom, les effectifs, la base ou la tenue des filles, depuis la fiche de l'école. */
    public function update(User $user, Ecole $ecole): bool
    {
        return $user->role === Role::Admin;
    }
}
