{{--
    En-tête d'écran : titre, sous-titre, fil d'Ariane facultatif (slot « fil ») et actions à droite (slot par défaut).
    <x-entete-page titre="Stock" sous-titre="Pièces stockées pour la rentrée 2027-2028" />
--}}
@props(['titre', 'sousTitre' => null])

<div {{ $attributes->class('mb-6 flex items-start justify-between gap-3') }}>
    <div class="min-w-0">
        @isset($fil)
            <nav aria-label="Fil d'Ariane" class="mb-1.5 text-xs text-encre-discrete">{{ $fil }}</nav>
        @endisset
        <h1 class="text-[26px] font-semibold leading-tight">{{ $titre }}</h1>
        @if ($sousTitre)
            <p class="mt-1 text-encre-discrete">{{ $sousTitre }}</p>
        @endif
    </div>

    @if ($slot->isNotEmpty())
        <div class="flex shrink-0 items-center gap-2">{{ $slot }}</div>
    @endif
</div>
