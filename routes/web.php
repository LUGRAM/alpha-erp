<?php

use App\Livewire\Combinaisons;
use App\Livewire\Comptes;
use App\Livewire\Ecoles;
use App\Livewire\FicheEcole;
use App\Livewire\Finitions;
use App\Livewire\Parametres;
use App\Livewire\Planification;
use App\Livewire\Stock;
use App\Livewire\TableauDeBord;
use Illuminate\Support\Facades\Route;

// L'accueil est le tableau de bord ; un visiteur non connecté est renvoyé vers la connexion.
Route::redirect('/', '/tableau-de-bord');

// Un écran par entrée du menu (domain.md, section 8), ouvert à l'administrateur et à l'atelier.
// Le nom « dashboard » est celui qu'attendent les redirections de l'authentification (Breeze).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('tableau-de-bord', TableauDeBord::class)->name('dashboard');
    Route::get('combinaisons', Combinaisons::class)->name('combinaisons');
    Route::get('planification', Planification::class)->name('planification');
    Route::get('finitions', Finitions::class)->name('finitions');
    Route::get('stock', Stock::class)->name('stock');
    Route::get('ecoles', Ecoles::class)->name('ecoles');
    Route::get('ecoles/{ecole}', FicheEcole::class)->name('ecoles.fiche');
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

// Paramètres : dates de démarrage et de rentrée, pièces par élève, seuil de couverture faible, répartition par taille.
Route::get('parametres', Parametres::class)
    ->middleware(['auth', 'admin'])
    ->name('parametres');

// Comptes : l'administrateur les crée, change leur rôle ou leur mot de passe, les désactive.
Route::get('comptes', Comptes::class)
    ->middleware(['auth', 'admin'])
    ->name('comptes');

// Preuve du mécanisme de rôle avant les premiers écrans admin (phase 1).
Route::get('/admin/ping', fn () => 'pong')
    ->middleware(['auth', 'admin'])
    ->name('admin.ping');

require __DIR__.'/auth.php';
