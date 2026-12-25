{{--
    Champ de formulaire : libellé, contrôle (slot, avec la classe « champ »), aide et message d'erreur.
    Sans marge : le conteneur espace les champs (space-y-…).
    « erreur » est la clé de validation ; par défaut, l'identifiant du champ.

    <x-champ pour="quantite" libelle="Quantité" aide="Nombre de pièces.">
        <input id="quantite" type="text" inputmode="numeric" class="champ" wire:model="quantite">
    </x-champ>
--}}
@props(['pour', 'libelle', 'aide' => null, 'erreur' => null])

<div {{ $attributes }}>
    <label for="{{ $pour }}" class="libelle">{{ $libelle }}</label>
    {{ $slot }}
    @if ($aide)
        <p class="mt-1 text-xs text-encre-discrete">{{ $aide }}</p>
    @endif
    @error($erreur ?? $pour)
        <p class="mt-1 text-xs text-danger-texte">{{ $message }}</p>
    @enderror
</div>
