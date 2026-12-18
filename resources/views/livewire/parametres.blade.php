<div class="py-12">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-gray-900">Paramètres</h1>
            <p class="mt-1 text-sm text-gray-600">
                Réglages de la planification et du tableau de bord. Ils s'appliquent à toute l'application.
            </p>
        </div>

        <form wire:submit="enregistrer" class="space-y-6">
            <section class="bg-white shadow sm:rounded-lg p-6 space-y-5">
                <h2 class="text-lg font-medium text-gray-900">Calendrier et besoin</h2>

                <div>
                    <x-input-label for="dateDemarrage" value="Date de démarrage" />
                    <x-text-input id="dateDemarrage" type="date" class="mt-1 block w-full sm:w-64" wire:model="dateDemarrage" />
                    <p class="mt-1 text-sm text-gray-500">
                        Premier jour de production suivi dans le logiciel. Ce qui est saisi avant ce jour (l'inventaire de
                        départ) compte dans le stock, mais pas dans la cadence de stockage. Saisissez l'inventaire, puis
                        indiquez ici le jour où la production reprend.
                    </p>
                    <x-input-error :messages="$errors->get('dateDemarrage')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="dateRentree" value="Date de rentrée" />
                    <x-text-input id="dateRentree" type="date" class="mt-1 block w-full sm:w-64" wire:model="dateRentree" />
                    <p class="mt-1 text-sm text-gray-500">
                        La cadence requise compte les jours travaillés jusqu'à cette date. Sans date, elle n'est pas calculée.
                    </p>
                    <x-input-error :messages="$errors->get('dateRentree')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="piecesParEleve" value="Pièces par élève" />
                    <x-text-input id="piecesParEleve" type="number" min="1" step="1" class="mt-1 block w-full sm:w-32" wire:model="piecesParEleve" />
                    <p class="mt-1 text-sm text-gray-500">
                        Nombre d'exemplaires de chaque pièce de sa tenue que reçoit un élève (2 pour deux chemises).
                    </p>
                    <x-input-error :messages="$errors->get('piecesParEleve')" class="mt-2" />
                </div>
            </section>

            <section class="bg-white shadow sm:rounded-lg p-6 space-y-5">
                <h2 class="text-lg font-medium text-gray-900">Tableau de bord</h2>

                <div>
                    <x-input-label for="seuilCouvertureFaible" value="Seuil de couverture faible (%)" />
                    <x-text-input id="seuilCouvertureFaible" type="number" min="0" max="100" step="1" class="mt-1 block w-full sm:w-32" wire:model="seuilCouvertureFaible" />
                    <p class="mt-1 text-sm text-gray-500">
                        Une pièce dont la couverture (stocké ÷ planifié) passe sous ce seuil déclenche une alerte.
                        En début de saison, tout est à 0 % : toutes les pièces alertent. 0 supprime l'alerte.
                    </p>
                    <x-input-error :messages="$errors->get('seuilCouvertureFaible')" class="mt-2" />
                </div>
            </section>

            <section class="bg-white shadow sm:rounded-lg p-6 space-y-5">
                <div>
                    <h2 class="text-lg font-medium text-gray-900">Répartition par taille</h2>
                    <p class="mt-1 text-sm text-gray-500">
                        Part du besoin de chaque pièce attribuée à chaque taille, arrondie au plus fort reste.
                        Le total doit faire exactement 100 %. La modifier recalcule toute la planification.
                    </p>
                </div>

                <div class="grid grid-cols-3 sm:grid-cols-6 gap-4">
                    @foreach ($tailles as $taille)
                        <div wire:key="taille-{{ $taille->code }}">
                            <x-input-label for="repartition-{{ $taille->code }}" value="{{ str_replace('N', 'N°', $taille->code) }}" />
                            <x-text-input
                                id="repartition-{{ $taille->code }}"
                                type="number" min="0" max="100" step="0.01"
                                class="mt-1 block w-full"
                                wire:model.live.debounce.300ms="repartition.{{ $taille->code }}"
                            />
                            <x-input-error :messages="$errors->get('repartition.'.$taille->code)" class="mt-2" />
                        </div>
                    @endforeach
                </div>

                <p class="text-sm font-medium text-gray-700">Total : {{ $this->totalRepartition() }}</p>
                <x-input-error :messages="$errors->get('repartition')" class="mt-2" />
            </section>

            <div class="flex items-center gap-4">
                <x-primary-button wire:loading.attr="disabled" wire:target="enregistrer">Enregistrer</x-primary-button>
                <x-action-message on="parametres-enregistres">Paramètres enregistrés.</x-action-message>
            </div>
        </form>
    </div>
</div>
