{{--
    Pastille de couleur (palette, bases). Seule une couleur hexadécimale « #RRGGBB » est acceptée ;
    toute autre valeur donne une pastille vide, sans jamais entrer dans l'attribut style.
    <x-pastille couleur="#3A9AD9" nom="Bleu azur" />
--}}
@props(['couleur', 'nom' => null])

@php
    $hex = is_string($couleur) && preg_match('/^#[0-9A-Fa-f]{6}$/', $couleur) ? $couleur : null;
@endphp

<span
    {{ $attributes->class('inline-block h-3.5 w-3.5 rounded border border-bordure-champ align-middle') }}
    @if ($hex) style="background-color: {{ $hex }}" @endif
    @if ($nom) role="img" aria-label="{{ $nom }}" @else aria-hidden="true" @endif
></span>
