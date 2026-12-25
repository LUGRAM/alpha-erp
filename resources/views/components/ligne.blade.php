{{--
    Ligne de liste : contenu à gauche (slot par défaut), complément à droite (slot « fin »).
    Sert aux alertes, aux derniers mouvements, à l'historique des ajustements…
    <x-ligne>Jupe bleu marine<x-slot:fin><x-etiquette variante="succes">+25</x-etiquette></x-slot:fin></x-ligne>
--}}
<div {{ $attributes->class('flex items-center justify-between gap-3 border-b border-bordure-legere py-2.5') }}>
    <div class="min-w-0">{{ $slot }}</div>
    @isset($fin)
        <div class="shrink-0 text-right">{{ $fin }}</div>
    @endisset
</div>
