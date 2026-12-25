<?php

namespace App\Domain;

use App\Domain\Exceptions\CompteRefuse;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Les comptes de l'application, gérés par l'administrateur seul (pas d'inscription libre).
 *
 * Un compte ne se supprime pas : il se désactive, et les journaux gardent leur auteur. Il reste
 * toujours au moins un administrateur actif, et un administrateur ne peut ni se désactiver ni se
 * retirer son propre rôle : l'application ne doit jamais se retrouver sans personne pour la gérer.
 */
class CompteService
{
    public const LONGUEUR_MINIMALE_MOT_DE_PASSE = 8;

    public function creer(string $nom, string $email, Role $role, string $motDePasse): User
    {
        $nom = trim($nom);
        $email = Str::lower(trim($email));

        if ($nom === '') {
            throw new CompteRefuse('nom', 'Indiquez le nom du compte.');
        }
        $this->exigerMotDePasseValable($motDePasse);

        if (User::query()->where('email', $email)->exists()) {
            throw new CompteRefuse('email', 'Cette adresse est déjà celle d\'un autre compte.');
        }

        try {
            return User::query()->create([
                'name' => $nom,
                'email' => $email,
                'role' => $role,
                'password' => $motDePasse,
                'actif' => true,
                'email_verified_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Deux créations simultanées avec la même adresse : la contrainte d'unicité tranche.
            throw new CompteRefuse('email', 'Cette adresse est déjà celle d\'un autre compte.');
        }
    }

    public function changerRole(User $compte, Role $role, User $administrateur): void
    {
        if ($compte->role === $role) {
            return;
        }

        if ($compte->is($administrateur)) {
            throw new CompteRefuse('role', 'Vous ne pouvez pas retirer votre propre rôle d\'administrateur.');
        }

        DB::transaction(function () use ($compte, $role) {
            if ($compte->role === Role::Admin && $compte->actif) {
                $this->exigerUnAutreAdministrateurActif($compte, 'role');
            }

            $compte->update(['role' => $role]);
        });
    }

    public function reinitialiserMotDePasse(User $compte, string $motDePasse): void
    {
        $this->exigerMotDePasseValable($motDePasse);

        // Un nouveau jeton « rester connecté » invalide les connexions mémorisées avec l'ancien mot de passe.
        $compte->forceFill(['password' => $motDePasse, 'remember_token' => Str::random(60)])->save();
    }

    public function desactiver(User $compte, User $administrateur): void
    {
        if (! $compte->actif) {
            return;
        }

        if ($compte->is($administrateur)) {
            throw new CompteRefuse('actif', 'Vous ne pouvez pas désactiver votre propre compte.');
        }

        DB::transaction(function () use ($compte) {
            if ($compte->role === Role::Admin) {
                $this->exigerUnAutreAdministrateurActif($compte, 'actif');
            }

            $compte->forceFill(['actif' => false, 'remember_token' => Str::random(60)])->save();
        });
    }

    public function reactiver(User $compte): void
    {
        $compte->update(['actif' => true]);
    }

    private function exigerMotDePasseValable(string $motDePasse): void
    {
        if (mb_strlen($motDePasse) < self::LONGUEUR_MINIMALE_MOT_DE_PASSE) {
            throw new CompteRefuse(
                'motDePasse',
                'Le mot de passe doit contenir au moins '.self::LONGUEUR_MINIMALE_MOT_DE_PASSE.' caractères.',
            );
        }
    }

    /**
     * Refuse si $compte est le dernier administrateur actif. Les lignes des administrateurs actifs
     * sont verrouillées : deux retraits simultanés ne peuvent pas laisser l'application sans administrateur.
     */
    private function exigerUnAutreAdministrateurActif(User $compte, string $champ): void
    {
        $administrateurs = User::query()
            ->where('role', Role::Admin)
            ->where('actif', true)
            ->lockForUpdate()
            ->pluck('id');

        if ($administrateurs->reject(fn (int $id) => $id === $compte->id)->isEmpty()) {
            throw new CompteRefuse($champ, 'Il faut garder au moins un administrateur actif.');
        }
    }
}
