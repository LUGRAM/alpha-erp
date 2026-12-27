@php
    use App\Livewire\Planification;
    use Illuminate\Support\Number;

    $totauxParTaille = $grille->totalParTaille();
    $plusGrandeTaille = max([0, ...array_values($totauxParTaille)]);
@endphp

<div>
    <x-entete-page titre="Planification" sous-titre="Quantités par pièce et par taille, de N°0 à N°5" />

    <x-panneau titre="Quantités à produire par pièce et par taille" class="mb-4">
        @if ($grille->lignes === [])
            <p class="text-encre-discrete">
                Rien à planifier pour l'instant : la grille se remplit dès qu'une école a des effectifs et une base de couleurs.
            </p>
        @else
            <x-tableau legende="Quantités à produire par pièce et par taille">
                <x-slot:entete>
                    <th scope="col">Pièce</th>
                    @foreach ($grille->tailles as $taille)
                        <th scope="col" class="num">{{ $taille->libelle() }}</th>
                    @endforeach
                    <th scope="col" class="num">Total</th>
                </x-slot:entete>

                @foreach ($grille->lignes as $ligne)
                    <tr wire:key="ligne-{{ $ligne->piece->id }}">
                        <td>
                            {{ $libelles[$ligne->piece->id] ?? $ligne->piece->reference }}
                            <span class="block text-xs text-encre-discrete">{{ $ligne->piece->reference }}</span>
                        </td>
                        @foreach ($grille->tailles as $taille)
                            @php $cellule = $ligne->cellules[$taille->code]; @endphp
                            @if ($cellule->estAjustee())
                                <td class="num ajustee" title="Calculé {{ Number::format($cellule->calcule) }}, ajusté {{ Planification::signe($cellule->ajustement) }}">
                                    {{ Number::format($cellule->planifie()) }}<span class="sr-only"> (ajusté {{ Planification::signe($cellule->ajustement) }})</span>
                                </td>
                            @else
                                <td class="num">{{ Number::format($cellule->planifie()) }}</td>
                            @endif
                        @endforeach
                        <td class="num font-semibold">{{ Number::format($ligne->total()) }}</td>
                    </tr>
                @endforeach

                <x-slot:total>
                    <td>Total</td>
                    @foreach ($grille->tailles as $taille)
                        <td class="num">{{ Number::format($totauxParTaille[$taille->code]) }}</td>
                    @endforeach
                    <td class="num">{{ Number::format($grille->totalGeneral()) }}</td>
                </x-slot:total>
            </x-tableau>
        @endif

        <p class="mt-3 text-xs text-encre-discrete">
            Les écoles qui partagent une pièce sont regroupées. Une culotte avec bandes est une pièce distincte de la
            même culotte sans bandes. Les cases surlignées ont été ajustées.
        </p>
    </x-panneau>

    <div class="grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(340px,1fr))]">
        <x-panneau titre="Répartition par taille">
            @if ($plusGrandeTaille === 0)
                <p class="text-encre-discrete">Aucune quantité planifiée.</p>
            @else
                <div class="space-y-4">
                    @foreach ($grille->tailles as $taille)
                        <div wire:key="repartition-{{ $taille->id }}">
                            <div class="mb-1.5 flex justify-between gap-3">
                                <span>{{ $taille->libelle() }}</span>
                                <span class="text-xs tabular-nums text-encre-discrete">{{ Number::format($totauxParTaille[$taille->code]) }}</span>
                            </div>
                            <x-barre :valeur="100 * $totauxParTaille[$taille->code] / $plusGrandeTaille" :libelle="'Planifié '.$taille->libelle()" />
                        </div>
                    @endforeach
                </div>
            @endif
        </x-panneau>

        <x-panneau titre="Ajuster la planification">
            @if (! $peutAjuster)
                <p class="text-encre-discrete">Les ajustements sont réservés à l'administrateur.</p>
            @elseif ($pieces->isEmpty() || $tailles->isEmpty())
                <p class="text-encre-discrete">Aucune pièce à ajuster : créez d'abord une base de couleurs (écran Combinaisons).</p>
            @else
                <form wire:submit="ajuster" class="space-y-3">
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

                        <x-champ pour="nouvelleQuantite" libelle="Nouvelle quantité">
                            <input id="nouvelleQuantite" type="text" inputmode="numeric" autocomplete="off" class="champ" wire:model="nouvelleQuantite">
                        </x-champ>
                    </div>

                    @if ($choixComplet)
                        @php
                            $actuel = match (true) {
                                $caseChoisie === null => 'Planifié actuel : 0 (pièce non planifiée).',
                                $caseChoisie->estAjustee() => 'Planifié actuel : '.Number::format($caseChoisie->planifie())
                                    .' (calculé '.Number::format($caseChoisie->calcule).', ajusté '.Planification::signe($caseChoisie->ajustement).').',
                                default => 'Planifié actuel : '.Number::format($caseChoisie->planifie()).' (calculé '.Number::format($caseChoisie->calcule).').',
                            };
                        @endphp
                        <p class="text-xs text-encre-discrete" wire:key="planifie-actuel">{{ $actuel }}</p>
                    @endif

                    <x-champ pour="motif" libelle="Motif">
                        <select id="motif" class="champ" wire:model="motif">
                            @foreach ($motifs as $choix)
                                <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                            @endforeach
                        </select>
                    </x-champ>

                    <p class="text-xs text-encre-discrete">
                        Un effectif a changé ? Corrigez-le sur la fiche de l'école
                        (<a href="{{ route('ecoles') }}" wire:navigate class="text-accent hover:underline">Écoles et effectifs</a>) :
                        le planifié se recalcule seul.
                    </p>

                    <x-champ pour="commentaire" libelle="Commentaire (facultatif)">
                        <input id="commentaire" type="text" autocomplete="off" class="champ" wire:model="commentaire">
                    </x-champ>

                    <x-bouton wire:loading.attr="disabled" wire:target="ajuster">
                        <span wire:loading.remove wire:target="ajuster">Enregistrer l'ajustement</span>
                        <span wire:loading wire:target="ajuster">Envoi…</span>
                    </x-bouton>

                    @if ($retour)
                        <output class="block rounded-lg bg-succes-fond px-3 py-2 text-sm text-succes-texte">{{ $retour }}</output>
                    @endif
                </form>
            @endif
        </x-panneau>

        <x-panneau titre="Historique des ajustements">
            @forelse ($historique as $ajustement)
                @php
                    // « 54 → 60 · +6 · Mesures réelles · 28 nov. » : avant et après viennent de la trace écrite
                    // avec l'ajustement (planifie_avant), jamais d'un recalcul.
                    $detail = implode(' · ', [
                        Number::format($ajustement->planifie_avant).' → '.Number::format($ajustement->planifieApres()),
                        Planification::signe($ajustement->delta),
                        $ajustement->motif->libelle(),
                        $ajustement->created_at->translatedFormat('j M'),
                    ]);
                @endphp
                <x-ligne wire:key="ajustement-{{ $ajustement->id }}">
                    <span class="font-semibold">{{ $libelles[$ajustement->piece_id] ?? $ajustement->piece->reference }}, {{ $ajustement->taille->libelle() }}</span>
                    <span class="block text-xs text-encre-discrete" title="Le {{ $ajustement->created_at->translatedFormat('j F Y à H \h i') }}">{{ $detail }}</span>
                    @if ($ajustement->commentaire)
                        <span class="block text-xs italic text-encre-discrete">{{ $ajustement->commentaire }}</span>
                    @endif
                </x-ligne>
            @empty
                <p class="text-encre-discrete">Aucun ajustement : le planifié est le besoin calculé.</p>
            @endforelse
            <p class="mt-3 text-xs text-encre-discrete">
                La quantité calculée vient des effectifs et de l'estimation par taille. Un ajustement s'y ajoute, garde son
                motif et sa date, et ne l'efface pas.
            </p>
        </x-panneau>
    </div>
</div>
