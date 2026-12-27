<?php

namespace App\Domain\Lectures;

use App\Enums\TypePiece;
use App\Models\Taille;

/**
 * Le bilan de toutes les pièces : planifié, reçu et stocké par pièce et par taille. Il liste les pièces
 * qui ont un planifié ou des mouvements. Tout est calculé depuis les journaux.
 */
final readonly class Bilan
{
    /**
     * @param  list<Taille>  $tailles  dans l'ordre des tailles (N0 à N5)
     * @param  list<LigneBilan>  $lignes  par type de pièce (chemises, culottes, jupes, robes), puis par référence
     * @param  int  $masquees  les pièces à planifié nul et sans mouvement, absentes des lignes
     */
    public function __construct(
        public array $tailles,
        public array $lignes,
        public int $masquees = 0,
    ) {}

    public function ligne(string $reference): ?LigneBilan
    {
        foreach ($this->lignes as $ligne) {
            if ($ligne->piece->reference === $reference) {
                return $ligne;
            }
        }

        return null;
    }

    /** @return array<string, BilanDeCase> le bilan de chaque taille, toutes pièces confondues */
    public function parTaille(): array
    {
        $bilans = [];

        foreach ($this->tailles as $taille) {
            $bilans[$taille->code] = BilanDeCase::vide();

            foreach ($this->lignes as $ligne) {
                $bilans[$taille->code] = $bilans[$taille->code]->plus($ligne->cases[$taille->code]);
            }
        }

        return $bilans;
    }

    public function total(): BilanDeCase
    {
        return array_reduce(
            $this->lignes,
            fn (BilanDeCase $somme, LigneBilan $ligne) => $somme->plus($ligne->total()),
            BilanDeCase::vide(),
        );
    }

    /** @return array<string, BilanDeCase> le bilan de chaque type de pièce (CHE, CUL, JUP, ROB), même à zéro */
    public function parType(): array
    {
        $bilans = [];

        foreach (TypePiece::cases() as $type) {
            $bilans[$type->value] = BilanDeCase::vide();
        }
        foreach ($this->lignes as $ligne) {
            $bilans[$ligne->piece->type->value] = $bilans[$ligne->piece->type->value]->plus($ligne->total());
        }

        return $bilans;
    }

    /**
     * Les cases dont le reçu dépasse le planifié, de la plus forte à la plus faible (à égalité, dans l'ordre du bilan).
     *
     * @return list<DepassementDePlanifie>
     */
    public function depassements(): array
    {
        $depassements = [];

        foreach ($this->lignes as $ligne) {
            foreach ($this->tailles as $taille) {
                $case = $ligne->cases[$taille->code];

                if ($case->excedent() > 0) {
                    $depassements[] = new DepassementDePlanifie($ligne->piece, $taille, $case->planifie, $case->recu, $case->excedent());
                }
            }
        }

        // usort est stable depuis PHP 8.0 : à excédent égal, l'ordre du bilan (type, référence, taille) reste.
        usort($depassements, fn (DepassementDePlanifie $a, DepassementDePlanifie $b) => $b->excedent <=> $a->excedent);

        return $depassements;
    }

    /**
     * Les pièces dont la couverture est la plus faible, de la plus faible à la moins faible. Une pièce sans
     * planifié n'a pas de couverture et n'y figure pas. À couverture égale, l'ordre du bilan est conservé.
     *
     * @return list<LigneBilan>
     */
    public function couverturesLesPlusFaibles(int $nombre): array
    {
        $candidates = array_values(array_filter($this->lignes, fn (LigneBilan $ligne) => $ligne->total()->couverture() !== null));

        // usort est stable depuis PHP 8.0 : à couverture égale, l'ordre d'origine (type, référence) reste.
        usort($candidates, fn (LigneBilan $a, LigneBilan $b) => $a->total()->couverture() <=> $b->total()->couverture());

        return array_slice($candidates, 0, $nombre);
    }
}
