<?php

use App\Livewire\Parametres;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

// Paramètres : date de rentrée, pièces par élève, seuil de couverture faible, répartition par taille.
Route::get('parametres', Parametres::class)
    ->middleware(['auth', 'admin'])
    ->name('parametres');

// Preuve du mécanisme de rôle avant les premiers écrans admin (phase 1).
Route::get('/admin/ping', fn () => 'pong')
    ->middleware(['auth', 'admin'])
    ->name('admin.ping');

require __DIR__.'/auth.php';
