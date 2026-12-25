<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Planification (domain.md, section 8). Contenu provisoire : la phase 6 le construit, en composant
 * mince qui lit LectureService et confie toute règle aux services de app/Domain.
 */
#[Layout('layouts.app')]
#[Title('Planification')]
class Planification extends Component
{
    public function render(): View
    {
        return view('livewire.planification');
    }
}
