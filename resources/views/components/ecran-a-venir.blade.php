{{--
    Contenu provisoire d'un écran dont la phase 6 construira le contenu (domain.md, section 8).
    Le slot décrit ce que l'écran montrera.
--}}
<x-panneau titre="Écran en construction">
    <p class="text-encre-douce">{{ $slot }}</p>
    <p class="mt-3 text-xs text-encre-discrete">
        Cet écran sera construit à la phase 6, sur les données réelles des journaux.
    </p>
</x-panneau>
