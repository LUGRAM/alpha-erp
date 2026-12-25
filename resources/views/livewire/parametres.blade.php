<div>
    <x-entete-page
        titre="Paramètres"
        sous-titre="Réglages de la planification et du tableau de bord. Ils s'appliquent à toute l'application."
    />

    <form wire:submit="enregistrer" class="max-w-3xl space-y-4">
        <x-panneau titre="Calendrier et besoin" class="space-y-4">
            <x-champ
                pour="dateDemarrage"
                libelle="Date de démarrage"
                aide="Premier jour de production suivi dans le logiciel. Ce qui est saisi avant ce jour (l'inventaire de départ) compte dans le stock, mais pas dans la cadence de stockage. Saisissez l'inventaire, puis indiquez ici le jour où la production reprend."
            >
                <input id="dateDemarrage" type="date" class="champ sm:w-64" wire:model="dateDemarrage">
            </x-champ>

            <x-champ
                pour="dateRentree"
                libelle="Date de rentrée"
                aide="La cadence requise compte les jours travaillés jusqu'à cette date. Sans date, elle n'est pas calculée."
            >
                <input id="dateRentree" type="date" class="champ sm:w-64" wire:model="dateRentree">
            </x-champ>

            <x-champ
                pour="piecesParEleve"
                libelle="Pièces par élève"
                aide="Nombre d'exemplaires de chaque pièce de sa tenue que reçoit un élève (2 pour deux chemises)."
            >
                <input id="piecesParEleve" type="number" min="1" step="1" class="champ sm:w-32" wire:model="piecesParEleve">
            </x-champ>
        </x-panneau>

        <x-panneau titre="Tableau de bord" class="space-y-4">
            <x-champ
                pour="seuilCouvertureFaible"
                libelle="Seuil de couverture faible (%)"
                aide="Une pièce dont la couverture (stocké ÷ planifié) passe sous ce seuil déclenche une alerte. En début de saison, tout est à 0 % : toutes les pièces alertent. 0 supprime l'alerte."
            >
                <input id="seuilCouvertureFaible" type="number" min="0" max="100" step="1" class="champ sm:w-32" wire:model="seuilCouvertureFaible">
            </x-champ>
        </x-panneau>

        <x-panneau titre="Répartition par taille">
            <p class="mb-4 text-xs text-encre-discrete">
                Part du besoin de chaque pièce attribuée à chaque taille, arrondie au plus fort reste.
                Le total doit faire exactement 100 %. La modifier recalcule toute la planification.
            </p>

            <div class="mb-4 grid grid-cols-3 gap-3 sm:grid-cols-6">
                @foreach ($tailles as $taille)
                    <x-champ
                        pour="repartition-{{ $taille->code }}"
                        libelle="{{ str_replace('N', 'N°', $taille->code) }}"
                        erreur="repartition.{{ $taille->code }}"
                        wire:key="taille-{{ $taille->code }}"
                    >
                        <input
                            id="repartition-{{ $taille->code }}"
                            type="number" min="0" max="100" step="0.01"
                            class="champ"
                            wire:model.live.debounce.300ms="repartition.{{ $taille->code }}"
                        >
                    </x-champ>
                @endforeach
            </div>

            <p class="font-medium">Total : {{ $this->totalRepartition() }}</p>
            @error('repartition')
                <p class="mt-1 text-xs text-danger-texte">{{ $message }}</p>
            @enderror
        </x-panneau>

        <div class="flex items-center gap-4">
            <x-bouton wire:loading.attr="disabled" wire:target="enregistrer">Enregistrer</x-bouton>
            <x-action-message on="parametres-enregistres">Paramètres enregistrés.</x-action-message>
        </div>
    </form>
</div>
