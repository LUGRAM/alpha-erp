<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Ecole;
use App\Models\User;

/**
 * Qui peut ajouter ou modifier une école ? Administrateur par défaut, en attendant le point ouvert 2 de
 * domain.md (section 7). Pour ouvrir le droit à d'autres rôles, ce fichier est le seul à changer.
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
