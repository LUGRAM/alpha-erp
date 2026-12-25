<?php

use App\Domain\CompteService;
use App\Domain\Exceptions\CompteRefuse;
use App\Enums\Role;
use App\Livewire\Comptes;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Livewire\Volt\Volt;

/*
 * L'administrateur gère les comptes : pas d'inscription libre, pas de suppression. Un compte se
 * désactive, et il reste toujours un administrateur actif.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->admin()->create(['name' => 'Admin', 'email' => 'admin@exemple.test']);
    $this->atelier = User::factory()->create(['name' => 'Atelier', 'email' => 'atelier@exemple.test']);
    $this->comptes = app(CompteService::class);
});

// --- Service --------------------------------------------------------------------------------------

it('crée un compte actif, adresse en minuscules et mot de passe chiffré', function () {
    $compte = $this->comptes->creer('  Couturière 3 ', ' Poste3@Exemple.TEST ', Role::Atelier, 'motdepasse');

    expect($compte->name)->toBe('Couturière 3')
        ->and($compte->email)->toBe('poste3@exemple.test')
        ->and($compte->role)->toBe(Role::Atelier)
        ->and($compte->actif)->toBeTrue()
        ->and(Hash::check('motdepasse', $compte->password))->toBeTrue();
});

it('refuse une adresse déjà prise, quelle que soit la casse', function () {
    expect(fn () => $this->comptes->creer('Autre', 'ATELIER@exemple.test', Role::Atelier, 'motdepasse'))
        ->toThrow(CompteRefuse::class, 'déjà celle d\'un autre compte');
});

it('refuse un mot de passe de moins de 8 caractères', function () {
    expect(fn () => $this->comptes->creer('Court', 'court@exemple.test', Role::Atelier, '1234567'))
        ->toThrow(CompteRefuse::class, 'au moins 8 caractères');

    expect(fn () => $this->comptes->reinitialiserMotDePasse($this->atelier, 'court'))
        ->toThrow(CompteRefuse::class, 'au moins 8 caractères');
});

it('change un mot de passe et invalide le « rester connecté »', function () {
    $jeton = $this->atelier->remember_token;

    $this->comptes->reinitialiserMotDePasse($this->atelier, 'nouveau-secret');

    $this->atelier->refresh();
    expect(Hash::check('nouveau-secret', $this->atelier->password))->toBeTrue()
        ->and($this->atelier->remember_token)->not->toBe($jeton);
});

it('change un rôle, dans les deux sens', function () {
    $this->comptes->changerRole($this->atelier, Role::Admin, $this->admin);
    expect($this->atelier->fresh()->role)->toBe(Role::Admin);

    $this->comptes->changerRole($this->atelier, Role::Atelier, $this->admin);
    expect($this->atelier->fresh()->role)->toBe(Role::Atelier);
});

it('interdit à l\'administrateur de se retirer son rôle ou de se désactiver', function () {
    expect(fn () => $this->comptes->changerRole($this->admin, Role::Atelier, $this->admin))
        ->toThrow(CompteRefuse::class, 'votre propre rôle');

    expect(fn () => $this->comptes->desactiver($this->admin, $this->admin))
        ->toThrow(CompteRefuse::class, 'votre propre compte');

    expect($this->admin->fresh())->role->toBe(Role::Admin)->actif->toBeTrue();
});

it('garde toujours un administrateur actif', function () {
    $second = User::factory()->admin()->create();

    // Le second administrateur se retire, puis tente de retirer le premier : refusé.
    $this->comptes->desactiver($this->admin, $second);
    expect($this->admin->fresh()->actif)->toBeFalse();

    $troisieme = User::factory()->admin()->inactif()->create();
    expect(fn () => $this->comptes->changerRole($second, Role::Atelier, $troisieme))
        ->toThrow(CompteRefuse::class, 'au moins un administrateur actif');
});

it('désactive sans supprimer, et réactive', function () {
    $this->comptes->desactiver($this->atelier, $this->admin);
    expect($this->atelier->fresh()->actif)->toBeFalse();
    $this->assertDatabaseHas('users', ['id' => $this->atelier->id]);

    $this->comptes->reactiver($this->atelier);
    expect($this->atelier->fresh()->actif)->toBeTrue();
});

// --- Connexion et session -------------------------------------------------------------------------

it('refuse la connexion d\'un compte désactivé, avec le message d\'un mauvais mot de passe', function () {
    $this->atelier->update(['actif' => false]);

    Volt::test('pages.auth.login')
        ->set('form.email', 'atelier@exemple.test')
        ->set('form.password', 'password')
        ->call('login')
        ->assertHasErrors('form.email')
        ->assertNoRedirect();

    $this->assertGuest();
});

it('déconnecte un compte désactivé pendant sa session', function () {
    $this->actingAs($this->atelier)->get('/stock')->assertOk();

    $this->atelier->update(['actif' => false]);

    $this->get('/stock')->assertRedirect('/login');
    $this->assertGuest();
});

it('n\'offre plus d\'inscription libre', function () {
    $this->get('/register')->assertNotFound();
    $this->get('/login')->assertDontSee('register');
});

// --- Page Comptes ---------------------------------------------------------------------------------

it('réserve la page Comptes à l\'administrateur', function () {
    $this->actingAs($this->admin)->get('/comptes')->assertOk()->assertSee('Créer un compte');
    $this->actingAs($this->atelier)->get('/comptes')->assertForbidden();
    Livewire::actingAs($this->atelier)->test(Comptes::class)->assertForbidden();

    $this->actingAs($this->admin)->get('/stock')->assertSee('href="'.route('comptes').'"', false);
    $this->actingAs($this->atelier)->get('/stock')->assertDontSee(route('comptes'));
});

it('crée un compte depuis la page', function () {
    Livewire::actingAs($this->admin)->test(Comptes::class)
        ->set('nom', 'Poste 4')
        ->set('email', 'poste4@exemple.test')
        ->set('role', 'atelier')
        ->set('motDePasse', 'motdepasse')
        ->call('creer')
        ->assertHasNoErrors()
        ->assertSet('nom', '')
        ->assertSet('motDePasse', '')
        ->assertSee('Compte créé : Poste 4.');

    expect(User::where('email', 'poste4@exemple.test')->first())->role->toBe(Role::Atelier);
});

it('montre sous le bon champ le refus du service', function () {
    Livewire::actingAs($this->admin)->test(Comptes::class)
        ->set('nom', 'Doublon')
        ->set('email', 'atelier@exemple.test')
        ->set('motDePasse', 'motdepasse')
        ->call('creer')
        ->assertHasErrors(['email'])
        ->set('email', 'nouveau@exemple.test')
        ->set('motDePasse', 'court')
        ->call('creer')
        ->assertHasErrors(['motDePasse']);

    expect(User::count())->toBe(2);
});

it('change un rôle et désactive depuis la page', function () {
    $id = $this->atelier->id;

    Livewire::actingAs($this->admin)->test(Comptes::class)
        ->call('changerRole', $id, 'admin')
        ->assertHasNoErrors()
        ->call('desactiver', $id)
        ->assertHasNoErrors()
        ->assertSee('Compte désactivé : Atelier.');

    expect($this->atelier->fresh())->role->toBe(Role::Admin)->actif->toBeFalse();

    Livewire::actingAs($this->admin)->test(Comptes::class)
        ->call('reactiver', $id)
        ->assertSee('Compte réactivé : Atelier.');

    expect($this->atelier->fresh()->actif)->toBeTrue();
});

it('affiche sur la ligne du compte le refus de retirer son propre rôle', function () {
    Livewire::actingAs($this->admin)->test(Comptes::class)
        ->call('changerRole', $this->admin->id, 'atelier')
        ->assertHasErrors(["compte.{$this->admin->id}"])
        ->assertSet('version', 1);

    expect($this->admin->fresh()->role)->toBe(Role::Admin);
});

it('donne un nouveau mot de passe depuis la page', function () {
    Livewire::actingAs($this->admin)->test(Comptes::class)
        ->set('compteAReinitialiser', $this->atelier->id)
        ->set('nouveauMotDePasse', 'nouveau-secret')
        ->call('reinitialiser')
        ->assertHasNoErrors()
        ->assertSee('Nouveau mot de passe enregistré pour Atelier.');

    expect(Hash::check('nouveau-secret', $this->atelier->fresh()->password))->toBeTrue();
});
