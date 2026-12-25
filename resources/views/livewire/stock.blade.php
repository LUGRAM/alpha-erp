@php
    use Illuminate\Support\Number;

    $total = $lecture->bilan->total();
    $references = $lecture->references();
    $completes = $lecture->referencesCompletes();

    $noteReferences = match (true) {
        $references === 0 => null,
        $completes === 0 => 'aucune complète',
        $completes === $references => 'toutes complètes',
        default => $completes.' '.($completes === 1 ? 'complète' : 'complètes'),
    };

    $pourcent = fn (?int $valeur) => $valeur === null ? '—' : Number::percentage($valeur);
@endphp

<div>
    <x-entete-page titre="Stock" sous-titre="Pièces stockées pour la rentrée 2027-2028" />

    <div class="mb-4 grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(190px,1fr))]">
        <x-indicateur libelle="Pièces stockées" :valeur="$total->stocke" note="après repassage" />
        <x-indicateur libelle="Besoin planifié" :valeur="$total->planifie" />
        <x-indicateur libelle="Couverture" :valeur="$pourcent($total->couverturePourcent())" />
        <x-indicateur libelle="Références" :valeur="$references" :note="$noteReferences" />
    </div>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
        <x-panneau titre="Stock par pièce">
            @if ($lecture->bilan->lignes === [])
                <p class="text-encre-discrete">
                    Aucune pièce planifiée pour l'instant : le stock apparaît dès que les écoles sont planifiées.
                </p>
            @else
                <x-tableau legende="Stock par pièce">
                    <x-slot:entete>
                        <th scope="col">Pièce</th>
                        <th scope="col" class="num">Planifié</th>
                        <th scope="col" class="num">Stocké</th>
                        <th scope="col" class="num">Reste</th>
                        <th scope="col">Couverture</th>
                    </x-slot:entete>

                    @foreach ($lecture->bilan->lignes as $ligne)
                        @php
                            $bilan = $ligne->total();
                            $couverture = $bilan->couverturePourcent();
                            $faible = $lecture->couvertureFaible($ligne);
                        @endphp
                        <tr wire:key="stock-{{ $ligne->piece->id }}">
                            <td>
                                {{ $libelles[$ligne->piece->id] ?? $ligne->piece->reference }}
                                <span class="block text-xs text-encre-discrete">{{ $ligne->piece->reference }}</span>
                            </td>
                            <td class="num">{{ Number::format($bilan->planifie) }}</td>
                            <td class="num">{{ Number::format($bilan->stocke) }}</td>
                            <td class="num">{{ Number::format($bilan->chargeRestante()) }}</td>
                            <td class="w-40">
                                @if ($couverture === null)
                                    <span class="text-xs text-encre-discrete">non planifiée</span>
                                @else
                                    <div class="flex items-center gap-2">
                                        <x-barre :valeur="$couverture" :libelle="'Couverture '.($libelles[$ligne->piece->id] ?? $ligne->piece->reference)" class="flex-1" />
                                        <span @class(['w-11 text-right text-xs tabular-nums', 'font-semibold text-alerte-texte' => $faible, 'text-encre-discrete' => ! $faible])>{{ $pourcent($couverture) }}@if ($faible)<span class="sr-only">, couverture faible</span>@endif</span>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-tableau>
            @endif
        </x-panneau>

        <div class="grid content-start gap-4 md:grid-cols-2 xl:grid-cols-1">
            <x-panneau titre="Couverture la plus faible">
                @forelse ($plusFaibles as $ligne)
                    <x-ligne wire:key="faible-{{ $ligne->piece->id }}">
                        {{ $libelles[$ligne->piece->id] ?? $ligne->piece->reference }}
                        <x-slot:fin>
                            <x-etiquette :variante="$lecture->couvertureFaible($ligne) ? 'alerte' : 'neutre'">{{ $pourcent($ligne->total()->couverturePourcent()) }}</x-etiquette>
                        </x-slot:fin>
                    </x-ligne>
                @empty
                    <p class="text-encre-discrete">Aucune pièce planifiée.</p>
                @endforelse
                <p class="mt-3 text-xs text-encre-discrete">
                    Couverture faible : sous {{ Number::percentage($lecture->seuilCouvertureFaible) }}, seuil réglé sur la page Paramètres.
                </p>
            </x-panneau>

            <x-panneau titre="Dernière entrée">
                @if ($dernier = $lecture->dernierStockage)
                    <x-ligne>
                        <span class="font-semibold">{{ $libelles[$dernier->piece_id] ?? $dernier->piece->reference }}, {{ $dernier->taille->libelle() }}</span>
                        <span class="block text-xs text-encre-discrete">le {{ $dernier->saisi_le->translatedFormat('j M Y à H \h i') }}</span>
                        <x-slot:fin>
                            <x-etiquette variante="succes">{{ Number::format($dernier->quantite) }} {{ $dernier->quantite === 1 ? 'pièce' : 'pièces' }}</x-etiquette>
                        </x-slot:fin>
                    </x-ligne>
                @else
                    <p class="text-encre-discrete">Aucune pièce stockée pour l'instant.</p>
                @endif
                <p class="mt-3 text-xs text-encre-discrete">
                    Une pièce entre en stock après finitions et repassage, pour la rentrée 2027-2028.
                </p>
            </x-panneau>
        </div>
    </div>
</div>
