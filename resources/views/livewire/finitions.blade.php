@php
    use Illuminate\Support\Number;

    $total = $lecture->bilan->total();
@endphp

<div>
    <x-entete-page
        titre="Finitions"
        sous-titre="Entrées en finitions et mise en stock, par pièce et par taille. L'assemblage et la coupe ne sont pas suivis."
    />

    <div class="mb-4 grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(190px,1fr))]">
        <x-indicateur libelle="En finitions" :valeur="$total->enFinitions()" note="pièces à repasser et stocker" />
        <x-indicateur libelle="Stockées" :valeur="$total->stocke" />
        <x-indicateur libelle="Reste à recevoir" :valeur="$total->resteARecevoir()" note="planifié moins reçu" />
        <x-indicateur-stockage :cadences="$lecture->cadences" />
    </div>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
        <x-panneau titre="Par pièce">
            @if ($lecture->bilan->lignes === [])
                <p class="text-encre-discrete">
                    Aucune pièce planifiée ni reçue pour l'instant : les chiffres apparaissent dès que les écoles
                    sont planifiées ou qu'un mouvement est enregistré.
                </p>
            @else
                <x-tableau legende="Finitions par pièce">
                    <x-slot:entete>
                        <th scope="col">Pièce</th>
                        <th scope="col" class="num">Planifié</th>
                        <th scope="col" class="num">Reçu en finitions</th>
                        <th scope="col" class="num">En finitions</th>
                        <th scope="col" class="num">Stocké</th>
                    </x-slot:entete>

                    @foreach ($lecture->bilan->lignes as $ligne)
                        @php $bilan = $ligne->total(); @endphp
                        <tr wire:key="piece-{{ $ligne->piece->id }}">
                            <td>
                                {{ $libelles[$ligne->piece->id] ?? $ligne->piece->reference }}
                                <span class="block text-xs text-encre-discrete">{{ $ligne->piece->reference }}</span>
                            </td>
                            <td class="num">{{ Number::format($bilan->planifie) }}</td>
                            <td class="num">{{ Number::format($bilan->recu) }}</td>
                            <td class="num">{{ Number::format($bilan->enFinitions()) }}</td>
                            <td class="num">{{ Number::format($bilan->stocke) }}</td>
                        </tr>
                    @endforeach

                    <x-slot:total>
                        <td>Total</td>
                        <td class="num">{{ Number::format($total->planifie) }}</td>
                        <td class="num">{{ Number::format($total->recu) }}</td>
                        <td class="num">{{ Number::format($total->enFinitions()) }}</td>
                        <td class="num">{{ Number::format($total->stocke) }}</td>
                    </x-slot:total>
                </x-tableau>
            @endif
            <x-filtre-pieces :masquees="$lecture->bilan->masquees" :toutes="$toutes" />
        </x-panneau>

        <div class="grid content-start gap-4 md:grid-cols-2 xl:grid-cols-1">
            <x-panneau titre="Enregistrer">
                @if ($pieces->isEmpty() || $tailles->isEmpty())
                    <p class="text-encre-discrete">
                        Aucune pièce à saisir : créez d'abord une base de couleurs (écran Combinaisons).
                    </p>
                @else
                    <form wire:submit="enregistrer" class="space-y-3">
                        <x-champ pour="type" libelle="Mouvement">
                            <select id="type" class="champ" wire:model.live="type">
                                @foreach ($types as $choix)
                                    <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                                @endforeach
                            </select>
                        </x-champ>

                        @if ($correction)
                            <x-champ pour="corrige" libelle="Mouvement à corriger" aide="La quantité est retirée. Corriger un stockage remet les pièces en finitions.">
                                <select id="corrige" class="champ" wire:model="corrige">
                                    @foreach (\App\Enums\TypeMouvement::deLAtelier() as $choix)
                                        <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                                    @endforeach
                                </select>
                            </x-champ>
                        @endif

                        <x-champ pour="pieceId" libelle="Pièce">
                            <select id="pieceId" class="champ" wire:model.live="pieceId">
                                <option value="">Choisir une pièce</option>
                                @foreach ($pieces as $piece)
                                    <option value="{{ $piece->id }}">{{ $libelles[$piece->id] }}</option>
                                @endforeach
                            </select>
                        </x-champ>

                        <div class="grid grid-cols-2 gap-3">
                            <x-champ pour="tailleId" libelle="Taille">
                                <select id="tailleId" class="champ" wire:model.live="tailleId">
                                    <option value="">Choisir</option>
                                    @foreach ($tailles as $taille)
                                        <option value="{{ $taille->id }}">{{ $taille->libelle() }}</option>
                                    @endforeach
                                </select>
                            </x-champ>

                            <x-champ pour="quantite" :libelle="$correction ? 'Quantité à retirer' : 'Quantité'">
                                <input id="quantite" type="text" inputmode="numeric" autocomplete="off" class="champ" wire:model="quantite">
                            </x-champ>
                        </div>

                        @if ($caseChoisie)
                            <p class="rounded-lg bg-piste px-3 py-2 text-sm text-encre-douce" wire:key="case-choisie">
                                En finitions : <span class="font-semibold">{{ Number::format($caseChoisie->enFinitions()) }}</span>
                                <span class="block text-xs">Planifié {{ Number::format($caseChoisie->planifie) }}, reçu {{ Number::format($caseChoisie->recu) }}, stocké {{ Number::format($caseChoisie->stocke) }}</span>
                            </p>
                        @endif

                        @if ($correction)
                            <x-champ pour="motif" libelle="Motif (obligatoire)">
                                <input id="motif" type="text" maxlength="255" autocomplete="off" class="champ" wire:model="motif">
                            </x-champ>
                        @endif

                        @error('refus')
                            <p class="rounded-lg bg-danger-fond px-3 py-2 text-sm text-danger-texte">{{ $message }}</p>
                        @enderror

                        <x-bouton wire:loading.attr="disabled" wire:target="enregistrer">
                            <span wire:loading.remove wire:target="enregistrer">Enregistrer</span>
                            <span wire:loading wire:target="enregistrer">Envoi…</span>
                        </x-bouton>

                        @if ($retour)
                            <output @class([
                                'block rounded-lg px-3 py-2 text-sm',
                                'bg-succes-fond text-succes-texte' => $retour['variante'] === 'succes',
                                'bg-alerte-fond text-alerte-texte' => $retour['variante'] === 'alerte',
                                'bg-piste text-encre-douce' => $retour['variante'] === 'neutre',
                            ])>{{ $retour['texte'] }}</output>
                        @endif
                    </form>
                @endif

                <p class="mt-3 text-xs text-encre-discrete">
                    On ne stocke que ce qui est en finitions. Une entrée au-dessus du planifié affiche une alerte, sans blocage.
                </p>
            </x-panneau>

            <x-panneau titre="Derniers mouvements">
                @forelse ($lecture->derniersMouvements as $recent)
                    @php $mouvement = $recent->mouvement; @endphp
                    <x-ligne wire:key="mouvement-{{ $mouvement->id }}">
                        <span class="font-semibold">{{ $libelles[$mouvement->piece_id] ?? $mouvement->piece->reference }}, {{ $mouvement->taille->libelle() }}</span>
                        <span class="block text-xs text-encre-discrete">{{ $mouvement->type->libelle() }}@if ($mouvement->corrige) : {{ $mouvement->corrige->libelle() }} · {{ $mouvement->motif }}@endif</span>
                        <x-slot:fin>
                            @if ($mouvement->corrige)
                                <x-etiquette>−{{ Number::format($mouvement->quantite) }}</x-etiquette>
                            @elseif ($recent->depassement)
                                <x-etiquette variante="alerte">+{{ Number::format($mouvement->quantite) }}, dépassement</x-etiquette>
                            @elseif ($mouvement->type === \App\Enums\TypeMouvement::Stockage)
                                <x-etiquette variante="succes">+{{ Number::format($mouvement->quantite) }}</x-etiquette>
                            @else
                                <x-etiquette>+{{ Number::format($mouvement->quantite) }}</x-etiquette>
                            @endif
                        </x-slot:fin>
                    </x-ligne>
                @empty
                    <p class="text-encre-discrete">Aucun mouvement enregistré.</p>
                @endforelse
            </x-panneau>
        </div>
    </div>
</div>
