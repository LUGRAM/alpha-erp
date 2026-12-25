<?php

namespace App\Livewire;

use App\Domain\LectureService;
use App\Domain\LibellePiece;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Tableau de bord (domain.md section 8) : stocké sur planifié, charge restante dont en finitions,
 * cadences, effectif, avancement par type de pièce et alertes. Lecture seule : tout vient de
 * LectureService::tableauDeBord(), rien n'est calculé ici.
 */
#[Layout('layouts.app')]
#[Title('Tableau de bord')]
class TableauDeBord extends Component
{
    /**
     * Les alertes de chaque sorte affichées au plus ; les suivantes sont comptées, avec un lien vers l'écran
     * qui les détaille. En début de saison, toutes les pièces sont sous le seuil de couverture.
     */
    public const ALERTES_AFFICHEES = 5;

    public function render(LectureService $lectures, LibellePiece $libelles): View
    {
        $tableau = $lectures->tableauDeBord();

        $libellesParPiece = [];
        foreach ([...$tableau->alertesCouverture, ...$tableau->depassements] as $alerte) {
            $libellesParPiece[$alerte->piece->id] ??= $libelles->pour($alerte->piece);
        }

        return view('livewire.tableau-de-bord', [
            'tableau' => $tableau,
            'libelles' => $libellesParPiece,
        ]);
    }
}
