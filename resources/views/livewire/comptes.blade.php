<div>
    <x-entete-page
        titre="Comptes"
        sous-titre="Seul l'administrateur crée les comptes. Un compte désactivé ne peut plus se connecter ; ses saisies restent dans les journaux."
    >
        @if ($retour)
            <x-etiquette variante="succes" role="status">{{ $retour }}</x-etiquette>
        @endif
    </x-entete-page>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(300px,1fr)]">
        <x-panneau titre="Comptes">
            <x-tableau legende="Comptes de l'application">
                <x-slot:entete>
                    <th>Nom</th>
                    <th>Adresse e-mail</th>
                    <th>Rôle</th>
                    <th>État</th>
                    <th><span class="sr-only">Action</span></th>
                </x-slot:entete>

                @foreach ($comptes as $compte)
                    @php($soi = $compte->is(auth()->user()))
                    <tr wire:key="compte-{{ $compte->id }}" @class(['text-encre-discrete' => ! $compte->actif])>
                        <td>
                            {{ $compte->name }}
                            @if ($soi)
                                <x-etiquette class="ml-1">vous</x-etiquette>
                            @endif
                            @error("compte.{$compte->id}")
                                <p class="mt-1 text-xs text-danger-texte">{{ $message }}</p>
                            @enderror
                        </td>
                        <td>{{ $compte->email }}</td>
                        <td>
                            <label for="role-{{ $compte->id }}" class="sr-only">Rôle de {{ $compte->name }}</label>
                            <select
                                id="role-{{ $compte->id }}"
                                wire:key="role-{{ $compte->id }}-{{ $compte->role->value }}-{{ $version }}"
                                wire:change="changerRole({{ $compte->id }}, $event.target.value)"
                                class="champ h-9 w-40 py-0"
                                @disabled($soi || ! $compte->actif)
                            >
                                @foreach ($roles as $role)
                                    <option value="{{ $role->value }}" @selected($compte->role === $role)>{{ $role->libelle() }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            @if ($compte->actif)
                                <x-etiquette variante="succes">Actif</x-etiquette>
                            @else
                                <x-etiquette>Désactivé</x-etiquette>
                            @endif
                        </td>
                        <td class="text-right">
                            @unless ($soi)
                                @if ($compte->actif)
                                    <button
                                        type="button"
                                        wire:click="desactiver({{ $compte->id }})"
                                        wire:confirm="Désactiver le compte de {{ $compte->name }} ? Il ne pourra plus se connecter."
                                        class="text-xs text-danger-texte hover:underline"
                                    >Désactiver</button>
                                @else
                                    <button type="button" wire:click="reactiver({{ $compte->id }})" class="text-xs text-accent hover:underline">Réactiver</button>
                                @endif
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </x-tableau>
        </x-panneau>

        <div class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-1">
            <x-panneau titre="Créer un compte">
                <form wire:submit="creer" class="space-y-3">
                    <x-champ pour="nom" libelle="Nom">
                        <input id="nom" type="text" class="champ" wire:model="nom" autocomplete="off">
                    </x-champ>
                    <x-champ pour="email" libelle="Adresse e-mail">
                        <input id="email" type="email" class="champ" wire:model="email" autocomplete="off">
                    </x-champ>
                    <x-champ pour="role" libelle="Rôle" aide="Atelier : saisie des mouvements et consultation. Administrateur : tout.">
                        <select id="role" class="champ" wire:model="role">
                            @foreach ($roles as $role)
                                <option value="{{ $role->value }}">{{ $role->libelle() }}</option>
                            @endforeach
                        </select>
                    </x-champ>
                    <x-champ pour="motDePasse" libelle="Mot de passe" aide="Au moins 8 caractères. À transmettre à la personne, qui pourra le changer dans son profil.">
                        <input id="motDePasse" type="password" class="champ" wire:model="motDePasse" autocomplete="new-password">
                    </x-champ>
                    <x-bouton wire:loading.attr="disabled" wire:target="creer">Créer le compte</x-bouton>
                </form>
            </x-panneau>

            <x-panneau titre="Nouveau mot de passe">
                <form wire:submit="reinitialiser" class="space-y-3">
                    <x-champ pour="compteAReinitialiser" libelle="Compte">
                        <select id="compteAReinitialiser" class="champ" wire:model="compteAReinitialiser">
                            <option value="">Choisir…</option>
                            @foreach ($comptes as $compte)
                                <option value="{{ $compte->id }}">{{ $compte->name }} ({{ $compte->email }})</option>
                            @endforeach
                        </select>
                    </x-champ>
                    <x-champ pour="nouveauMotDePasse" libelle="Nouveau mot de passe" aide="Au moins 8 caractères.">
                        <input id="nouveauMotDePasse" type="password" class="champ" wire:model="nouveauMotDePasse" autocomplete="new-password">
                    </x-champ>
                    <x-bouton wire:loading.attr="disabled" wire:target="reinitialiser">Enregistrer</x-bouton>
                </form>
            </x-panneau>
        </div>
    </div>
</div>
