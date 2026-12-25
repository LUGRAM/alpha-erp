{{--
    Bouton principal (envoi de formulaire par défaut). Désactivé, il est grisé : les formulaires le
    désactivent pendant l'envoi (wire:loading.attr="disabled") pour éviter un double envoi.
    <x-bouton wire:loading.attr="disabled" wire:target="enregistrer">Enregistrer</x-bouton>
--}}
@props(['type' => 'submit'])

<button
    type="{{ $type }}"
    {{ $attributes->class('inline-flex h-11 items-center justify-center rounded-lg bg-accent px-5 text-sm font-semibold text-white hover:bg-accent-sombre focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60') }}
>{{ $slot }}</button>
