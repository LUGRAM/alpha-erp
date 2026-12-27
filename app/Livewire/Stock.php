<?php

namespace App\Livewire;

use App\Domain\LectureService;
use App\Domain\LibellePiece;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran Stock (domain.md section 8) : stock par pièce (planifié, stocké, reste, couverture), puis par pièce
 * et par taille, couvertures les plus faibles et dernière entrée. Lecture seule : tout vient de LectureService, rien n'est calculé ici.
 */
#[Layout('layouts.app')]
#[Title('Stock')]
class Stock extends Component
{
    /** Le nombre de pièces du panneau « Couverture la plus faible », comme sur la maquette. */
    private const COUVERTURES_FAIBLES = 3;

    /** Afficher aussi les pièces sans planifié ni mouvement. */
    public bool $toutes = false;

    public function render(LectureService $lectures, LibellePiece $libelles): View
    {
        $lecture = $lectures->stock($this->toutes);

        $libellesParPiece = [];
        foreach ($lecture->bilan->lignes as $ligne) {
            $libellesParPiece[$ligne->piece->id] = $libelles->pour($ligne->piece);
        }
        if ($lecture->dernierStockage) {
            $libellesParPiece[$lecture->dernierStockage->piece_id] ??= $libelles->pour($lecture->dernierStockage->piece);
        }

        return view('livewire.stock', [
            'lecture' => $lecture,
            'libelles' => $libellesParPiece,
            'plusFaibles' => $lecture->bilan->couverturesLesPlusFaibles(self::COUVERTURES_FAIBLES),
        ]);
    }
}
