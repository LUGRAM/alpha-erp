<?php

use App\Models\Ecole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

/*
 * Phase 5 : layout des maquettes, une route par écran, menu selon le rôle, état hors ligne.
 * Les écrans eux-mêmes viennent à la phase 6.
 */

beforeEach(function () {
    // Le rendu ne dépend pas d'un build des assets (public/build) ni du serveur Vite (public/hot).
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
});

/** Les six entrées du menu des maquettes, dans leur ordre : libellé => chemin. */
function entreesDuMenu(): array
{
    return [
        'Tableau de bord' => '/tableau-de-bord',
        'Combinaisons' => '/combinaisons',
        'Planification' => '/planification',
        'Finitions' => '/finitions',
        'Stock' => '/stock',
        'Écoles et effectifs' => '/ecoles',
    ];
}

/** Vrai si le lien vers $url porte aria-current="page" (entrée active du menu). */
function lienActif(string $html, string $url): bool
{
    return (bool) preg_match('#<a\s[^>]*href="'.preg_quote(url($url), '#').'"[^>]*aria-current="page"#', $html);
}

// --- Routes ----------------------------------------------------------------------------------------

it('ouvre chaque écran directement, pour l\'administrateur et pour l\'atelier', function (string $role) {
    foreach (entreesDuMenu() as $titre => $chemin) {
        $this->actingAs($this->{$role})
            ->get($chemin)
            ->assertOk()
            ->assertSee('<h1 class="text-[26px] font-semibold leading-tight">'.e($titre).'</h1>', false)
            ->assertSee('<title>'.e($titre).' · Alpha ERP</title>', false);
    }
})->with(['admin', 'atelier']);

it('ouvre la fiche d\'une école, avec le chemin de retour vers la liste', function () {
    $ecole = Ecole::query()->orderBy('nom')->firstOrFail();

    $this->actingAs($this->atelier)
        ->get("/ecoles/{$ecole->id}")
        ->assertOk()
        ->assertSee('<title>'.e($ecole->nom).' · Alpha ERP</title>', false)
        ->assertSee('aria-label="Fil d\'Ariane"', false)
        ->assertSee('href="'.route('ecoles').'"', false);
});

it('mène de la liste des écoles à chaque fiche', function () {
    $response = $this->actingAs($this->atelier)->get('/ecoles')->assertOk();

    Ecole::all()->each(fn (Ecole $ecole) => $response->assertSee(route('ecoles.fiche', $ecole)));
});

it('répond 404 pour une école inconnue', function () {
    $this->actingAs($this->atelier)->get('/ecoles/999999')->assertNotFound();
});

it('renvoie un visiteur vers la connexion, quel que soit l\'écran', function () {
    foreach ([...array_values(entreesDuMenu()), '/ecoles/1', '/parametres', '/profile'] as $chemin) {
        $this->get($chemin)->assertRedirect('/login');
    }
});

it('fait du tableau de bord la page d\'arrivée après la connexion', function () {
    expect(route('dashboard', absolute: false))->toBe('/tableau-de-bord');
});

// --- Menu ------------------------------------------------------------------------------------------

it('montre les six entrées du menu dans l\'ordre des maquettes', function () {
    $this->actingAs($this->atelier)
        ->get('/stock')
        ->assertSeeInOrder(array_keys(entreesDuMenu()));
});

it('réserve Paramètres à l\'administrateur', function () {
    $this->actingAs($this->admin)->get('/tableau-de-bord')
        ->assertSee('href="'.route('parametres').'"', false);

    $this->actingAs($this->atelier)->get('/tableau-de-bord')
        ->assertDontSee(route('parametres'))
        ->assertDontSee('Paramètres');

    $this->actingAs($this->atelier)->get('/parametres')->assertForbidden();
});

it('surligne l\'entrée de l\'écran affiché, et elle seule', function () {
    foreach (entreesDuMenu() as $chemin) {
        $html = $this->actingAs($this->atelier)->get($chemin)->getContent();

        expect(lienActif($html, $chemin))->toBeTrue("{$chemin} n'est pas l'entrée active");
        expect(substr_count($html, 'aria-current="page"'))->toBe(1);
    }
});

it('garde Écoles et effectifs actif sur une fiche d\'école', function () {
    $ecole = Ecole::query()->firstOrFail();
    $html = $this->actingAs($this->atelier)->get("/ecoles/{$ecole->id}")->getContent();

    expect(lienActif($html, '/ecoles'))->toBeTrue();
});

it('surligne Paramètres sur la page Paramètres', function () {
    $html = $this->actingAs($this->admin)->get('/parametres')->getContent();

    expect(lienActif($html, '/parametres'))->toBeTrue();
});

it('nomme l\'utilisateur connecté et son rôle', function () {
    $this->actingAs($this->admin)->get('/stock')
        ->assertSee($this->admin->name)
        ->assertSee('Administrateur');

    $this->actingAs($this->atelier)->get('/stock')
        ->assertSee($this->atelier->name)
        ->assertDontSee('Administrateur');
});

// --- Hors ligne et légèreté ------------------------------------------------------------------------

it('prévoit le bandeau hors ligne sur chaque écran', function () {
    foreach (entreesDuMenu() as $chemin) {
        $this->actingAs($this->atelier)
            ->get($chemin)
            ->assertSee('wire:offline', false)
            ->assertSee('Hors ligne');
    }
});

it('ne charge rien depuis un service externe', function () {
    foreach ([...array_values(entreesDuMenu()), '/parametres'] as $chemin) {
        $html = $this->actingAs($this->admin)->get($chemin)->getContent();

        expect($html)
            ->not->toContain('fonts.bunny.net')
            ->not->toContain('fonts.googleapis.com')
            ->not->toMatch('#<(script|link)[^>]+(src|href)="https?://(?!localhost)#');
    }
});

it('parle français', function () {
    $this->actingAs($this->atelier)->get('/stock')
        ->assertSee('<html lang="fr">', false)
        ->assertSee('Se déconnecter');
});

it('présente la connexion en français, sans service externe', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('<html lang="fr">', false)
        ->assertSee('Se connecter')
        ->assertSee('Mot de passe')
        ->assertDontSee('fonts.bunny.net');
});
