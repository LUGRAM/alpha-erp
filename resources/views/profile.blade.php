<x-app-layout>
    <x-slot:title>Profil</x-slot:title>

    <x-entete-page titre="Profil" sous-titre="Votre nom, votre adresse et votre mot de passe." />

    <div class="max-w-3xl space-y-4">
        <x-panneau>
            <div class="max-w-xl">
                <livewire:profile.update-profile-information-form />
            </div>
        </x-panneau>

        <x-panneau>
            <div class="max-w-xl">
                <livewire:profile.update-password-form />
            </div>
        </x-panneau>

        <x-panneau>
            <div class="max-w-xl">
                <livewire:profile.delete-user-form />
            </div>
        </x-panneau>
    </div>
</x-app-layout>
