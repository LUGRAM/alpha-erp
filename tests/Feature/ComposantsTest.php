<?php

/*
 * Composants Blade partagés des écrans (phase 5) : ce qu'ils promettent à la phase 6.
 */

it('rend un tableau avec en-tête, lignes et ligne de total', function () {
    $this->blade(<<<'BLADE'
        <x-tableau legende="Stock par pièce">
            <x-slot:entete><th>Pièce</th><th class="num">Planifié</th></x-slot:entete>
            <tr><td>Culotte grise</td><td class="num">520</td></tr>
            <x-slot:total><td>Total</td><td class="num">4 535</td></x-slot:total>
        </x-tableau>
        BLADE)
        ->assertSee('<caption class="sr-only">Stock par pièce</caption>', false)
        ->assertSeeInOrder(['<thead>', 'Pièce', '</thead>', '<tbody>', 'Culotte grise', '</tbody>', '<tfoot>', 'Total', '4 535', '</tfoot>'], false)
        ->assertSee('class="tableau"', false);
});

it('omet l\'en-tête et la ligne de total quand ils ne sont pas fournis', function () {
    $this->blade('<x-tableau><tr><td>Seule ligne</td></tr></x-tableau>')
        ->assertDontSee('<thead>', false)
        ->assertDontSee('<tfoot>', false)
        ->assertDontSee('<caption', false);
});

it('donne à chaque variante d\'étiquette ses couleurs', function (string $variante, string $classes) {
    $this->blade('<x-etiquette :variante="$variante">22 %</x-etiquette>', ['variante' => $variante])
        ->assertSee($classes, false)
        ->assertSee('22 %');
})->with([
    'neutre' => ['neutre', 'bg-piste text-encre-douce'],
    'alerte' => ['alerte', 'bg-alerte-fond text-alerte-texte'],
    'succes' => ['succes', 'bg-succes-fond text-succes-texte'],
    'danger' => ['danger', 'bg-danger-fond text-danger-texte'],
]);

it('refuse une variante d\'étiquette inconnue', function () {
    expect(fn () => (string) $this->blade('<x-etiquette variante="rouge">x</x-etiquette>'))
        ->toThrow(Exception::class, "Variante d'étiquette inconnue : rouge");
});

it('ramène la barre de progression entre 0 et 100', function (float $valeur, string $attendu) {
    $this->blade('<x-barre :valeur="$valeur" libelle="Couverture" />', ['valeur' => $valeur])
        ->assertSee('aria-valuenow="'.$attendu.'"', false)
        ->assertSee('width: '.$attendu.'%', false)
        ->assertSee('aria-label="Couverture"', false);
})->with([
    'au-dessus de 100' => [140, '100'],
    'négative' => [-5, '0'],
    'ordinaire' => [47, '47'],
]);

it('formate une valeur entière d\'indicateur à la française', function () {
    $this->blade('<x-indicateur libelle="Pièces stockées" :valeur="2140" :progression="47" note="sur 4 535 prévues" />')
        ->assertSee("2\u{202F}140")
        ->assertSee('Pièces stockées')
        ->assertSee('sur 4 535 prévues')
        ->assertSee('role="progressbar"', false);
});

it('affiche telle quelle une valeur d\'indicateur déjà rédigée', function () {
    $this->blade('<x-indicateur libelle="Couverture" valeur="47 %" />')
        ->assertSee('47 %')
        ->assertDontSee('role="progressbar"', false);
});

it('n\'accepte dans une pastille qu\'une couleur hexadécimale', function () {
    $this->blade('<x-pastille couleur="#3A9AD9" nom="Bleu azur" />')
        ->assertSee('background-color: #3A9AD9', false)
        ->assertSee('aria-label="Bleu azur"', false);

    $this->blade('<x-pastille couleur="red; background-image: url(x)" />')
        ->assertDontSee('style=', false)
        ->assertDontSee('url(x)', false);
});

it('relie le libellé au champ et montre son erreur de validation', function () {
    $this->withViewErrors(['quantite' => 'La quantité doit être positive.'])
        ->blade(<<<'BLADE'
            <x-champ pour="quantite" libelle="Quantité" aide="Nombre de pièces.">
                <input id="quantite" class="champ">
            </x-champ>
            BLADE)
        ->assertSee('<label for="quantite" class="libelle">Quantité</label>', false)
        ->assertSee('Nombre de pièces.')
        ->assertSee('La quantité doit être positive.');
});

it('lit l\'erreur sous une autre clé quand on la précise', function () {
    $this->withViewErrors(['repartition.N0' => 'Deux décimales au plus.'])
        ->blade('<x-champ pour="repartition-N0" libelle="N°0" erreur="repartition.N0"><input id="repartition-N0"></x-champ>')
        ->assertSee('Deux décimales au plus.');
});

it('pose l\'en-tête d\'écran avec son fil d\'Ariane et ses actions', function () {
    $this->blade(<<<'BLADE'
        <x-entete-page titre="École D" sous-titre="Base B4, filles en jupe">
            <x-slot:fil><a href="/ecoles">Écoles et effectifs</a></x-slot:fil>
            <x-etiquette>Action</x-etiquette>
        </x-entete-page>
        BLADE)
        ->assertSeeInOrder(['Fil d', 'Écoles et effectifs', '<h1', 'École D', 'Base B4, filles en jupe', 'Action'], false);
});

it('fait d\'un bouton un envoi de formulaire par défaut', function () {
    $this->blade('<x-bouton>Enregistrer</x-bouton>')->assertSee('type="submit"', false);
    $this->blade('<x-bouton type="button">Annuler</x-bouton>')->assertSee('type="button"', false);
});
