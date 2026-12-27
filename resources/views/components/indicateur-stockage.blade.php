{{--
    Carte « Stockage » : la cadence de stockage (pièces par jour travaillé, arrondie) et, en note, la cadence
    requise pour finir avant la date limite de stock, arrondie au-dessus (129,2 par jour demandent 130 pièces).
    Partagée par le Tableau de bord et la page Finitions, qui lisent les mêmes Cadences.
    <x-indicateur-stockage :cadences="$lecture->cadences" />
--}}
@props(['cadences'])

@php
    $note = match (true) {
        $cadences->requise !== null => 'pièces par jour, cadence requise '.\Illuminate\Support\Number::format((int) ceil($cadences->requise)),
        $cadences->dateLimiteStock === null => 'pièces par jour ; cadence requise : date limite de stock à renseigner',
        default => 'pièces par jour ; la date limite de stock est atteinte',
    };
@endphp

<x-indicateur {{ $attributes }} libelle="Stockage" :valeur="(int) round($cadences->stockage)" :note="$note" />
