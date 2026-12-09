<?php

namespace App\Domain;

use App\Enums\DetailCol;
use App\Models\Base;
use App\Models\Couleur;
use App\Models\Piece;

/**
 * Crée une base et ses cinq pièces dérivées, en réutilisant celles qui existent déjà
 * (domain.md section 3).
 *
 * L'unicité en base tranche les créations simultanées. `createOrFirst` tente l'INSERT dans un
 * savepoint : en cas de violation d'unicité, seul le savepoint est annulé (indispensable sous
 * PostgreSQL, où une violation avorte sinon toute la transaction englobante) et la ligne déjà
 * écrite par l'autre requête est renvoyée.
 */
class BaseService
{
    public function __construct(private readonly ReferenceGenerator $references = new ReferenceGenerator())
    {
    }

    public function creer(array $data): Base
    {
        $detailCol = $data['detail_col'] instanceof DetailCol ? $data['detail_col'] : DetailCol::from($data['detail_col']);
        $bandesCulotte = (bool) ($data['bandes_culotte'] ?? false);

        $base = Base::createOrFirst([
            'couleur_chemise_id' => $data['couleur_chemise_id'],
            'couleur_secondaire_id' => $data['couleur_secondaire_id'],
            'detail_col' => $detailCol->value,
            'bandes_culotte' => $bandesCulotte,
        ]);

        $couleurChemise = Couleur::findOrFail($base->couleur_chemise_id);
        $couleurSecondaire = Couleur::findOrFail($base->couleur_secondaire_id);

        foreach ($this->references->piecesPourBase(
            $couleurChemise,
            $couleurSecondaire,
            $detailCol,
            $bandesCulotte,
        ) as $specification) {
            Piece::createOrFirst(
                ['reference' => $specification['reference']],
                $specification,
            );
        }

        return $base;
    }
}
