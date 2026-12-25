{{--
    Panneau (carte blanche) avec un titre facultatif : tableaux, formulaires, listes.
    <x-panneau titre="Par pièce"> … </x-panneau>
--}}
@props(['titre' => null])

<section {{ $attributes->class('rounded-xl border border-bordure bg-white p-5') }}>
    @if ($titre)
        <h2 class="mb-3.5 text-[15px] font-semibold">{{ $titre }}</h2>
    @endif
    {{ $slot }}
</section>
