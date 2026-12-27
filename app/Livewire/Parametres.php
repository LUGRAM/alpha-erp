<?php

namespace App\Livewire;

use App\Domain\Exceptions\ParametresInvalides;
use App\Domain\ParametreService;
use App\Enums\TypePiece;
use App\Models\Parametre;
use App\Models\Taille;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * La page Paramètres (administrateur) : dates, coefficients de production, seuil de couverture faible et
 * répartition par taille. Composant mince : il valide la forme de la saisie et confie l'enregistrement,
 * et ses règles, à ParametreService.
 *
 * Les propriétés ne sont pas typées : une saisie erronée (« abc » pour un coefficient) doit pouvoir y entrer
 * pour être refusée avec un message, au lieu de faire échouer Livewire avant la validation.
 */
#[Layout('layouts.app')]
#[Title('Paramètres')]
class Parametres extends Component
{
    /** @var string|null premier jour de production, au format AAAA-MM-JJ */
    public $dateDemarrage = null;

    /** @var string|null date limite de stock, au format AAAA-MM-JJ */
    public $dateLimiteStock = null;

    /** @var string|null rentrée des classes, au format AAAA-MM-JJ */
    public $dateRentreeClasses = null;

    /** @var array<string, string> type de pièce (CHE, CUL, JUP, ROB) => coefficient de production */
    public $coefficients = [];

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
                dateLimiteStock: filled($this->dateLimiteStock) ? CarbonImmutable::parse($this->dateLimiteStock) : null,
                dateRentreeClasses: filled($this->dateRentreeClasses) ? CarbonImmutable::parse($this->dateRentreeClasses) : null,
                coefficients: $this->coefficients,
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
            'types' => TypePiece::cases(),
            'tailles' => Taille::query()->orderBy('ordre')->get(),
        ]);
    }

    protected function rules(): array
    {
        return [
            'dateDemarrage' => ['nullable', 'date_format:Y-m-d'],
            'dateLimiteStock' => ['nullable', 'date_format:Y-m-d'],
            'dateRentreeClasses' => ['nullable', 'date_format:Y-m-d'],
            'coefficients' => ['required', 'array'],
            'coefficients.*' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:'.ParametreService::COEFFICIENT_MAXIMUM],
            'seuilCouvertureFaible' => ['required', 'integer', 'min:0', 'max:100'],
            'repartition' => ['required', 'array'],
            'repartition.*' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ];
    }

    protected function messages(): array
    {
        return [
            'dateDemarrage.date_format' => 'La date de démarrage doit être une date valide.',
            'dateLimiteStock.date_format' => 'La date limite de stock doit être une date valide.',
            'dateRentreeClasses.date_format' => 'La rentrée des classes doit être une date valide.',
            'coefficients.*.required' => 'Indiquez le coefficient.',
            'coefficients.*.numeric' => 'Le coefficient est un nombre.',
            'coefficients.*.decimal' => 'Deux décimales au plus.',
            'coefficients.*.min' => 'Le coefficient est au moins 1.',
            'coefficients.*.max' => 'Le coefficient ne dépasse pas 99,99.',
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
        $this->dateLimiteStock = $parametre->date_limite_stock?->toDateString();
        $this->dateRentreeClasses = $parametre->date_rentree_classes?->toDateString();
        foreach (TypePiece::cases() as $type) {
            // « 1.0 », « 1.5 », « 1.25 » : toujours au moins une décimale, pour montrer qu'on peut en saisir.
            $this->coefficients[$type->value] = preg_replace('/0$/', '', $parametre->{Parametre::colonneDuCoefficient($type)});
        }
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
