<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

/*
 * Menu latéral des maquettes : les six écrans (domain.md, section 8), puis Paramètres pour
 * l'administrateur seulement. En bas : l'utilisateur connecté, son profil et la déconnexion.
 * Porte aussi le bandeau hors ligne : wire:offline n'agit qu'à l'intérieur d'un composant Livewire,
 * et ce menu est le seul présent sur toutes les pages.
 */
new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }

    public function with(): array
    {
        return [
            // route => [libellé, motif de route qui rend l'entrée active]
            'entrees' => [
                'dashboard' => ['Tableau de bord', 'dashboard'],
                'combinaisons' => ['Combinaisons', 'combinaisons'],
                'planification' => ['Planification', 'planification'],
                'finitions' => ['Finitions', 'finitions'],
                'stock' => ['Stock', 'stock'],
                'ecoles' => ['Écoles et effectifs', 'ecoles*'],
            ],
        ];
    }
}; ?>

<aside class="sticky top-0 flex h-screen w-[220px] flex-none flex-col border-r border-bordure bg-white px-4 py-6">
    <a href="{{ route('dashboard') }}" wire:navigate class="mx-2 mb-6 text-base font-semibold">Alpha ERP</a>

    <nav aria-label="Menu principal" class="flex-1 overflow-y-auto">
        <ul class="space-y-1">
            @foreach ($entrees as $route => [$libelle, $motif])
                <li>
                    <x-lien-menu :href="route($route)" :actif="request()->routeIs($motif)">{{ $libelle }}</x-lien-menu>
                </li>
            @endforeach
        </ul>

        @can('update', App\Models\Parametre::class)
            <ul class="mt-4 space-y-1 border-t border-bordure-legere pt-4">
                <li>
                    <x-lien-menu :href="route('parametres')" :actif="request()->routeIs('parametres')">Paramètres</x-lien-menu>
                </li>
                <li>
                    <x-lien-menu :href="route('comptes')" :actif="request()->routeIs('comptes')">Comptes</x-lien-menu>
                </li>
            </ul>
        @endcan
    </nav>

    <div class="mt-4 border-t border-bordure-legere px-2 pt-4">
        <p
            class="truncate font-medium"
            x-data="{{ json_encode(['name' => auth()->user()->name]) }}"
            x-text="name"
            x-on:profile-updated.window="name = $event.detail.name"
        >{{ auth()->user()->name }}</p>
        <p class="text-xs text-encre-discrete">{{ auth()->user()->role?->libelle() }}</p>
        <div class="mt-3 flex gap-4 text-xs">
            <a href="{{ route('profile') }}" wire:navigate class="text-accent hover:underline">Profil</a>
            <button type="button" wire:click="logout" class="text-accent hover:underline">Se déconnecter</button>
        </div>
    </div>

    {{-- <output> porte le rôle « status » : un lecteur d'écran annonce le passage hors ligne. --}}
    <output
        wire:offline
        class="fixed left-[220px] right-0 top-0 z-40 bg-alerte-fond px-4 py-1.5 text-center text-sm font-medium text-alerte-texte shadow"
    >
        {{-- Au-dessus de la colonne de contenu, dans sa marge haute : ne masque ni le menu ni le titre. --}}
        Hors ligne : la saisie reste à l'écran ; envoyez-la quand la connexion revient.
    </output>
</aside>
