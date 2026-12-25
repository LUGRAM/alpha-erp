<div>
    <x-entete-page titre="Écoles et effectifs" sous-titre="Effectifs par école, base de couleurs et tenue des filles" />

    <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
        <x-ecran-a-venir>
            Effectifs par école (garçons, filles), base de couleurs, tenue des filles, ajout d'une école et
            bases de couleurs.
        </x-ecran-a-venir>

        <x-panneau titre="Fiches des écoles">
            @forelse ($ecoles as $ecole)
                <x-ligne wire:key="ecole-{{ $ecole->id }}">
                    <a href="{{ route('ecoles.fiche', $ecole) }}" wire:navigate class="text-accent hover:underline">{{ $ecole->nom }}</a>
                </x-ligne>
            @empty
                <p class="text-encre-discrete">Aucune école enregistrée.</p>
            @endforelse
        </x-panneau>
    </div>
</div>
