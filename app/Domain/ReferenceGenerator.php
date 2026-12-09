<?php

namespace App\Domain;

use App\Enums\CoteRobe;
use App\Enums\DetailCol;
use App\Enums\TypePiece;
use App\Models\Couleur;

/**
 * Dérive les références de pièces à partir des couleurs d'une base. Aucun accès base de
 * données : les règles de domain.md section 3, et rien d'autre.
 */
class ReferenceGenerator
{
    public function chemise(Couleur $couleurChemise, Couleur $couleurSecondaire, DetailCol $detailCol): string
    {
        return "CHE-{$couleurChemise->code}-{$detailCol->value}-{$couleurSecondaire->code}";
    }

    public function culotte(Couleur $couleurSecondaire, bool $avecBandes, ?Couleur $couleurChemise = null): string
    {
        if (! $avecBandes) {
            return "CUL-{$couleurSecondaire->code}";
        }

        return "CUL-{$couleurSecondaire->code}-BAN-{$couleurChemise->code}";
    }

    public function jupe(Couleur $couleurSecondaire): string
    {
        return "JUP-{$couleurSecondaire->code}";
    }

    public function robe(Couleur $couleurSecondaire, Couleur $couleurChemise, CoteRobe $cote): string
    {
        return "ROB-{$couleurSecondaire->code}-DET-{$couleurChemise->code}-{$cote->value}";
    }

    /**
     * Les cinq pièces dérivées d'une base, prêtes à être persistées (firstOrCreate côté appelant).
     *
     * @return list<array{reference: string, type: TypePiece, couleur_chemise_id: ?int, couleur_secondaire_id: ?int, detail: ?string, avec_bandes: bool}>
     */
    public function piecesPourBase(
        Couleur $couleurChemise,
        Couleur $couleurSecondaire,
        DetailCol $detailCol,
        bool $bandesCulotte,
    ): array {
        return [
            [
                'reference' => $this->chemise($couleurChemise, $couleurSecondaire, $detailCol),
                'type' => TypePiece::Chemise,
                'couleur_chemise_id' => $couleurChemise->id,
                'couleur_secondaire_id' => $couleurSecondaire->id,
                'detail' => $detailCol->value,
                'avec_bandes' => false,
            ],
            [
                'reference' => $this->culotte($couleurSecondaire, $bandesCulotte, $couleurChemise),
                'type' => TypePiece::Culotte,
                'couleur_chemise_id' => $bandesCulotte ? $couleurChemise->id : null,
                'couleur_secondaire_id' => $couleurSecondaire->id,
                'detail' => null,
                'avec_bandes' => $bandesCulotte,
            ],
            [
                'reference' => $this->jupe($couleurSecondaire),
                'type' => TypePiece::Jupe,
                'couleur_chemise_id' => null,
                'couleur_secondaire_id' => $couleurSecondaire->id,
                'detail' => null,
                'avec_bandes' => false,
            ],
            [
                'reference' => $this->robe($couleurSecondaire, $couleurChemise, CoteRobe::Devant),
                'type' => TypePiece::Robe,
                'couleur_chemise_id' => $couleurChemise->id,
                'couleur_secondaire_id' => $couleurSecondaire->id,
                'detail' => CoteRobe::Devant->value,
                'avec_bandes' => false,
            ],
            [
                'reference' => $this->robe($couleurSecondaire, $couleurChemise, CoteRobe::Derriere),
                'type' => TypePiece::Robe,
                'couleur_chemise_id' => $couleurChemise->id,
                'couleur_secondaire_id' => $couleurSecondaire->id,
                'detail' => CoteRobe::Derriere->value,
                'avec_bandes' => false,
            ],
        ];
    }
}
