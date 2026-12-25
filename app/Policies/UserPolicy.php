<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/** Les comptes : seul l'administrateur les crée, change leur rôle, leur mot de passe ou les désactive. */
class UserPolicy
{
    public function gerer(User $user): bool
    {
        return $user->role === Role::Admin && $user->actif;
    }
}
