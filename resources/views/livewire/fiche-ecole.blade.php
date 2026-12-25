<div>
    <x-entete-page :titre="$ecole->nom">
        <x-slot:fil>
            <a href="{{ route('ecoles') }}" wire:navigate class="hover:underline">Écoles et effectifs</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">{{ $ecole->nom }}</span>
        </x-slot:fil>
    </x-entete-page>

    <x-ecran-a-venir>
        Effectif, garçons, filles et pièces à produire ; tenue selon la base de couleurs ; pièces partagées
        avec d'autres écoles ; pièces consommées par taille.
    </x-ecran-a-venir>
</div>
