@php
    use Illuminate\Support\Number;
@endphp

<div>
    <x-entete-page titre="Écoles et effectifs" sous-titre="Effectifs par école, base de couleurs et tenue des filles" />

    <div class="mb-4 grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
        <x-panneau titre="Écoles">
            @if ($lecture->ecoles === [])
                <p class="text-encre-discrete">
                    @if ($peutAjouter)
                        Aucune école pour l'instant : ajoutez la première avec le formulaire.
                    @else
                        Aucune école pour l'instant.
                    @endif
                </p>
            @else
                <x-tableau legende="Écoles : effectifs, base de couleurs et tenue des filles">
                    <x-slot:entete>
                        <th scope="col">École</th>
                        <th scope="col" class="num">Effectif</th>
                        <th scope="col" class="num">Garçons</th>
                        <th scope="col">Base de couleurs</th>
                        <th scope="col" class="num">Filles</th>
                        <th scope="col">Tenue des filles</th>
                    </x-slot:entete>

                    @foreach ($lecture->ecoles as $ecole)
                        <tr wire:key="ecole-{{ $ecole->id }}">
                            <td><a href="{{ route('ecoles.fiche', $ecole) }}" wire:navigate class="text-accent hover:underline">{{ $ecole->nom }}</a></td>
                            <td class="num">{{ Number::format($ecole->effectif()) }}</td>
                            <td class="num">{{ Number::format($ecole->effectif_garcons) }}</td>
                            {{-- Le code et les deux couleurs ; le libellé complet est au survol et dans « Bases de couleurs ». --}}
                            <td class="whitespace-nowrap" title="{{ $ecole->base->libelle() }}">
                                <span class="font-semibold">{{ $ecole->base->code }}</span>
                                <x-pastille :couleur="$ecole->base->couleurChemise->hex" class="ml-1" />
                                <x-pastille :couleur="$ecole->base->couleurSecondaire->hex" />
                                <span class="sr-only">{{ $ecole->base->libelle() }}</span>
                            </td>
                            <td class="num">{{ Number::format($ecole->effectif_filles) }}</td>
                            <td><x-etiquette>{{ $ecole->tenue_filles->libelle() }}</x-etiquette></td>
                        </tr>
                    @endforeach

                    <x-slot:total>
                        <td>Total</td>
                        <td class="num">{{ Number::format($lecture->effectif()) }}</td>
                        <td class="num">{{ Number::format($lecture->garcons) }}</td>
                        <td></td>
                        <td class="num">{{ Number::format($lecture->filles) }}</td>
                        <td></td>
                    </x-slot:total>
                </x-tableau>
            @endif
        </x-panneau>

        <x-panneau titre="Ajouter une école">
            @if (! $peutAjouter)
                <p class="text-encre-discrete">L'ajout d'une école est réservé à l'administrateur.</p>
            @elseif ($lecture->bases === [])
                <p class="text-encre-discrete">
                    Aucune base de couleurs : créez-en une d'abord sur l'écran
                    <a href="{{ route('combinaisons') }}" wire:navigate class="text-accent hover:underline">Combinaisons</a>.
                </p>
            @else
                <form wire:submit="ajouter" class="space-y-3">
                    <x-champ pour="nom" libelle="Nom de l'école">
                        <input id="nom" type="text" autocomplete="off" class="champ" wire:model="nom">
                    </x-champ>

                    <div class="grid grid-cols-2 gap-3">
                        <x-champ pour="garcons" libelle="Garçons">
                            <input id="garcons" type="text" inputmode="numeric" autocomplete="off" class="champ" wire:model="garcons">
                        </x-champ>
                        <x-champ pour="filles" libelle="Filles">
                            <input id="filles" type="text" inputmode="numeric" autocomplete="off" class="champ" wire:model="filles">
                        </x-champ>
                    </div>
                    @error('effectifs')
                        <p class="-mt-1 text-xs text-danger-texte">{{ $message }}</p>
                    @enderror

                    <x-champ pour="baseId" libelle="Base de couleurs">
                        <select id="baseId" class="champ" wire:model="baseId">
                            <option value="">Choisir une base</option>
                            @foreach ($lecture->bases as $ligne)
                                <option value="{{ $ligne->base->id }}" wire:key="choix-base-{{ $ligne->base->id }}">{{ $ligne->base->code }} · {{ $ligne->base->libelle() }}</option>
                            @endforeach
                        </select>
                    </x-champ>

                    <x-champ pour="tenue" libelle="Tenue des filles">
                        <select id="tenue" class="champ" wire:model="tenue">
                            <option value="">Choisir une tenue</option>
                            @foreach ($tenues as $choix)
                                <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                            @endforeach
                        </select>
                    </x-champ>

                    <x-bouton wire:loading.attr="disabled" wire:target="ajouter">
                        <span wire:loading.remove wire:target="ajouter">Ajouter</span>
                        <span wire:loading wire:target="ajouter">Envoi…</span>
                    </x-bouton>

                    @if ($retour)
                        <output class="block rounded-lg bg-succes-fond px-3 py-2 text-sm text-succes-texte">{{ $retour }}</output>
                    @endif
                </form>
            @endif
        </x-panneau>
    </div>

    <div class="grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(300px,1fr))]">
        <x-panneau titre="Bases de couleurs">
            @forelse ($lecture->bases as $ligne)
                @php
                    $ecolesDeLaBase = $ligne->ecoles === []
                        ? 'Aucune école'
                        : implode(', ', array_map(fn ($ecole) => $ecole->nom, $ligne->ecoles));
                @endphp
                <x-ligne wire:key="base-{{ $ligne->base->id }}">
                    <span class="font-semibold">{{ $ligne->base->code }}</span>
                    <span class="ml-2"><x-pastille :couleur="$ligne->base->couleurChemise->hex" class="mr-1" /><x-pastille :couleur="$ligne->base->couleurSecondaire->hex" class="mr-1.5" />{{ $ligne->base->libelle() }}</span>
                    <span class="block text-xs text-encre-discrete">{{ $ecolesDeLaBase }}</span>
                </x-ligne>
            @empty
                <p class="text-encre-discrete">Aucune base de couleurs.</p>
            @endforelse
            <p class="mt-3 text-xs text-encre-discrete">Chemise de la couleur 1 ; col, culotte, jupe et robe de la couleur 2.</p>
        </x-panneau>

        <x-panneau titre="Pièces partagées entre écoles">
            @forelse ($lecture->piecesPartagees as $i => $partagee)
                <x-ligne wire:key="partagee-{{ $partagee->piece->id }}">
                    {{ $libelles[$i] }}
                    <span class="block text-xs text-encre-discrete">{{ $partagee->piece->reference }}</span>
                    <x-slot:fin>
                        <x-etiquette>{{ implode(', ', array_map(fn ($ecole) => $ecole->nom, $partagee->ecoles)) }}</x-etiquette>
                    </x-slot:fin>
                </x-ligne>
            @empty
                <p class="text-encre-discrete">Aucune pièce partagée : chaque pièce n'est portée que par une école.</p>
            @endforelse
            <p class="mt-3 text-xs text-encre-discrete">
                Dans une école où les filles portent la jupe, filles et garçons ont la même chemise. Une culotte avec
                bandes est une pièce distincte.
            </p>
        </x-panneau>
    </div>
</div>
