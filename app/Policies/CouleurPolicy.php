<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Couleur;
use App\Models\User;

/**
 * La palette est gérée par l'administrateur seul (domain.md sections 2 et 7) : ajout, modification et
 * suppression d'une couleur. Les règles sur le code et l'usage vivent dans CouleurService.
 */
class CouleurPolicy
{
    public function create(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    public function update(User $user, Couleur $couleur): bool
    {
        return $user->role === Role::Admin;
    }

    public function delete(User $user, Couleur $couleur): bool
    {
        return $user->role === Role::Admin;
    }
}
