<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Tableau de bord (domain.md, section 8). Contenu provisoire : la phase 6 le construit, en composant
 * mince qui lit LectureService et confie toute règle aux services de app/Domain.
 */
#[Layout('layouts.app')]
#[Title('Tableau de bord')]
class TableauDeBord extends Component
{
    public function render(): View
    {
        return view('livewire.tableau-de-bord');
    }
}
