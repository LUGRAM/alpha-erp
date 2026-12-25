{{--
    Tableau des écrans : en-tête (slot « entete », cellules <th>), lignes (slot par défaut, des <tr>)
    et ligne de total en gras (slot « total », cellules <td>). Les colonnes de chiffres portent la classe « num ».

    <x-tableau legende="Stock par pièce">
        <x-slot:entete><th>Pièce</th><th class="num">Planifié</th></x-slot:entete>
        <tr><td>Culotte grise</td><td class="num">520</td></tr>
        <x-slot:total><td>Total</td><td class="num">4 535</td></x-slot:total>
    </x-tableau>
--}}
@props(['legende' => null])

<div class="overflow-x-auto">
    <table {{ $attributes->class('tableau') }}>
        @if ($legende)
            <caption class="sr-only">{{ $legende }}</caption>
        @endif
        @isset($entete)
            <thead>
                <tr>{{ $entete }}</tr>
            </thead>
        @endisset
        <tbody>
            {{ $slot }}
        </tbody>
        @isset($total)
            <tfoot>
                <tr>{{ $total }}</tr>
            </tfoot>
        @endisset
    </table>
</div>
