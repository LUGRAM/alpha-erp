<div>
    <x-entete-page titre="Combinaisons" sous-titre="Créer une base de couleurs à partir des modèles existants" />

    <div class="mb-4 grid gap-4 xl:grid-cols-[minmax(260px,1fr)_minmax(0,2fr)]">
        <x-panneau titre="Bases existantes">
            @forelse ($bases as $base)
                <x-ligne wire:key="base-{{ $base->id }}">
                    <span class="font-semibold">{{ $base->code }}</span>
                    <x-slot:fin>
                        {{-- Colonne étroite (écran large) : un libellé long (« Bleu azur / bleu marine, bandes bleu azur ») passe à la ligne. --}}
                        <span class="inline-block xl:max-w-[15rem]"><x-pastille :couleur="$base->couleurChemise->hex" class="mr-1" /><x-pastille :couleur="$base->couleurSecondaire->hex" class="mr-1.5" />{{ $base->libelle() }}</span>
                    </x-slot:fin>
                </x-ligne>
            @empty
                <p class="text-encre-discrete">
                    @if ($peutCreer)
                        Aucune base pour l'instant : créez la première avec le formulaire.
                    @else
                        Aucune base pour l'instant.
                    @endif
                </p>
            @endforelse
            <p class="mt-3 text-xs text-encre-discrete">Chaque école reçoit une base, puis choisit la tenue de ses filles.</p>
        </x-panneau>

        <x-panneau titre="Nouvelle base de couleurs">
            @if (! $peutCreer)
                <p class="text-encre-discrete">La création d'une base est réservée à l'administrateur.</p>
            @elseif ($couleurs->isEmpty())
                <p class="text-encre-discrete">Aucune couleur dans la palette : une base ne peut pas encore être créée.</p>
            @else
                <div class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-2">
                    @if ($apercu?->existante)
                        <x-etiquette variante="alerte">Base existante : {{ $apercu->code }}</x-etiquette>
                        <span class="text-xs text-encre-discrete">Cette combinaison est déjà la base {{ $apercu->code }} : rien à créer.</span>
                    @else
                        <x-etiquette>Base attribuée : {{ $codeAttribue }}</x-etiquette>
                        <span class="text-xs text-encre-discrete">Les modèles existent déjà : seules les couleurs et les détails changent.</span>
                    @endif
                </div>

                <form wire:submit="creer" class="space-y-3">
                    <div class="grid items-end gap-3 sm:grid-cols-2">
                        <x-champ pour="couleurChemiseId" libelle="Couleur de la chemise">
                            <select id="couleurChemiseId" class="champ" wire:model.live="couleurChemiseId">
                                <option value="">Choisir une couleur</option>
                                @foreach ($couleurs as $couleur)
                                    <option value="{{ $couleur->id }}" wire:key="chemise-{{ $couleur->id }}">{{ $couleur->nom }}</option>
                                @endforeach
                            </select>
                        </x-champ>

                        <x-champ pour="couleurSecondaireId" libelle="Couleur du col, de la culotte, de la jupe et de la robe">
                            <select id="couleurSecondaireId" class="champ" wire:model.live="couleurSecondaireId">
                                <option value="">Choisir une couleur</option>
                                @foreach ($couleurs as $couleur)
                                    <option value="{{ $couleur->id }}" wire:key="secondaire-{{ $couleur->id }}">{{ $couleur->nom }}</option>
                                @endforeach
                            </select>
                        </x-champ>

                        <x-champ pour="detailCol" libelle="Détail du col">
                            <select id="detailCol" class="champ" wire:model.live="detailCol">
                                @foreach ($detailsCol as $detail)
                                    <option value="{{ $detail->value }}">{{ $detail->libelle() }}</option>
                                @endforeach
                            </select>
                        </x-champ>

                        <x-champ pour="bandesCulotte" libelle="Bandes au bout de la culotte">
                            <select id="bandesCulotte" class="champ" wire:model.live="bandesCulotte">
                                <option value="0">Aucune</option>
                                <option value="1">Au bout des jambes, couleur de la chemise</option>
                            </select>
                        </x-champ>
                    </div>

                    @error('combinaison')
                        <p role="alert" class="rounded-lg bg-danger-fond px-3 py-2 text-sm text-danger-texte">{{ $message }}</p>
                    @enderror

                    <x-bouton wire:loading.attr="disabled" wire:target="creer" :disabled="(bool) $apercu?->existante">
                        <span wire:loading.remove wire:target="creer">Créer la base</span>
                        <span wire:loading wire:target="creer">Envoi…</span>
                    </x-bouton>

                    @if ($retour)
                        <output class="block rounded-lg bg-succes-fond px-3 py-2 text-sm text-succes-texte">{{ $retour }}</output>
                    @endif
                </form>
            @endif
        </x-panneau>
    </div>

    <div class="grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(300px,1fr))]">
        @if ($peutCreer)
            <x-panneau :titre="$apercu?->existante ? 'Références de la base '.$apercu->code : 'Références générées pour '.$codeAttribue">
                @if ($apercu === null)
                    <p class="text-encre-discrete">
                        Choisissez la couleur de la chemise et celle du col, de la culotte, de la jupe et de la robe : les
                        cinq références s'affichent ici avant la création.
                    </p>
                @else
                    @foreach ($apercu->references as $i => $reference)
                        <x-ligne wire:key="reference-{{ $reference->piece->reference }}">
                            <span class="font-semibold">{{ $reference->piece->reference }}</span>
                            <span class="block text-xs text-encre-discrete">{{ $libelles[$i] }}</span>
                            <x-slot:fin>
                                @if ($reference->existe)
                                    <x-etiquette variante="succes">{{ $reference->bases === [] ? 'Existe déjà' : 'Existe déjà ('.implode(', ', $reference->bases).')' }}</x-etiquette>
                                @else
                                    <x-etiquette>Nouvelle</x-etiquette>
                                @endif
                            </x-slot:fin>
                        </x-ligne>
                    @endforeach
                    <p class="mt-3 text-xs text-encre-discrete">
                        Avec la taille : {{ $apercu->referenceChemise() }}-N3. Une référence existante est réutilisée, donc regroupée avec celle des autres écoles.
                    </p>
                @endif
            </x-panneau>
        @endif

        <x-panneau titre="Règles appliquées automatiquement">
            <x-ligne>Col d'une autre couleur que la chemise : bandes au bout des manches de cette couleur</x-ligne>
            <x-ligne>Robe : toujours un petit détail de la couleur de la chemise</x-ligne>
            <x-ligne>Robe devant : fermeture devant, avec col. Robe derrière : sans col</x-ligne>
            <x-ligne>Jupe : garçons et filles de l'école portent la même chemise</x-ligne>
            <x-ligne>Culotte : bandes au bout de la couleur de la chemise, ou rien</x-ligne>
        </x-panneau>

        <x-panneau titre="Palette standard">
            @forelse ($couleurs as $couleur)
                <x-ligne wire:key="couleur-{{ $couleur->id }}">
                    <x-pastille :couleur="$couleur->hex" class="mr-1.5" />{{ $couleur->nom }}
                    <x-slot:fin>
                        <x-etiquette>{{ $couleur->code }}</x-etiquette>
                        @if ($peutGererCouleurs)
                            <button type="button" wire:click="modifierCouleur({{ $couleur->id }})" class="ml-2 text-xs text-accent hover:underline">Modifier<span class="sr-only"> {{ $couleur->nom }}</span></button>
                        @endif
                    </x-slot:fin>
                </x-ligne>
            @empty
                <p class="text-encre-discrete">Aucune couleur dans la palette.</p>
            @endforelse

            @if (! $peutGererCouleurs)
                <p class="mt-3 text-xs text-encre-discrete">L'ajout d'une couleur est réservé à l'administrateur.</p>
            @else
                <form wire:submit="enregistrerCouleur" class="mt-4 space-y-3 border-t border-bordure-legere pt-4">
                    <h3 class="text-sm font-semibold">{{ $couleurEnCours ? 'Modifier '.$couleurEnCours->nom : 'Ajouter une couleur' }}</h3>

                    <div class="grid grid-cols-[5.5rem_minmax(0,1fr)] gap-3">
                        <x-champ pour="couleurCode" libelle="Code">
                            <input id="couleurCode" type="text" maxlength="3" autocomplete="off" spellcheck="false" placeholder="VER" class="champ uppercase disabled:bg-piste disabled:text-encre-discrete" wire:model="couleurCode" @disabled($usageCouleur !== null)>
                        </x-champ>
                        <x-champ pour="couleurNom" libelle="Nom">
                            <input id="couleurNom" type="text" autocomplete="off" placeholder="Vert" class="champ" wire:model="couleurNom">
                        </x-champ>
                    </div>

                    <x-champ pour="couleurHex" libelle="Teinte" aide="# suivi de 6 chiffres ou lettres de A à F, ou le nuancier.">
                        {{-- Le champ et le nuancier se suivent ; la valeur part au serveur avec l'envoi du formulaire. --}}
                        <div class="flex items-center gap-2" x-data="{ hex: $wire.entangle('couleurHex') }">
                            <input id="couleurHex" type="text" maxlength="7" autocomplete="off" spellcheck="false" placeholder="#3A9AD9" class="champ uppercase" x-model="hex">
                            <input
                                type="color"
                                aria-label="Nuancier"
                                class="h-11 w-12 shrink-0 cursor-pointer rounded-lg border border-bordure-champ bg-white p-1"
                                x-bind:value="/^#?[0-9a-f]{6}$/i.test(hex ?? '') ? ('#' + hex.replace('#', '')).toLowerCase() : '#ffffff'"
                                x-on:input="hex = $event.target.value.toUpperCase()"
                            >
                        </div>
                    </x-champ>

                    @if ($usageCouleur)
                        <p class="text-xs text-encre-discrete">{{ Str::ucfirst($usageCouleur) }} : son code ne change plus et elle ne peut pas être supprimée. Le nom reste modifiable, la teinte aussi après confirmation.</p>
                    @endif

                    @error('couleur')
                        <p role="alert" class="rounded-lg bg-danger-fond px-3 py-2 text-sm text-danger-texte">{{ $message }}</p>
                    @enderror

                    @if ($teinteAConfirmer)
                        <p role="alert" class="rounded-lg bg-alerte-fond px-3 py-2 text-sm text-alerte-texte">{{ $teinteAConfirmer }}</p>
                    @endif

                    <div class="flex flex-wrap items-center gap-3">
                        @if ($teinteAConfirmer)
                            <x-bouton type="button" wire:click="confirmerTeinte" wire:loading.attr="disabled" wire:target="confirmerTeinte">Confirmer la nouvelle teinte</x-bouton>
                        @else
                            <x-bouton wire:loading.attr="disabled" wire:target="enregistrerCouleur">{{ $couleurEnCours ? 'Enregistrer' : 'Ajouter la couleur' }}</x-bouton>
                        @endif
                        @if ($couleurEnCours)
                            <x-secondary-button wire:click="annulerCouleur">Annuler</x-secondary-button>
                        @endif
                    </div>

                    @if ($couleurEnCours && $usageCouleur === null)
                        <button
                            type="button"
                            wire:click="supprimerCouleur({{ $couleurEnCours->id }})"
                            wire:confirm="Supprimer la couleur {{ $couleurEnCours->nom }} ({{ $couleurEnCours->code }}) ?"
                            class="text-xs text-danger-texte hover:underline"
                        >Supprimer la couleur</button>
                    @endif

                    @if ($retourCouleur)
                        <output class="block rounded-lg bg-succes-fond px-3 py-2 text-sm text-succes-texte">{{ $retourCouleur }}</output>
                    @endif
                </form>
            @endif
        </x-panneau>
    </div>
</div>
