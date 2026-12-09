<?php

use App\Models\User;

test('un administrateur peut ouvrir une route réservée à l\'admin', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/ping')
        ->assertOk();
});

test('un utilisateur atelier ne peut pas ouvrir une route réservée à l\'admin', function () {
    $atelier = User::factory()->create();

    $this->actingAs($atelier)
        ->get('/admin/ping')
        ->assertForbidden();
});

test('un visiteur non authentifié est redirigé vers la connexion', function () {
    $this->get('/admin/ping')
        ->assertRedirect('/login');
});
