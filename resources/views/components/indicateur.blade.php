{{--
    Carte indicateur : libellé, grande valeur, barre de progression et note facultatives.
    Un entier est formaté dans la langue de l'application (« 2 140 ») ; une chaîne s'affiche telle quelle (« 47 % »).
    <x-indicateur libelle="Pièces stockées" :valeur="2140" :progression="47" note="sur 4 535 prévues" />
--}}
@props(['libelle', 'valeur', 'note' => null, 'progression' => null])

<div {{ $attributes->class('rounded-xl border border-bordure bg-white p-5') }}>
    <p class="mb-1.5 text-xs text-encre-discrete">{{ $libelle }}</p>
    <p class="text-[28px] font-semibold leading-tight tabular-nums">
        {{ is_int($valeur) ? \Illuminate\Support\Number::format($valeur) : $valeur }}
    </p>
    @if (! is_null($progression))
        <x-barre :valeur="$progression" :libelle="$libelle" class="mt-1.5" />
    @endif
    @if ($note)
        <p class="mt-2 text-xs text-encre-discrete">{{ $note }}</p>
    @endif
</div>
