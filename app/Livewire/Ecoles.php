<?php

namespace App\Livewire;

use App\Models\Ecole;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Écoles et effectifs (domain.md, section 8). Contenu provisoire : la liste des écoles, qui
 * mène à leur fiche. La phase 6 le construit, en composant mince adossé aux services de app/Domain.
 */
#[Layout('layouts.app')]
#[Title('Écoles et effectifs')]
class Ecoles extends Component
{
    public function render(): View
    {
        return view('livewire.ecoles', [
            'ecoles' => Ecole::query()->orderBy('nom')->get(['id', 'nom']),
        ]);
    }
}
