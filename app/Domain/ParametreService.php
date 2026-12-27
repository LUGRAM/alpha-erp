<?php

namespace App\Domain;

use App\Domain\Exceptions\ParametresInvalides;
use App\Enums\TypePiece;
use App\Models\Parametre;
use App\Models\Taille;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Les paramètres de l'application (domain.md section 2) et la répartition par taille, modifiable dans les
 * paramètres. Toute modification passe par ici : l'écran ne fait que valider la forme
 * de la saisie.
 */
class ParametreService
{
    /** La répartition par taille doit totaliser exactement 100 %, comptés en centièmes de pourcent. */
    private const CENT_POUR_CENT = 10_000;

    /** Le plus grand coefficient que la base peut enregistrer (deux chiffres, deux décimales). */
    public const COEFFICIENT_MAXIMUM = 99.99;

    /**
     * Enregistre tout d'un coup : si un paramètre est refusé, rien n'est enregistré.
     *
     * @param  CarbonInterface|null  $dateLimiteStock  sert à la cadence requise ; null : pas de cadence requise
     * @param  CarbonInterface|null  $dateRentreeClasses  affichée seulement
     * @param  array<string, int|float|string>  $coefficients  type de pièce (CHE, CUL, JUP, ROB) => coefficient de production, deux décimales au plus
     * @param  array<string, int|float|string>  $repartition  code de taille (N0 à N5) => pourcentage, deux décimales au plus
     * @param  CarbonInterface|null  $dateDemarrage  premier jour de production ; null : pas de date, tout compte dans la cadence
     *
     * @throws ParametresInvalides
     */
    public function enregistrer(
        ?CarbonInterface $dateLimiteStock,
        ?CarbonInterface $dateRentreeClasses,
        array $coefficients,
        int $seuilCouvertureFaible,
        array $repartition,
        ?CarbonInterface $dateDemarrage = null,
    ): Parametre {
        if ($dateDemarrage && $dateLimiteStock && $dateDemarrage->copy()->startOfDay() >= $dateLimiteStock->copy()->startOfDay()) {
            throw new ParametresInvalides('dateDemarrage', 'La date de démarrage doit précéder la date limite de stock.');
        }
        $colonnes = $this->colonnesDesCoefficients($coefficients);
        if ($seuilCouvertureFaible < 0 || $seuilCouvertureFaible > 100) {
            throw new ParametresInvalides('seuilCouvertureFaible', 'Le seuil de couverture faible est un pourcentage entre 0 et 100.');
        }

        $tailles = Taille::query()->orderBy('ordre')->get();
        $centiemes = $this->repartitionEnCentiemes($tailles->pluck('code')->all(), $repartition);

        return DB::transaction(function () use ($tailles, $centiemes, $dateLimiteStock, $dateRentreeClasses, $colonnes, $seuilCouvertureFaible, $dateDemarrage) {
            foreach ($tailles as $taille) {
                $valeur = $centiemes[$taille->code];
                $taille->update(['repartition_defaut' => sprintf('%d.%02d', intdiv($valeur, 100), $valeur % 100)]);
            }

            return Parametre::enregistrer([
                ...$colonnes,
                'date_limite_stock' => $dateLimiteStock?->toDateString(),
                'date_rentree_classes' => $dateRentreeClasses?->toDateString(),
                'date_demarrage' => $dateDemarrage?->toDateString(),
                'seuil_couverture_faible' => $seuilCouvertureFaible,
            ]);
        });
    }

    /**
     * Vérifie les coefficients de production (un par type de pièce, au moins 1, deux décimales au plus) et
     * les range par colonne.
     *
     * @param  array<string, int|float|string>  $coefficients
     * @return array<string, string>
     */
    private function colonnesDesCoefficients(array $coefficients): array
    {
        $colonnes = [];
        foreach (TypePiece::cases() as $type) {
            $valeur = $coefficients[$type->value] ?? null;

            if (! is_numeric($valeur) || $valeur < 1 || $valeur > self::COEFFICIENT_MAXIMUM || round((float) $valeur, 2) !== (float) $valeur) {
                throw new ParametresInvalides(
                    "coefficients.{$type->value}",
                    'Le coefficient de production est un nombre de 1 à 99,99, avec deux décimales au plus.',
                );
            }

            $colonnes[Parametre::colonneDuCoefficient($type)] = number_format((float) $valeur, 2, '.', '');
        }

        return $colonnes;
    }

    /**
     * Vérifie la répartition (une valeur pour chaque taille, chacune entre 0 et 100 %, total exactement 100 %)
     * et la convertit en centièmes de pourcent, pour compter en entiers.
     *
     * @param  list<string>  $codes
     * @param  array<string, int|float|string>  $repartition
     * @return array<string, int>
     */
    private function repartitionEnCentiemes(array $codes, array $repartition): array
    {
        $donnes = array_keys($repartition);
        sort($donnes);
        $attendus = $codes;
        sort($attendus);

        if ($donnes !== $attendus) {
            throw new ParametresInvalides('repartition', 'La répartition doit donner un pourcentage pour chaque taille, de '.implode(', ', $codes).'.');
        }

        $centiemes = [];
        foreach ($codes as $code) {
            $valeur = $repartition[$code];

            if (! is_numeric($valeur) || $valeur < 0 || $valeur > 100) {
                throw new ParametresInvalides('repartition', "Le pourcentage de la taille {$code} doit être compris entre 0 et 100.");
            }

            $centiemes[$code] = (int) round(((float) $valeur) * 100);
        }

        $total = array_sum($centiemes);
        if ($total !== self::CENT_POUR_CENT) {
            $affiche = rtrim(rtrim(number_format($total / 100, 2, ',', ' '), '0'), ',');

            throw new ParametresInvalides('repartition', "Les pourcentages de répartition doivent totaliser 100 % (actuellement {$affiche} %).");
        }

        return $centiemes;
    }
}
