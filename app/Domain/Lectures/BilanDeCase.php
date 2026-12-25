<?php

namespace App\Domain\Lectures;

/**
 * Planifié, reçu et stocké d'une case (une pièce et une taille), ou d'une somme de cases. Tout le reste
 * (en finitions, charge restante, couverture…) se calcule à partir de ces trois nombres (domain.md
 * section 5) : rien n'est stocké.
 */
final readonly class BilanDeCase
{
    public function __construct(
        public int $planifie,
        public int $recu,
        public int $stocke,
    ) {}

    public static function vide(): self
    {
        return new self(0, 0, 0);
    }

    public function plus(self $autre): self
    {
        return new self(
            $this->planifie + $autre->planifie,
            $this->recu + $autre->recu,
            $this->stocke + $autre->stocke,
        );
    }

    /** En finitions = reçu − stocké. */
    public function enFinitions(): int
    {
        return $this->recu - $this->stocke;
    }

    /** Charge restante = planifié − stocké. Négative en cas de sur-stockage : on ne la rabote pas. */
    public function chargeRestante(): int
    {
        return $this->planifie - $this->stocke;
    }

    /** Reste à recevoir = planifié − reçu. */
    public function resteARecevoir(): int
    {
        return $this->planifie - $this->recu;
    }

    /** Couverture = stocké ÷ planifié, qui peut dépasser 1 ; nulle de sens quand rien n'est planifié. */
    public function couverture(): ?float
    {
        return $this->planifie > 0 ? $this->stocke / $this->planifie : null;
    }

    /**
     * La couverture en pourcents entiers, arrondie vers le bas : 99,6 % s'affiche 99 %, jamais 100 % tant
     * que tout n'est pas stocké, et une couverture affichée 24 % est bien sous un seuil de 25 %. Nulle
     * quand rien n'est planifié.
     */
    public function couverturePourcent(): ?int
    {
        return $this->planifie > 0 ? intdiv(max(0, $this->stocke) * 100, $this->planifie) : null;
    }

    /**
     * La couverture est sous le seuil (en pourcents) : c'est une couverture faible. Comparé en entiers,
     * stocké × 100 < seuil × planifié, sans arrondi flottant. Faux quand rien n'est planifié.
     */
    public function couvertureSousLe(int $seuil): bool
    {
        return $this->planifie > 0 && $this->stocke * 100 < $seuil * $this->planifie;
    }

    /** Tout le planifié est stocké. Faux quand rien n'est planifié. */
    public function estComplete(): bool
    {
        return $this->planifie > 0 && $this->stocke >= $this->planifie;
    }

    /** Ce qui a été reçu au-dessus du planifié (0 sinon). */
    public function excedent(): int
    {
        return max(0, $this->recu - $this->planifie);
    }
}
