{{--
    Filtre des pièces sans planifié ni mouvement, masquées par défaut (Stock, Finitions). Le composant
    Livewire porte la propriété « toutes ». Rien ne s'affiche quand aucune pièce n'est masquée.
    <x-filtre-pieces :masquees="$lecture->bilan->masquees" :toutes="$toutes" />
--}}
@props(['masquees', 'toutes'])

@if ($toutes || $masquees > 0)
    <label class="mt-3 flex items-center gap-2 text-xs text-encre-discrete">
        <input type="checkbox" class="rounded border-bordure-champ text-accent focus:ring-accent" wire:model.live="toutes">
        Afficher aussi les pièces sans planifié ni mouvement{{ $toutes ? '' : ' ('.$masquees.')' }}
    </label>
@endif
