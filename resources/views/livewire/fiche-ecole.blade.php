@php
    use App\Domain\Lectures\LigneDeTenue;
    use App\Enums\TenueFilles;
    use Illuminate\Support\Number;

    $ecole = $fiche->ecole;
    $base = $ecole->base;
    $noms = fn (array $ecoles) => implode(', ', array_map(fn ($autre) => $autre->nom, $ecoles));
@endphp

<div>
    <x-entete-page :titre="$ecole->nom" :sous-titre="'Base '.$base->code.', '.$ecole->tenue_filles->pourLesFilles()">
        <x-slot:fil>
            <a href="{{ route('ecoles') }}" wire:navigate class="hover:underline">Écoles et effectifs</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">{{ $ecole->nom }}</span>
        </x-slot:fil>
    </x-entete-page>

    <div class="mb-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-indicateur libelle="Effectif" :valeur="$fiche->effectif" />
        <x-indicateur libelle="Garçons" :valeur="$fiche->garcons" />
        <x-indicateur libelle="Filles" :valeur="$fiche->filles" />
        <x-indicateur libelle="Pièces à produire" :valeur="$fiche->piecesAProduire" />
    </div>

    <div class="mb-4 grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(320px,1fr))]">
        <x-panneau :titre="'Tenue, base '.$base->code">
            {{-- Le libellé d'une pièce peut être long : il passe à la ligne, le groupe reste entier. --}}
            <dl>
                <div class="flex items-center justify-between gap-3 border-b border-bordure-legere py-2.5">
                    <dt class="shrink-0">Couleurs</dt>
                    <dd class="min-w-0 text-right"><x-pastille :couleur="$base->couleurChemise->hex" class="mr-1" /><x-pastille :couleur="$base->couleurSecondaire->hex" class="mr-1.5" />{{ $base->libelle() }}</dd>
                </div>
                @foreach ($fiche->tenue as $ligne)
                    <div class="flex items-center justify-between gap-3 border-b border-bordure-legere py-2.5" wire:key="tenue-{{ $ligne->groupe }}-{{ $ligne->piece->id }}">
                        <dt class="shrink-0">{{ $ligne->groupe === LigneDeTenue::GARCONS ? 'Garçons' : 'Filles' }}</dt>
                        <dd class="min-w-0 text-right">{{ $ligne->commeLesGarcons ? 'Même chemise que les garçons' : $libelles->pour($ligne->piece, detaille: true) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-3 text-xs text-encre-discrete">
                @if ($ecole->tenue_filles === TenueFilles::Jupe)
                    Les filles en jupe portent la même chemise que les garçons de l'école.
                @else
                    Les filles en robe ne portent que la robe : ni chemise, ni jupe.
                @endif
            </p>
        </x-panneau>

        <x-panneau titre="Pièces partagées">
            @foreach ($fiche->piecesPartageesDabord() as $piece)
                <x-ligne wire:key="partagee-{{ $piece->piece->id }}">
                    {{ $libelles->pour($piece->piece) }}
                    <x-slot:fin>
                        <x-etiquette>{{ $piece->autresEcoles === [] ? 'Aucune autre école' : $noms($piece->autresEcoles) }}</x-etiquette>
                    </x-slot:fin>
                </x-ligne>
            @endforeach

            @if ($peutModifier && ! $modification)
                <x-bouton type="button" class="mt-4" wire:click="ouvrirModification" wire:loading.attr="disabled" wire:target="ouvrirModification">
                    Modifier l'école
                </x-bouton>
            @endif

            @if ($retour)
                <output class="mt-3 block rounded-lg bg-succes-fond px-3 py-2 text-sm text-succes-texte">{{ $retour }}</output>
            @endif
        </x-panneau>
    </div>

    @if ($peutModifier && $modification)
        <x-panneau titre="Modifier l'école" class="mb-4">
            <form wire:submit="modifier" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
                <div class="space-y-3">
                    <x-champ pour="nom" libelle="Nom de l'école">
                        <input id="nom" type="text" autocomplete="off" class="champ" wire:model="nom">
                    </x-champ>

                    <div class="grid grid-cols-2 gap-3">
                        <x-champ pour="garcons" libelle="Garçons">
                            <input id="garcons" type="text" inputmode="numeric" autocomplete="off" class="champ" wire:model.live.debounce.500ms="garcons">
                        </x-champ>
                        <x-champ pour="filles" libelle="Filles">
                            <input id="filles" type="text" inputmode="numeric" autocomplete="off" class="champ" wire:model.live.debounce.500ms="filles">
                        </x-champ>
                    </div>
                    @error('effectifs')
                        <p class="-mt-1 text-xs text-danger-texte">{{ $message }}</p>
                    @enderror

                    <x-champ pour="baseId" libelle="Base de couleurs">
                        <select id="baseId" class="champ" wire:model.live="baseId">
                            @foreach ($bases as $choix)
                                <option value="{{ $choix->id }}" wire:key="choix-base-{{ $choix->id }}">{{ $choix->code }} · {{ $choix->libelle() }}</option>
                            @endforeach
                        </select>
                    </x-champ>

                    <x-champ pour="tenue" libelle="Tenue des filles">
                        <select id="tenue" class="champ" wire:model.live="tenue">
                            @foreach ($tenues as $choix)
                                <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                            @endforeach
                        </select>
                    </x-champ>

                    @error('modification')
                        <p class="text-xs text-danger-texte">{{ $message }}</p>
                    @enderror

                    <div class="flex flex-wrap gap-2 pt-1">
                        <x-bouton wire:loading.attr="disabled" wire:target="modifier">
                            <span wire:loading.remove wire:target="modifier">Enregistrer</span>
                            <span wire:loading wire:target="modifier">Envoi…</span>
                        </x-bouton>
                        <x-secondary-button wire:click="annulerModification">Annuler</x-secondary-button>
                    </div>
                </div>

                <div aria-live="polite">
                    <h3 class="mb-1 text-sm font-semibold">Ce qui change pour {{ $ecole->nom }}</h3>

                    @if ($apercu === null)
                        <p class="text-encre-discrete">Indiquez les garçons et les filles, en nombres entiers, une base et une tenue.</p>
                    @elseif ($apercu->pieces === [])
                        <p class="text-encre-discrete">Aucune quantité ne change.</p>
                    @else
                        @foreach ($apercu->pieces as $piece)
                            <x-ligne wire:key="change-{{ $piece->piece->id }}">
                                {{ $libelles->pour($piece->piece) }}
                                <span class="block text-xs text-encre-discrete">{{ $piece->piece->reference }}</span>
                                @if ($piece->depassement() > 0)
                                    <span class="mt-1 block text-xs text-alerte-texte">
                                        Déjà reçues en finitions : {{ Number::format($piece->recu) }}, pour un planifié qui passe à {{ Number::format($piece->planifieApres) }}.
                                    </span>
                                @endif
                                <x-slot:fin>
                                    <x-etiquette :variante="$piece->depassement() > 0 ? 'alerte' : 'neutre'">{{ Number::format($piece->avant) }} → {{ Number::format($piece->apres) }}</x-etiquette>
                                </x-slot:fin>
                            </x-ligne>
                        @endforeach

                        <x-ligne class="font-semibold">
                            Pièces à produire
                            <x-slot:fin>{{ Number::format($apercu->piecesAvant) }} → {{ Number::format($apercu->piecesApres) }}</x-slot:fin>
                        </x-ligne>
                        <p class="mt-3 text-xs text-encre-discrete">
                            La planification se recalcule. Les ajustements déjà saisis restent, et les pièces déjà en
                            finitions ou en stock y restent aussi.
                        </p>
                    @endif
                </div>
            </form>
        </x-panneau>
    @endif

    <x-panneau titre="Pièces à produire par taille">
        <x-tableau legende="Pièces à produire pour l'école, par taille">
            <x-slot:entete>
                <th scope="col">Référence</th>
                @foreach ($fiche->tailles as $taille)
                    <th scope="col" class="num">{{ $taille->libelle() }}</th>
                @endforeach
                <th scope="col" class="num">Total</th>
            </x-slot:entete>

            @foreach ($fiche->pieces as $piece)
                <tr wire:key="piece-{{ $piece->piece->id }}">
                    <td>
                        <span class="font-semibold">{{ $piece->piece->reference }}</span>
                        <span class="block text-xs text-encre-discrete">{{ $libelles->pour($piece->piece) }}</span>
                    </td>
                    @foreach ($fiche->tailles as $taille)
                        <td class="num">{{ Number::format($piece->parTaille[$taille->code]) }}</td>
                    @endforeach
                    <td class="num font-semibold">{{ Number::format($piece->total) }}</td>
                </tr>
            @endforeach

            <x-slot:total>
                <td>Total</td>
                @foreach ($fiche->totalParTaille() as $total)
                    <td class="num">{{ Number::format($total) }}</td>
                @endforeach
                <td class="num">{{ Number::format($fiche->piecesAProduire) }}</td>
            </x-slot:total>
        </x-tableau>
    </x-panneau>
</div>
