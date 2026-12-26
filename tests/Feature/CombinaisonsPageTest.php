<?php

use App\Domain\Bases\ReferenceDeBase;
use App\Domain\BaseService;
use App\Domain\LibellePiece;
use App\Enums\DetailCol;
use App\Enums\TypePiece;
use App\Livewire\Combinaisons;
use App\Models\Base;
use App\Models\Couleur;
use App\Models\Piece;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Database\Seeders\CouleurSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * Écran Combinaisons (phase 6) : bases existantes, création d'une base, aperçu des références, règles et
 * palette. Données de démonstration : B1 AZU/GRI, B2 MAY/MAR, B3 BEI/MRO avec cravate, B4 AZU/MAR avec
 * bandes. Une transaction de test annulée ne rend pas ses numéros à la séquence des identifiants : les
 * codes réels varient d'un test à l'autre, les tests les lisent au lieu de les écrire en dur.
 */
function baseDeCouleurs(string $chemise, string $secondaire, DetailCol $detail = DetailCol::Col, bool $bandes = false): ?Base
{
    return Base::where([
        'couleur_chemise_id' => couleurDeCode($chemise)->id,
        'couleur_secondaire_id' => couleurDeCode($secondaire)->id,
        'detail_col' => $detail->value,
        'bandes_culotte' => $bandes,
    ])->first();
}

/** Les références d'un aperçu, chacune avec son statut et les bases qui la produisent déjà. */
function lignesDApercu(array $references): array
{
    return array_map(fn (ReferenceDeBase $reference) => [$reference->piece->reference, $reference->existe, $reference->bases], $references);
}

beforeEach(function () {
    $this->withoutVite();
});

describe('avec les données de démonstration', function () {
    beforeEach(function () {
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
        $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
        $this->service = app(BaseService::class);
        $this->b1 = baseDeCouleurs('AZU', 'GRI');
        $this->b2 = baseDeCouleurs('MAY', 'MAR');
        $this->b3 = baseDeCouleurs('BEI', 'MRO', DetailCol::Cravate);
        $this->b4 = baseDeCouleurs('AZU', 'MAR', bandes: true);
    });

    // --- Service : aperçu, code attribué, création -----------------------------------------------------

    it('annonce les cinq références d\'une nouvelle base, nouvelles ou déjà produites, sans rien écrire', function () {
        $pieces = Piece::count();

        $apercu = $this->service->apercu(couleurDeCode('MAY'), couleurDeCode('GRI'), DetailCol::Col, false);

        expect($apercu->existante)->toBeNull()
            ->and($apercu->code)->toBe($this->service->prochainCode())
            ->and(lignesDApercu($apercu->references))->toBe([
                ['CHE-MAY-COL-GRI', false, []],
                ['CUL-GRI', true, [$this->b1->code]],
                ['JUP-GRI', true, [$this->b1->code]],
                ['ROB-GRI-DET-MAY-DEV', false, []],
                ['ROB-GRI-DET-MAY-DER', false, []],
            ])
            ->and(Base::count())->toBe(4)
            ->and(Piece::count())->toBe($pieces);
    });

    it('nomme toutes les bases qui produisent déjà une référence', function () {
        // AZU/MAR sans bandes : chaque référence existe déjà, chez B2, chez B4 ou chez les deux.
        $apercu = $this->service->apercu(couleurDeCode('AZU'), couleurDeCode('MAR'), DetailCol::Col, false);

        expect($apercu->existante)->toBeNull()
            ->and(lignesDApercu($apercu->references))->toBe([
                ['CHE-AZU-COL-MAR', true, [$this->b4->code]],
                ['CUL-MAR', true, [$this->b2->code]],
                ['JUP-MAR', true, [$this->b2->code, $this->b4->code]],
                ['ROB-MAR-DET-AZU-DEV', true, [$this->b4->code]],
                ['ROB-MAR-DET-AZU-DER', true, [$this->b4->code]],
            ]);
    });

    it('reconnaît une combinaison qui est déjà une base', function () {
        $apercu = $this->service->apercu(couleurDeCode('AZU'), couleurDeCode('GRI'), DetailCol::Col, false);

        expect($apercu->existante?->id)->toBe($this->b1->id)
            ->and($apercu->code)->toBe($this->b1->code)
            ->and(array_column(lignesDApercu($apercu->references), 2))->toBe(array_fill(0, 5, [$this->b1->code]));
    });

    it('donne à la base le code annoncé, sans consommer de code quand la combinaison existe déjà', function () {
        $annonce = $this->service->prochainCode();

        // Recréer les bases existantes (données de démonstration rejouées, double envoi) n'écrit rien et ne
        // consomme aucun numéro : avant la correction, la base suivante recevait B9 après B4.
        $this->seed(BaseSeeder::class);
        $doublon = $this->service->creerAvecBilan([
            'couleur_chemise_id' => couleurDeCode('AZU')->id,
            'couleur_secondaire_id' => couleurDeCode('GRI')->id,
            'detail_col' => DetailCol::Col,
            'bandes_culotte' => false,
        ]);

        expect($doublon->creee)->toBeFalse()
            ->and($doublon->base->id)->toBe($this->b1->id)
            ->and($doublon->nouvelles)->toBe([])
            ->and($this->service->prochainCode())->toBe($annonce);

        $creation = $this->service->creerAvecBilan([
            'couleur_chemise_id' => couleurDeCode('MAY')->id,
            'couleur_secondaire_id' => couleurDeCode('GRI')->id,
            'detail_col' => DetailCol::Col,
            'bandes_culotte' => false,
        ]);

        expect($creation->creee)->toBeTrue()
            ->and($creation->base->code)->toBe($annonce)
            ->and($creation->nouvelles)->toBe(['CHE-MAY-COL-GRI', 'ROB-GRI-DET-MAY-DEV', 'ROB-GRI-DET-MAY-DER'])
            ->and($creation->reutilisees)->toBe(['CUL-GRI', 'JUP-GRI']);
    });

    it('ramène la séquence des bases juste après la dernière base', function () {
        DB::statement("SELECT setval(pg_get_serial_sequence('bases', 'id'), (SELECT MAX(id) FROM bases) + 4)");
        expect($this->service->prochainCode())->toBe('B'.(Base::max('id') + 5));

        (require database_path('migrations/2026_12_25_120000_recaler_la_sequence_des_bases.php'))->up();

        expect($this->service->prochainCode())->toBe('B'.(Base::max('id') + 1));
    });

    // --- Libellés ----------------------------------------------------------------------------------------

    it('décrit les bases, et les chemises avec leurs bandes de manches sur l\'écran Combinaisons', function () {
        $libelles = app(LibellePiece::class);

        expect($this->b1->libelle())->toBe('Bleu azur / gris')
            ->and($this->b2->libelle())->toBe('Bleu maya / bleu marine')
            ->and($this->b3->libelle())->toBe('Beige / marron, cravate')
            ->and($this->b4->libelle())->toBe('Bleu azur / bleu marine, bandes bleu azur')
            ->and((new Base([
                'couleur_chemise_id' => couleurDeCode('BEI')->id,
                'couleur_secondaire_id' => couleurDeCode('MRO')->id,
                'detail_col' => DetailCol::Col,
                'bandes_culotte' => true,
            ]))->libelle())->toBe('Beige / marron, bandes beiges');

        expect($libelles->pour(pieceParReference('CHE-AZU-COL-GRI'), detaille: true))->toBe('Chemise bleu azur, col et bandes de manches gris')
            ->and($libelles->pour(pieceParReference('CHE-BEI-CRA-MRO'), detaille: true))->toBe('Chemise beige, cravate et bandes de manches marron')
            // Ailleurs, le nom court reste celui des autres écrans.
            ->and($libelles->pour(pieceParReference('CHE-AZU-COL-GRI')))->toBe('Chemise bleu azur, col gris');

        // Col de la couleur de la chemise : pas de bandes de manches.
        $grise = new Piece([
            'reference' => 'CHE-GRI-COL-GRI',
            'type' => TypePiece::Chemise,
            'couleur_chemise_id' => couleurDeCode('GRI')->id,
            'couleur_secondaire_id' => couleurDeCode('GRI')->id,
            'detail' => DetailCol::Col->value,
        ]);
        expect($libelles->pour($grise, detaille: true))->toBe('Chemise grise, col gris');
    });

    // --- Écran -------------------------------------------------------------------------------------------

    it('affiche les bases existantes, les règles et la palette de la maquette', function () {
        Livewire::actingAs($this->atelier)
            ->test(Combinaisons::class)
            ->assertSeeInOrder([
                'Bases existantes',
                $this->b1->code, 'Bleu azur / gris',
                $this->b2->code, 'Bleu maya / bleu marine',
                $this->b3->code, 'Beige / marron, cravate',
                $this->b4->code, 'Bleu azur / bleu marine, bandes bleu azur',
                'Chaque école reçoit une base, puis choisit la tenue de ses filles.',
            ])
            ->assertSee('Nouvelle base de couleurs')
            ->assertSeeInOrder([
                'Règles appliquées automatiquement',
                "Col d'une autre couleur que la chemise : bandes au bout des manches de cette couleur",
                'Robe : toujours un petit détail de la couleur de la chemise',
                'Robe devant : fermeture devant, avec col. Robe derrière : sans col',
                "Jupe : garçons et filles de l'école portent la même chemise",
                'Culotte : bandes au bout de la couleur de la chemise, ou rien',
            ], false)
            ->assertSeeInOrder([
                'Palette standard',
                'Bleu azur', 'AZU', 'Bleu maya', 'MAY', 'Bleu marine', 'MAR', 'Gris', 'GRI', 'Beige', 'BEI', 'Marron', 'MRO',
            ])
            ->assertSee("L'ajout d'une couleur est réservé à l'administrateur.", false);
    });

    it('montre l\'aperçu de la combinaison choisie, avec le code attribué', function () {
        $code = $this->service->prochainCode();

        Livewire::actingAs($this->admin)
            ->test(Combinaisons::class)
            ->assertSee('Base attribuée : '.$code)
            ->assertSee('Références générées pour '.$code)
            ->assertSee('Choisissez la couleur de la chemise et celle du col, de la culotte, de la jupe et de la robe')
            ->set('couleurChemiseId', couleurDeCode('MAY')->id)
            ->set('couleurSecondaireId', couleurDeCode('GRI')->id)
            ->assertSee('CHE-MAY-COL-GRI')
            ->assertSee('Chemise bleu maya, col et bandes de manches gris')
            ->assertSee('Existe déjà ('.$this->b1->code.')')
            ->assertSee('Robe grise, détails bleu maya, derrière sans col')
            ->assertSee('Avec la taille : CHE-MAY-COL-GRI-N3.')
            ->set('bandesCulotte', '1')
            ->assertSee('CUL-GRI-BAN-MAY')
            ->assertSee('Culotte grise, bandes bleu maya')
            ->set('detailCol', DetailCol::Cravate->value)
            ->assertSee('CHE-MAY-CRA-GRI')
            ->assertSee('Chemise bleu maya, cravate et bandes de manches grises');

        expect(Base::count())->toBe(4);
    });

    it('crée la base et ses nouvelles références, puis vide le formulaire', function () {
        $code = $this->service->prochainCode();
        $pieces = Piece::count();

        Livewire::actingAs($this->admin)
            ->test(Combinaisons::class)
            ->set('couleurChemiseId', couleurDeCode('MAY')->id)
            ->set('couleurSecondaireId', couleurDeCode('GRI')->id)
            ->call('creer')
            ->assertHasNoErrors()
            ->assertSet('retour', "Base {$code} créée : 3 nouvelles références, 2 réutilisées (CUL-GRI, JUP-GRI).")
            ->assertSee("Base {$code} créée : 3 nouvelles références, 2 réutilisées (CUL-GRI, JUP-GRI).")
            ->assertSet('couleurChemiseId', null)
            ->assertSet('couleurSecondaireId', null)
            ->assertSee('Bleu maya / gris');

        expect(baseDeCouleurs('MAY', 'GRI')?->code)->toBe($code)
            ->and(Base::count())->toBe(5)
            ->and(Piece::count())->toBe($pieces + 3)
            ->and(Piece::whereIn('reference', ['CHE-MAY-COL-GRI', 'ROB-GRI-DET-MAY-DEV', 'ROB-GRI-DET-MAY-DER'])->count())->toBe(3);
    });

    it('ne crée rien en double sur un double envoi', function () {
        $pieces = Piece::count();

        $composant = Livewire::actingAs($this->admin)
            ->test(Combinaisons::class)
            ->set('couleurChemiseId', couleurDeCode('MAY')->id)
            ->set('couleurSecondaireId', couleurDeCode('GRI')->id)
            ->call('creer')
            ->assertHasNoErrors();
        $code = baseDeCouleurs('MAY', 'GRI')->code;

        // Second envoi aussitôt : le formulaire a été vidé, rien ne part.
        $composant->call('creer')->assertHasErrors(['couleurChemiseId', 'couleurSecondaireId']);

        // Renvoi de la même combinaison (après une coupure, par exemple) : refusé, la base existe.
        $composant
            ->set('couleurChemiseId', couleurDeCode('MAY')->id)
            ->set('couleurSecondaireId', couleurDeCode('GRI')->id)
            ->call('creer')
            ->assertHasErrors('combinaison')
            ->assertSee("Cette combinaison est déjà la base {$code} : rien n&#039;a été créé.", false);

        expect(Base::count())->toBe(5)
            ->and(Piece::count())->toBe($pieces + 3)
            ->and($this->service->prochainCode())->toBe('B'.(baseDeCouleurs('MAY', 'GRI')->id + 1));
    });

    it('signale avant l\'envoi une combinaison qui est déjà une base, et la refuse', function () {
        $annonce = $this->service->prochainCode();

        Livewire::actingAs($this->admin)
            ->test(Combinaisons::class)
            ->set('couleurChemiseId', couleurDeCode('AZU')->id)
            ->set('couleurSecondaireId', couleurDeCode('GRI')->id)
            ->assertSee('Base existante : '.$this->b1->code)
            ->assertSee('Cette combinaison est déjà la base '.$this->b1->code.' : rien à créer.')
            ->assertSee('Références de la base '.$this->b1->code)
            ->assertDontSee('Base attribuée')
            ->assertSeeHtml('disabled="disabled"')
            ->call('creer')
            ->assertHasErrors('combinaison');

        expect(Base::count())->toBe(4)
            ->and($this->service->prochainCode())->toBe($annonce);
    });

    it('valide la saisie', function (array $saisie, string $champ) {
        $composant = Livewire::actingAs($this->admin)
            ->test(Combinaisons::class)
            ->set('couleurChemiseId', couleurDeCode('MAY')->id)
            ->set('couleurSecondaireId', couleurDeCode('GRI')->id);

        foreach ($saisie as $propriete => $valeur) {
            $composant->set($propriete, $valeur);
        }

        $composant->call('creer')->assertHasErrors($champ);

        expect(Base::count())->toBe(4);
    })->with([
        'sans couleur de chemise' => [['couleurChemiseId' => ''], 'couleurChemiseId'],
        'couleur de chemise inconnue' => [['couleurChemiseId' => 999999], 'couleurChemiseId'],
        'sans couleur secondaire' => [['couleurSecondaireId' => ''], 'couleurSecondaireId'],
        'couleur secondaire inconnue' => [['couleurSecondaireId' => 999999], 'couleurSecondaireId'],
        'détail du col inconnu' => [['detailCol' => 'XYZ'], 'detailCol'],
        'bandes inconnues' => [['bandesCulotte' => '2'], 'bandesCulotte'],
    ]);

    it('montre l\'écran en lecture seule à l\'atelier', function () {
        Livewire::actingAs($this->atelier)
            ->test(Combinaisons::class)
            ->assertSee("La création d'une base est réservée à l'administrateur.", false)
            ->assertDontSee('Créer la base')
            ->assertDontSee('Base attribuée')
            ->assertDontSee('Références générées pour')
            ->assertSee('Palette standard');
    });

    it('refuse la création à l\'atelier', function () {
        Livewire::actingAs($this->atelier)
            ->test(Combinaisons::class)
            ->set('couleurChemiseId', couleurDeCode('MAY')->id)
            ->set('couleurSecondaireId', couleurDeCode('GRI')->id)
            ->call('creer')
            ->assertForbidden();

        expect(Base::count())->toBe(4);
    });
});

describe('sans données', function () {
    it('affiche les états vides', function () {
        $admin = User::factory()->admin()->create();
        $atelier = User::factory()->create();

        Livewire::actingAs($admin)
            ->test(Combinaisons::class)
            ->assertSee("Aucune base pour l'instant : créez la première avec le formulaire.", false)
            ->assertSee('Aucune couleur dans la palette : une base ne peut pas encore être créée.')
            ->assertSee('Aucune couleur dans la palette.')
            ->assertDontSee('Créer la base');

        $this->seed(CouleurSeeder::class);

        Livewire::actingAs($admin)
            ->test(Combinaisons::class)
            ->assertSee('Base attribuée : '.app(BaseService::class)->prochainCode())
            ->assertSee('Créer la base');

        Livewire::actingAs($atelier)
            ->test(Combinaisons::class)
            ->assertSee("Aucune base pour l'instant.", false);
    });
});
