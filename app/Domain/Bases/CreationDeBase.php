<?php

namespace App\Domain\Bases;

use App\Models\Base;

/**
 * Le résultat d'une création de base : la base, si elle vient d'être créée (false : la combinaison
 * existait déjà, rien n'a été écrit), et ses références nouvelles ou réutilisées.
 */
final class CreationDeBase
{
    /**
     * @param  list<string>  $nouvelles  références créées par cette base
     * @param  list<string>  $reutilisees  références qui existaient déjà
     */
    public function __construct(
        public readonly Base $base,
        public readonly bool $creee,
        public readonly array $nouvelles,
        public readonly array $reutilisees,
    ) {}
}
