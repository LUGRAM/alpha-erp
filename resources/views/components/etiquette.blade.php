{{--
    Étiquette (pastille de texte arrondie).
    Variantes : neutre (par défaut), alerte (couverture faible, dépassement), succes (en stock),
    danger (refus). Une variante inconnue est une erreur de programmation : elle lève une exception.
    <x-etiquette variante="alerte">22 %</x-etiquette>
--}}
@props(['variante' => 'neutre'])

@php
    $couleurs = match ($variante) {
        'neutre' => 'bg-piste text-encre-douce',
        'alerte' => 'bg-alerte-fond text-alerte-texte',
        'succes' => 'bg-succes-fond text-succes-texte',
        'danger' => 'bg-danger-fond text-danger-texte',
        default => throw new InvalidArgumentException("Variante d'étiquette inconnue : {$variante}"),
    };
@endphp

<span {{ $attributes->class(['inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs', $couleurs]) }}>{{ $slot }}</span>
