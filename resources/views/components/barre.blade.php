{{--
    Barre de progression, en pourcentage (ramené entre 0 et 100).
    <x-barre :valeur="47" libelle="Couverture" />
--}}
@props(['valeur', 'libelle' => null])

@php
    $pourcentage = max(0, min(100, (float) $valeur));
@endphp

<div
    {{ $attributes->class('h-2 overflow-hidden rounded bg-piste') }}
    role="progressbar"
    aria-valuemin="0"
    aria-valuemax="100"
    aria-valuenow="{{ round($pourcentage) }}"
    @if ($libelle) aria-label="{{ $libelle }}" @endif
>
    <div class="h-full bg-accent" style="width: {{ $pourcentage }}%"></div>
</div>
