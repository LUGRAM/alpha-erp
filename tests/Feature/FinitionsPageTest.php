<?php

use App\Domain\LectureService;
use App\Domain\LibellePiece;
use App\Enums\Role;
use App\Enums\TypeMouvement;
use App\Livewire\Finitions;
use App\Models\Mouvement;
use App\Models\Piece;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Écran Finitions (phase 6) : chiffres des services, formulaire des deux mouvements, refus du stockage
 * avec la quantité disponible, alerte de dépassement, aucun doublon sur double envoi.
 */
beforeEach(function () {
    $this->withoutVite();
});

/** Le formulaire rempli pour une pièce et une taille. */
function formulaireFinitions(User $user, TypeMouvement $type, string $reference, string $taille, int|string $quantite): Testable
{
    return Livewire::actingAs($user)
        ->test(Finitions::class)
        ->set('type', $type->value)
        ->set('pieceId', pieceParReference($reference)->id)
        ->set('tailleId', tailleParCode($taille)->id)
        ->set('quantite', $quantite);
}

// --- Libellés des pièces -------------------------------------------------------------------------

it('nomme les pièces des bases de démonstration en clair, avec l\'accord des couleurs', function (string $reference, string $libelle) {
    $this->seed(DatabaseSeeder::class);

    expect(app(LibellePiece::class)->pour(pieceParReference($reference)))->toBe($libelle);
})->with([
    ['CHE-AZU-COL-GRI', 'Chemise bleu azur, col gris'],
    ['CHE-BEI-CRA-MRO', 'Chemise beige, cravate marron'],
    ['CUL-GRI', 'Culotte grise'],
    ['CUL-MAR-BAN-AZU', 'Culotte bleu marine, bandes bleu azur'],
    ['JUP-MAR', 'Jupe bleu marine'],
    ['ROB-GRI-DET-AZU-DEV', 'Robe grise, détails bleu azur, devant avec col'],
    ['ROB-MRO-DET-BEI-DER', 'Robe marron, détails beiges, derrière sans col'],
]);

it('accorde une couleur simple et laisse invariables les noms composés et les noms de choses', function () {
    expect(LibellePiece::accorder('Gris', feminin: true))->toBe('grise')
        ->and(LibellePiece::accorder('Gris', pluriel: true))->toBe('gris')
        ->and(LibellePiece::accorder('Gris', feminin: true, pluriel: true))->toBe('grises')
        ->and(LibellePiece::accorder('Blanc', feminin: true))->toBe('blanche')
        ->and(LibellePiece::accorder('Violet', feminin: true))->toBe('violette')
        ->and(LibellePiece::accorder('Noir', feminin: true, pluriel: true))->toBe('noires')
        ->and(LibellePiece::accorder('Rouge', feminin: true))->toBe('rouge')
        ->and(LibellePiece::accorder('Rouge', pluriel: true))->toBe('rouges')
        ->and(LibellePiece::accorder('Marron', feminin: true, pluriel: true))->toBe('marron')
        ->and(LibellePiece::accorder('Bleu marine', feminin: true, pluriel: true))->toBe('bleu marine');
});

// --- Lecture -------------------------------------------------------------------------------------

describe('avec les données de démonstration', function () {
    beforeEach(function () {
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
        $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
    });

    it('affiche le bilan par pièce des services, avec les libellés de la maquette', function () {
        jouerScenarioDeRecette();

        $this->actingAs($this->atelier)
            ->get(route('finitions'))
            ->assertOk()
            ->assertSeeInOrder(['En finitions', 'Stockées', 'Reste à recevoir', 'Stockage'])
            ->assertSeeInOrder(['Pièce', 'Planifié', 'Reçu en finitions', 'En finitions', 'Stocké'])
            ->assertSee('Robe grise, détails bleu azur, devant avec col')
            ->assertSee('ROB-GRI-DET-AZU-DEV')
            ->assertSee(Number::format(app(LectureService::class)->bilan()->total()->planifie))
            ->assertSee('Enregistrer')
            ->assertSee('Derniers mouvements');
    });

    it('liste les derniers mouvements du plus récent au plus ancien, sans leur auteur', function () {
        saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::EntreeFinitions, 30);
        saisir('JUP-MAR', 'N5', TypeMouvement::EntreeFinitions, 25);
        saisir('JUP-MAR', 'N5', TypeMouvement::Stockage, 25);

        $this->actingAs($this->admin)
            ->get(route('finitions'))
            ->assertSeeInOrder([
                'Derniers mouvements',
                'Jupe bleu marine, N°5', 'Finitions → Stock',
                'Jupe bleu marine, N°5', 'Entrée en finitions',
                'Robe grise, détails bleu azur, devant avec col, N°2', 'Entrée en finitions',
            ])
            ->assertDontSee('Aucun mouvement enregistré.')
            ->assertDontSee($this->atelier->name);
    });

    it('montre l\'état vide des derniers mouvements', function () {
        $this->actingAs($this->atelier)
            ->get(route('finitions'))
            ->assertSee('Aucun mouvement enregistré.');
    });

    // --- Formulaire ------------------------------------------------------------------------------

    it('enregistre une entrée en finitions, confirme, et prépare une nouvelle clé', function () {
        $formulaire = formulaireFinitions($this->atelier, TypeMouvement::EntreeFinitions, 'ROB-GRI-DET-AZU-DEV', 'N2', '30');
        $cle = $formulaire->get('clientUuid');

        $formulaire->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('quantite', null)
            ->assertSet('retour.variante', 'succes')
            ->assertSee('Enregistré : Entrée en finitions, Robe grise, détails bleu azur, devant avec col, N°2, +30.');

        $mouvement = Mouvement::sole();
        expect($mouvement->client_uuid)->toBe($cle)
            ->and($mouvement->quantite)->toBe(30)
            ->and($mouvement->type)->toBe(TypeMouvement::EntreeFinitions)
            ->and($formulaire->get('clientUuid'))->not->toBe($cle)
            ->and(Str::isUuid($formulaire->get('clientUuid')))->toBeTrue()
            ->and(cumulsDeLaCase('ROB-GRI-DET-AZU-DEV', 'N2'))->toBe(['recu' => 30, 'stocke' => 0, 'enFinitions' => 30]);
    });

    it('refuse un stockage au-delà de l\'en-finitions et affiche la quantité disponible (seed-data, étape 3)', function () {
        saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::EntreeFinitions, 30);
        saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 20);

        $formulaire = formulaireFinitions($this->atelier, TypeMouvement::Stockage, 'ROB-GRI-DET-AZU-DEV', 'N2', '15');
        $cle = $formulaire->get('clientUuid');

        $formulaire->call('enregistrer')
            ->assertHasErrors('refus')
            ->assertSee('Stockage de 15 refusé : 10 seulement en finitions pour Robe grise, détails bleu azur, devant avec col, N°2.')
            ->assertSet('quantite', '15')
            ->assertSet('clientUuid', $cle)
            ->assertSet('retour', null);

        expect(Mouvement::count())->toBe(2)
            ->and(cumulsDeLaCase('ROB-GRI-DET-AZU-DEV', 'N2'))->toBe(['recu' => 30, 'stocke' => 20, 'enFinitions' => 10]);
    });

    it('ne crée pas de doublon quand le même formulaire est envoyé deux fois', function () {
        $formulaire = formulaireFinitions($this->atelier, TypeMouvement::EntreeFinitions, 'CUL-GRI', 'N3', '8');
        $cle = $formulaire->get('clientUuid');

        $formulaire->call('enregistrer')->assertHasNoErrors();

        // Le second envoi part avec la même clé, comme un renvoi après coupure dont la réponse s'est perdue.
        $formulaire->set('clientUuid', $cle)->set('quantite', '8')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('retour.variante', 'neutre')
            ->assertSee('Déjà enregistré : Entrée en finitions, Culotte grise, N°3, +8.');

        expect(Mouvement::count())->toBe(1)
            ->and(cumulsDeLaCase('CUL-GRI', 'N3'))->toBe(['recu' => 8, 'stocke' => 0, 'enFinitions' => 8]);
    });

    it('ne crée pas de doublon sur un stockage renvoyé, même s\'il épuise l\'en-finitions', function () {
        saisir('CUL-GRI', 'N3', TypeMouvement::EntreeFinitions, 8);

        $formulaire = formulaireFinitions($this->atelier, TypeMouvement::Stockage, 'CUL-GRI', 'N3', '8');
        $cle = $formulaire->get('clientUuid');
        $formulaire->call('enregistrer')->assertHasNoErrors();

        $formulaire->set('clientUuid', $cle)->set('quantite', '8')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('retour.variante', 'neutre');

        expect(Mouvement::where('type', TypeMouvement::Stockage->value)->count())->toBe(1);
    });

    it('accepte une entrée au-dessus du planifié et affiche l\'alerte de dépassement', function () {
        // Planifié de ROB-GRI-DET-AZU-DEV N°2 : 106 (seed-data.md).
        formulaireFinitions($this->atelier, TypeMouvement::EntreeFinitions, 'ROB-GRI-DET-AZU-DEV', 'N2', '110')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('retour.variante', 'alerte')
            ->assertSee('Enregistré, avec un dépassement du planifié : Robe grise, détails bleu azur, devant avec col, N°2, 110 reçues pour 106 planifiées (+4).')
            ->assertSee('+110, dépassement');

        expect(Mouvement::count())->toBe(1);
    });

    it('valide la forme de la saisie sans rien enregistrer', function (array $saisie, string $champ) {
        $formulaire = Livewire::actingAs($this->atelier)->test(Finitions::class);
        foreach ($saisie as $propriete => $valeur) {
            $formulaire->set($propriete, $valeur);
        }

        $formulaire->call('enregistrer')->assertHasErrors($champ);

        expect(Mouvement::count())->toBe(0);
    })->with([
        'pièce manquante' => [['tailleId' => 1, 'quantite' => '5'], 'pieceId'],
        'taille manquante' => [['pieceId' => 1, 'quantite' => '5'], 'tailleId'],
        'quantité manquante' => [['pieceId' => 1, 'tailleId' => 1], 'quantite'],
        'quantité nulle' => [['pieceId' => 1, 'tailleId' => 1, 'quantite' => '0'], 'quantite'],
        'quantité non entière' => [['pieceId' => 1, 'tailleId' => 1, 'quantite' => 'trente'], 'quantite'],
        'mouvement inconnu' => [['type' => 'COUPE', 'pieceId' => 1, 'tailleId' => 1, 'quantite' => '5'], 'type'],
        'pièce inconnue' => [['pieceId' => 999999, 'tailleId' => 1, 'quantite' => '5'], 'pieceId'],
    ]);

    it('ouvre la saisie à l\'administrateur comme à l\'atelier', function (string $email) {
        formulaireFinitions(User::where('email', $email)->firstOrFail(), TypeMouvement::EntreeFinitions, 'JUP-MAR', 'N1', '5')
            ->call('enregistrer')
            ->assertHasNoErrors();

        expect(Mouvement::count())->toBe(1);
    })->with(['admin@alpha-erp.test', 'atelier@alpha-erp.test']);

    it('ne propose que les deux mouvements à l\'atelier', function () {
        Livewire::actingAs($this->atelier)
            ->test(Finitions::class)
            ->assertSeeHtml('value="ENTREE_FINITIONS"')
            ->assertSeeHtml('value="STOCKAGE"')
            ->assertSee('Finitions → Stock')
            ->assertDontSeeHtml('value="CORRECTION"');
    });

    it('affiche l\'en-finitions de la case dès que la pièce et la taille sont choisies', function () {
        saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::EntreeFinitions, 30);
        saisir('ROB-GRI-DET-AZU-DEV', 'N2', TypeMouvement::Stockage, 20);

        Livewire::actingAs($this->atelier)->test(Finitions::class)
            ->set('pieceId', pieceParReference('ROB-GRI-DET-AZU-DEV')->id)
            ->assertDontSeeHtml('case-choisie')
            ->set('tailleId', tailleParCode('N2')->id)
            ->assertSeeHtml('En finitions : <span class="font-semibold">10</span>')
            ->assertSee('Planifié 106, reçu 30, stocké 20')
            ->set('tailleId', tailleParCode('N3')->id)
            ->assertSee('Planifié 132, reçu 0, stocké 0')
            // Une pièce sans planifié ni mouvement n'est pas dans le tableau : la case vaut zéro.
            ->set('pieceId', pieceParReference('JUP-GRI')->id)
            ->assertSee('Planifié 0, reçu 0, stocké 0');
    });

    it('masque les pièces sans planifié ni mouvement, sauf demande', function () {
        Livewire::actingAs($this->atelier)->test(Finitions::class)
            ->assertDontSee('JUP-GRI')
            ->assertSee('Afficher aussi les pièces sans planifié ni mouvement')
            ->set('toutes', true)
            ->assertSee('JUP-GRI');
    });
});

// --- États vides ---------------------------------------------------------------------------------

it('montre les états vides quand rien n\'est encore créé', function () {
    $user = User::factory()->create(['role' => Role::Atelier]);

    expect(Piece::count())->toBe(0);

    $this->actingAs($user)
        ->get(route('finitions'))
        ->assertOk()
        ->assertSee('Aucune pièce planifiée ni reçue')
        ->assertSee('Aucune pièce à saisir')
        ->assertSee('Aucun mouvement enregistré.')
        ->assertDontSee('<form', false);
});
