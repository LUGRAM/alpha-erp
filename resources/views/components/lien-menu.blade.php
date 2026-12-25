{{-- Entrée du menu latéral ; l'entrée de la page affichée est surlignée et porte aria-current. --}}
@props(['actif' => false])

<a
    {{ $attributes->class([
        'block rounded-lg px-3 py-2.5',
        'bg-accent-clair font-semibold text-accent' => $actif,
        'text-encre-douce hover:bg-fond' => ! $actif,
    ]) }}
    @if ($actif) aria-current="page" @endif
    wire:navigate
>{{ $slot }}</a>
