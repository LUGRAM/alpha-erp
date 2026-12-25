<?php

namespace App\Livewire;

use App\Models\Ecole;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Sous-page Fiche école, sous Écoles et effectifs (domain.md, section 8). Contenu provisoire : la
 * phase 6 la construit à partir de LectureService::ficheEcole().
 */
#[Layout('layouts.app')]
class FicheEcole extends Component
{
    public Ecole $ecole;

    public function render(): View
    {
        return view('livewire.fiche-ecole')->title($this->ecole->nom);
    }
}
