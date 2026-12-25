<?php

namespace App\Livewire;

use App\Domain\CompteService;
use App\Domain\Exceptions\CompteRefuse;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Page Comptes (administrateur) : créer un compte, changer son rôle ou son mot de passe, le
 * désactiver ou le réactiver. Composant mince : les règles (adresse unique, dernier administrateur,
 * pas d'action sur son propre compte) vivent dans CompteService.
 */
#[Layout('layouts.app')]
#[Title('Comptes')]
class Comptes extends Component
{
    // Création
    public string $nom = '';

    public string $email = '';

    public string $role = 'atelier';

    public string $motDePasse = '';

    // Nouveau mot de passe
    /** @var int|string|null */
    public $compteAReinitialiser = null;

    public string $nouveauMotDePasse = '';

    /** Message de confirmation de la dernière action. */
    public ?string $retour = null;

    /** Incrémenté après un refus de changement de rôle, pour que la liste reprenne le rôle réel. */
    public int $version = 0;

    public function mount(): void
    {
        $this->authorize('gerer', User::class);
    }

    public function creer(CompteService $comptes): void
    {
        $this->authorize('gerer', User::class);
        $this->retour = null;

        $this->validate([
            'nom' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)],
            'motDePasse' => ['required', 'string'],
        ], attributes: ['nom' => 'nom', 'email' => 'adresse e-mail', 'role' => 'rôle', 'motDePasse' => 'mot de passe']);

        try {
            $compte = $comptes->creer($this->nom, $this->email, Role::from($this->role), $this->motDePasse);
        } catch (CompteRefuse $refus) {
            $this->addError($refus->champ, $refus->getMessage());

            return;
        }

        $this->reset('nom', 'email', 'role', 'motDePasse');
        $this->retour = "Compte créé : {$compte->name}.";
    }

    public function changerRole(int $id, string $role, CompteService $comptes): void
    {
        $this->authorize('gerer', User::class);
        $this->retour = null;

        $compte = User::query()->findOrFail($id);
        $nouveauRole = Role::tryFrom($role) ?? abort(422);

        try {
            $comptes->changerRole($compte, $nouveauRole, auth()->user());
        } catch (CompteRefuse $refus) {
            $this->addError("compte.{$id}", $refus->getMessage());
            $this->version++;

            return;
        }

        $this->retour = "{$compte->name} : rôle {$nouveauRole->libelle()}.";
    }

    public function desactiver(int $id, CompteService $comptes): void
    {
        $this->authorize('gerer', User::class);
        $this->retour = null;

        $compte = User::query()->findOrFail($id);

        try {
            $comptes->desactiver($compte, auth()->user());
        } catch (CompteRefuse $refus) {
            $this->addError("compte.{$id}", $refus->getMessage());

            return;
        }

        $this->retour = "Compte désactivé : {$compte->name}. Ses saisies restent dans les journaux.";
    }

    public function reactiver(int $id, CompteService $comptes): void
    {
        $this->authorize('gerer', User::class);
        $this->retour = null;

        $compte = User::query()->findOrFail($id);
        $comptes->reactiver($compte);

        $this->retour = "Compte réactivé : {$compte->name}.";
    }

    public function reinitialiser(CompteService $comptes): void
    {
        $this->authorize('gerer', User::class);
        $this->retour = null;

        $this->validate([
            'compteAReinitialiser' => ['required', 'integer', 'exists:users,id'],
            'nouveauMotDePasse' => ['required', 'string'],
        ], [
            'compteAReinitialiser.required' => 'Choisissez le compte.',
        ], ['nouveauMotDePasse' => 'nouveau mot de passe']);

        $compte = User::query()->findOrFail((int) $this->compteAReinitialiser);

        try {
            $comptes->reinitialiserMotDePasse($compte, $this->nouveauMotDePasse);
        } catch (CompteRefuse $refus) {
            $this->addError('nouveauMotDePasse', $refus->getMessage());

            return;
        }

        $this->reset('compteAReinitialiser', 'nouveauMotDePasse');
        $this->retour = "Nouveau mot de passe enregistré pour {$compte->name}.";
    }

    public function render(): View
    {
        return view('livewire.comptes', [
            'comptes' => User::query()->orderByDesc('actif')->orderBy('name')->get(),
            'roles' => Role::cases(),
        ]);
    }
}
