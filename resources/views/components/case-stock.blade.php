{{--
    Case de la grille du stock : stocké / planifié, puis la couverture, signalée sous le seuil.
    <x-case-stock :bilan="$ligne->cases['N2']" :seuil="25" />
--}}
@props(['bilan', 'seuil'])

@php
    use Illuminate\Support\Number;

    $faible = $bilan->couvertureSousLe($seuil);
@endphp

<td {{ $attributes->class('num whitespace-nowrap') }}>
    {{ Number::format($bilan->stocke) }} / {{ Number::format($bilan->planifie) }}
    <span @class(['block text-xs font-normal', 'text-alerte-texte' => $faible, 'text-encre-discrete' => ! $faible])>{{ $bilan->planifie > 0 ? Number::percentage($bilan->couverturePourcent()) : '—' }}</span>
</td>
