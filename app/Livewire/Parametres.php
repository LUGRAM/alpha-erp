<?php

namespace App\Livewire;

use App\Domain\Exceptions\ParametresInvalides;
use App\Domain\ParametreService;
use App\Models\Parametre;
use App\Models\Taille;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * La page Paramètres (administrateur) : date de démarrage, date de rentrée, pièces par élève, seuil de
 * couverture faible et répartition par taille. Composant mince : il valide la forme de la saisie et confie l'enregistrement,
 * et ses règles, à ParametreService.
 *
 * Les propriétés ne sont pas typées : une saisie erronée (« 1.5 » pièce par élève) doit pouvoir y entrer
 * pour être refusée avec un message, au lieu de faire échouer Livewire avant la validation.
 */
#[Layout('layouts.app')]
#[Title('Paramètres')]
class Parametres extends Component
{
    /** @var string|null premier jour de production, au format AAAA-MM-JJ */
    public $dateDemarrage = null;

    /** @var string|null date de rentrée au format AAAA-MM-JJ */
    public $dateRentree = null;

    /** @var int|string */
    public $piecesParEleve = Parametre::PIECES_PAR_ELEVE_PAR_DEFAUT;

    /** @var int|string en pourcents */
    public $seuilCouvertureFaible = Parametre::SEUIL_COUVERTURE_FAIBLE_PAR_DEFAUT;

    /** @var array<string, string> code de taille (N0 à N5) => pourcentage */
    public $repartition = [];

    public function mount(): void
    {
        $this->authorize('update', Parametre::class);

        $this->charger();
    }

    public function enregistrer(ParametreService $parametres): void
    {
        $this->authorize('update', Parametre::class);

        $this->validate();

        try {
            $parametres->enregistrer(
                dateRentree: filled($this->dateRentree) ? CarbonImmutable::parse($this->dateRentree) : null,
                piecesParEleve: (int) $this->piecesParEleve,
                seuilCouvertureFaible: (int) $this->seuilCouvertureFaible,
                repartition: $this->repartition,
                dateDemarrage: filled($this->dateDemarrage) ? CarbonImmutable::parse($this->dateDemarrage) : null,
            );
        } catch (ParametresInvalides $refus) {
            $this->addError($refus->champ, $refus->getMessage());

            return;
        }

        $this->charger();
        $this->dispatch('parametres-enregistres');
    }

    /** Le total de la répartition saisie, pour l'afficher au fil de la saisie. */
    public function totalRepartition(): string
    {
        $total = array_sum(array_map(fn ($valeur) => is_numeric($valeur) ? (float) $valeur : 0.0, $this->repartition));

        return self::pourcentage($total);
    }

    public function render(): View
    {
        return view('livewire.parametres', [
            'tailles' => Taille::query()->orderBy('ordre')->get(),
        ]);
    }

    protected function rules(): array
    {
        return [
            'dateDemarrage' => ['nullable', 'date_format:Y-m-d'],
            'dateRentree' => ['nullable', 'date_format:Y-m-d'],
            'piecesParEleve' => ['required', 'integer', 'min:1'],
            'seuilCouvertureFaible' => ['required', 'integer', 'min:0', 'max:100'],
            'repartition' => ['required', 'array'],
            'repartition.*' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ];
    }

    protected function messages(): array
    {
        return [
            'dateDemarrage.date_format' => 'La date de démarrage doit être une date valide.',
            'dateRentree.date_format' => 'La date de rentrée doit être une date valide.',
            'piecesParEleve.required' => 'Indiquez le nombre de pièces par élève.',
            'piecesParEleve.integer' => 'Le nombre de pièces par élève est un nombre entier.',
            'piecesParEleve.min' => 'Il faut au moins une pièce par élève.',
            'seuilCouvertureFaible.required' => 'Indiquez le seuil de couverture faible.',
            'seuilCouvertureFaible.integer' => 'Le seuil de couverture faible est un pourcentage entier.',
            'seuilCouvertureFaible.min' => 'Le seuil de couverture faible est un pourcentage entre 0 et 100.',
            'seuilCouvertureFaible.max' => 'Le seuil de couverture faible est un pourcentage entre 0 et 100.',
            'repartition.*.required' => 'Indiquez un pourcentage pour chaque taille.',
            'repartition.*.numeric' => 'Chaque pourcentage est un nombre.',
            'repartition.*.min' => 'Chaque pourcentage est compris entre 0 et 100.',
            'repartition.*.max' => 'Chaque pourcentage est compris entre 0 et 100.',
            'repartition.*.decimal' => 'Deux décimales au plus.',
        ];
    }

    private function charger(): void
    {
        $parametre = Parametre::courant();

        $this->dateDemarrage = $parametre->date_demarrage?->toDateString();
        $this->dateRentree = $parametre->date_rentree?->toDateString();
        $this->piecesParEleve = $parametre->pieces_par_eleve;
        $this->seuilCouvertureFaible = $parametre->seuil_couverture_faible;
        $this->repartition = Taille::query()
            ->orderBy('ordre')
            ->pluck('repartition_defaut', 'code')
            ->map(fn ($valeur) => self::nombre((float) $valeur))
            ->all();
    }

    /** « 25 », « 12,5 » : sans décimales inutiles. */
    private static function pourcentage(float $valeur): string
    {
        return str_replace('.', ',', self::nombre($valeur)).' %';
    }

    /** « 25 », « 12.5 », « 16.67 » : la forme attendue par un champ numérique. */
    private static function nombre(float $valeur): string
    {
        return rtrim(rtrim(number_format($valeur, 2, '.', ''), '0'), '.');
    }
}
