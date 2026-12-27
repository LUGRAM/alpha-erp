<?php

use App\Domain\LectureService;
use App\Enums\DetailCol;
use App\Enums\MotifAjustement;
use App\Enums\TypeMouvement;
use App\Livewire\Combinaisons;
use App\Livewire\Finitions;
use App\Livewire\Planification;
use App\Livewire\Stock;
use App\Livewire\TableauDeBord;
use App\Models\Mouvement;
use App\Models\Piece;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Livewire\Livewire;

/**
 * Recette du web (phase 7) : le scénario de seed-data.md de bout en bout, saisi dans les écrans et par le
 * rôle qui en a le droit. Les services ont leurs propres tests ; ici, c'est l'enchaînement qui compte.
 */
it('déroule le scénario de recette dans les écrans', function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    $atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
    $admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $robe = 'ROB-GRI-DET-AZU-DEV';

    $remplir = fn ($ecran, string $reference, string $taille, TypeMouvement $type, int $quantite) => $ecran
        ->set('type', $type->value)
        ->set('pieceId', pieceParReference($reference)->id)
        ->set('tailleId', tailleParCode($taille)->id)
        ->set('quantite', (string) $quantite);
    $cumuls = fn (int $recu, int $stocke) => ['recu' => $recu, 'stocke' => $stocke, 'enFinitions' => $recu - $stocke];

    // 1. Entrée en finitions de 30.
    $finitions = Livewire::actingAs($atelier)->test(Finitions::class);
    $remplir($finitions, $robe, 'N2', TypeMouvement::EntreeFinitions, 30)->call('enregistrer')->assertHasNoErrors();
    expect(cumulsDeLaCase($robe, 'N2'))->toBe($cumuls(30, 0));

    // 2. Stockage de 20 : couverture N2 = 20/106.
    $cle = $finitions->get('clientUuid');
    $remplir($finitions, $robe, 'N2', TypeMouvement::Stockage, 20)->call('enregistrer')->assertHasNoErrors();
    $case = app(LectureService::class)->bilan()->ligne($robe)->cases['N2'];
    expect(cumulsDeLaCase($robe, 'N2'))->toBe($cumuls(30, 20))
        ->and([$case->stocke, $case->planifie])->toBe([20, 106]);

    // 3. Stockage de 15 : refusé, 10 disponibles, rien d'enregistré.
    $remplir($finitions, $robe, 'N2', TypeMouvement::Stockage, 15)->call('enregistrer')
        ->assertHasErrors('refus')
        ->assertSee('Stockage de 15 refusé : 10 seulement en finitions');
    expect(Mouvement::count())->toBe(2);

    // 4. Renvoi du mouvement 2 avec la même clé : le mouvement existant revient, rien n'est créé.
    $renvoi = Livewire::actingAs($atelier)->test(Finitions::class)->set('clientUuid', $cle);
    $remplir($renvoi, $robe, 'N2', TypeMouvement::Stockage, 20)->call('enregistrer')
        ->assertHasNoErrors()
        ->assertSee('Déjà enregistré');
    expect(Mouvement::count())->toBe(2)
        ->and(cumulsDeLaCase($robe, 'N2'))->toBe($cumuls(30, 20));

    // 5. Entrée de 60 pour 54 planifiées : acceptée, avec une alerte de 6.
    $remplir($finitions, 'CUL-MRO', 'N3', TypeMouvement::EntreeFinitions, 60)->call('enregistrer')
        ->assertHasNoErrors()
        ->assertSee('60 reçues pour 54 planifiées (+6)');
    Livewire::actingAs($atelier)->test(TableauDeBord::class)
        ->assertSee('Culotte marron, N°3 : 6 pièces reçues au-dessus du planifié');

    // 6. L'administrateur ajuste à 60 : plus de dépassement, total 221.
    Livewire::actingAs($admin)->test(Planification::class)
        ->set('pieceId', pieceParReference('CUL-MRO')->id)
        ->set('tailleId', tailleParCode('N3')->id)
        ->set('nouvelleQuantite', '60')
        ->set('motif', MotifAjustement::MesuresReelles->value)
        ->call('ajuster')
        ->assertHasNoErrors()
        ->assertSee('54 → 60 (+6)');
    expect(app(LectureService::class)->bilan()->ligne('CUL-MRO')->total()->planifie)->toBe(221);
    Livewire::actingAs($admin)->test(TableauDeBord::class)->assertDontSee('au-dessus du planifié');
    Livewire::actingAs($admin)->test(Stock::class)->assertSee('Robe grise, détails bleu azur, devant avec col, N°2');

    // 7. Base MAY/GRI : CUL-GRI est réutilisée, et JUP-GRI aussi, car B1 l'a déjà générée (domain.md section 3).
    $avant = Piece::pluck('reference')->all();
    Livewire::actingAs($admin)->test(Combinaisons::class)
        ->set('couleurChemiseId', couleurDeCode('MAY')->id)
        ->set('couleurSecondaireId', couleurDeCode('GRI')->id)
        ->set('detailCol', DetailCol::Col->value)
        ->call('creer')
        ->assertHasNoErrors();
    expect(Piece::whereNotIn('reference', $avant)->orderBy('reference')->pluck('reference')->all())
        ->toBe(['CHE-MAY-COL-GRI', 'ROB-GRI-DET-MAY-DER', 'ROB-GRI-DET-MAY-DEV']);
});
