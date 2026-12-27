@php
    use App\Enums\TypePiece;
    use App\Livewire\TableauDeBord;
    use Illuminate\Support\Number;

    $total = $tableau->total;
    $limite = TableauDeBord::ALERTES_AFFICHEES;

    $couvertures = array_slice($tableau->alertesCouverture, 0, $limite);
    $couverturesEnPlus = count($tableau->alertesCouverture) - count($couvertures);
    $depassements = array_slice($tableau->depassements, 0, $limite);
    $depassementsEnPlus = count($tableau->depassements) - count($depassements);

    $limiteStock = $tableau->cadences->dateLimiteStock;
    $jour = fn ($date) => $date->translatedFormat('j M Y');
    $noteDesJours = $limiteStock
        ? 'avant la date limite de stock, '.$jour($limiteStock)
        : 'date limite de stock à renseigner';
    if ($tableau->rentreeDesClasses) {
        $noteDesJours .= ' ; rentrée des classes : '.$jour($tableau->rentreeDesClasses);
    }

    $pieces = fn (int $nombre) => Number::format($nombre).' '.($nombre <= 1 ? 'pièce' : 'pièces');
@endphp

<div>
    <x-entete-page titre="Tableau de bord" sous-titre="Rentrée 2027-2028, finitions et stock" />

    <div class="mb-4 grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(170px,1fr))]">
        <x-indicateur
            libelle="Pièces stockées"
            :valeur="$total->stocke"
            :progression="$total->couverturePourcent() ?? 0"
            :note="'sur '.Number::format($total->planifie).' prévues'"
        />
        <x-indicateur
            libelle="Charge restante"
            :valeur="$total->chargeRestante()"
            :note="'pièces à stocker, dont '.Number::format($total->enFinitions()).' en finitions'"
        />
        <x-indicateur-stockage :cadences="$tableau->cadences" />
        <x-indicateur
            libelle="Jours travaillés restants"
            :valeur="$tableau->cadences->joursTravaillesRestants ?? '–'"
            :note="$noteDesJours"
        />
        <x-indicateur
            libelle="Effectif total"
            :valeur="$tableau->effectifTotal"
            :note="'élèves, '.Number::format($tableau->nombreEcoles).' '.($tableau->nombreEcoles <= 1 ? 'école' : 'écoles')"
        />
    </div>

    <div class="grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(340px,1fr))]">
        <x-panneau titre="Avancement par type de pièce">
            @if ($total->planifie === 0)
                <p class="text-encre-discrete">
                    Aucune pièce planifiée pour l'instant : l'avancement apparaît dès que les écoles sont planifiées.
                </p>
            @else
                <div class="space-y-4">
                    @foreach (TypePiece::cases() as $type)
                        @php $bilan = $tableau->parType[$type->value]; @endphp
                        <div wire:key="type-{{ $type->value }}">
                            <div class="mb-1.5 flex justify-between gap-3">
                                <span>{{ $type->libellePluriel() }}</span>
                                <span class="text-xs tabular-nums text-encre-discrete">
                                    {{ Number::format($bilan->stocke) }} / {{ Number::format($bilan->planifie) }}
                                </span>
                            </div>
                            <x-barre :valeur="$bilan->couverturePourcent() ?? 0" :libelle="$type->libellePluriel().' stockées'" />
                        </div>
                    @endforeach
                </div>
            @endif
        </x-panneau>

        <x-panneau titre="Alertes">
            @foreach ($couvertures as $alerte)
                <x-ligne wire:key="couverture-{{ $alerte->piece->id }}">
                    {{ $libelles[$alerte->piece->id] }} : {{ Number::percentage($alerte->pourcent) }} stockées
                    <x-slot:fin><x-etiquette variante="alerte">Couverture</x-etiquette></x-slot:fin>
                </x-ligne>
            @endforeach
            @if ($couverturesEnPlus > 0)
                <x-ligne>
                    <a href="{{ route('stock') }}" wire:navigate class="text-accent hover:underline">
                        Et {{ $couverturesEnPlus }} {{ $couverturesEnPlus === 1 ? 'autre pièce' : 'autres pièces' }} sous {{ Number::percentage($tableau->seuilCouvertureFaible) }} : voir le stock
                    </a>
                </x-ligne>
            @endif

            @foreach ($depassements as $depassement)
                <x-ligne wire:key="depassement-{{ $depassement->piece->id }}-{{ $depassement->taille->id }}">
                    {{ $libelles[$depassement->piece->id] }}, {{ $depassement->taille->libelle() }} : {{ $pieces($depassement->excedent) }} {{ $depassement->excedent <= 1 ? 'reçue' : 'reçues' }} au-dessus du planifié
                    <x-slot:fin><x-etiquette variante="alerte">Dépassement</x-etiquette></x-slot:fin>
                </x-ligne>
            @endforeach
            @if ($depassementsEnPlus > 0)
                <x-ligne>
                    <a href="{{ route('planification') }}" wire:navigate class="text-accent hover:underline">
                        Et {{ $depassementsEnPlus }} {{ $depassementsEnPlus === 1 ? 'autre dépassement' : 'autres dépassements' }} : voir la planification
                    </a>
                </x-ligne>
            @endif

            @if ($tableau->alertesCouverture === [] && $tableau->depassements === [])
                <p class="text-encre-discrete">
                    Aucune alerte : aucune pièce sous {{ Number::percentage($tableau->seuilCouvertureFaible) }} de couverture, aucun dépassement du planifié.
                </p>
            @endif
        </x-panneau>
    </div>
</div>
