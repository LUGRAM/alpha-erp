<?php

use App\Domain\CouleurService;
use App\Domain\Exceptions\CouleurRefusee;
use App\Domain\Exceptions\TeinteAConfirmer;
use App\Domain\LibellePiece;
use App\Domain\MotsDesReferences;
use App\Domain\ReferenceGenerator;
use App\Enums\CoteRobe;
use App\Enums\DetailCol;
use App\Enums\TypePiece;
use App\Livewire\Combinaisons;
use App\Models\Base;
use App\Models\Couleur;
use App\Models\Piece;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Livewire\Livewire;

/**
 * La palette de l'écran Combinaisons : ajout, modification et suppression d'une couleur, par
 * l'administrateur seul (décisions du propriétaire des 25 et 26 décembre 2026). Dans les données de
 * démonstration, les six couleurs servent toutes à une base (AZU à B1 et à B4, donc aux écoles A et D) :
 * le test qui a besoin d'une couleur libre l'ajoute.
 */

/** Le refus levé par $action, pour lire son champ et son message. */
function refusDeCouleur(Closure $action): CouleurRefusee
{
    try {
        $action();
    } catch (CouleurRefusee $refus) {
        return $refus;
    }

    throw new RuntimeException('La couleur aurait dû être refusée.');
}

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@alpha-erp.test')->firstOrFail();
    $this->atelier = User::where('email', 'atelier@alpha-erp.test')->firstOrFail();
    $this->palette = app(CouleurService::class);
    $this->azu = couleurDeCode('AZU');

    // Les deux bases qui utilisent le bleu azur : B1 (AZU/GRI) et B4 (AZU/MAR avec bandes).
    $this->basesAzur = Base::where('couleur_chemise_id', $this->azu->id)->orderBy('id')->get()->map(fn (Base $base) => $base->code)->all();
    expect($this->basesAzur)->toHaveCount(2);
});

// --- Service : ajout -----------------------------------------------------------------------------------

it('ajoute une couleur, code en majuscules et teinte en #RRGGBB', function () {
    $couleur = $this->palette->creer(' ver ', ' Vert   bouteille ', '2e8b57');

    expect($couleur->code)->toBe('VER')
        ->and($couleur->nom)->toBe('Vert bouteille')
        ->and($couleur->hex)->toBe('#2E8B57')
        ->and(Couleur::count())->toBe(7);
});

it('refuse un code qui, mis en majuscules, n\'est pas fait de 3 lettres de A à Z', function (string $code) {
    $refus = refusDeCouleur(fn () => $this->palette->creer($code, 'Vert', '#2E8B57'));

    expect($refus->champ)->toBe('code')
        ->and($refus->getMessage())->toBe('Le code fait 3 lettres de A à Z, sans accent, chiffre ni espace (par exemple VER).')
        ->and(Couleur::count())->toBe(6);
})->with([
    'deux lettres' => 'VE',
    'quatre lettres' => 'VERT',
    'chiffre' => 'V3R',
    'chiffres seuls' => '123',
    'accent' => 'VÉR',
    'accent en minuscule' => 'vér',
    'i sans point, qu\'une mise en majuscules ferait I' => 'ıab',
    'espace au milieu' => 'V R',
    'tiret' => 'V-R',
    'vide' => '',
]);

it('refuse comme code de couleur chaque mot fixe des références : type de pièce, détail, bandes, côté de la robe', function (string $mot) {
    foreach ([$mot, strtolower($mot)] as $saisie) {
        $refus = refusDeCouleur(fn () => $this->palette->creer($saisie, 'Vert', '#2E8B57'));

        expect($refus->champ)->toBe('code')
            ->and($refus->getMessage())->toBe("Le code {$mot} est réservé : CHE, CUL, JUP, ROB, COL, CRA, BAN, DET, DEV, DER sont les mots fixes des références des pièces.");
    }

    expect(Couleur::count())->toBe(6);
})->with(fn () => [
    // Depuis les énumérations elles-mêmes, pas depuis MotsDesReferences : un cas ajouté à l'une d'elles
    // sans être réservé ferait échouer ce test.
    ...array_map(fn (TypePiece $type) => $type->value, TypePiece::cases()),
    ...array_map(fn (DetailCol $detail) => $detail->value, DetailCol::cases()),
    ...array_map(fn (CoteRobe $cote) => $cote->value, CoteRobe::cases()),
    MotsDesReferences::BANDES,
    MotsDesReferences::DETAIL,
]);

it('réserve exactement les mots fixes qu\'écrit le générateur de références', function () {
    $generateur = new ReferenceGenerator;
    $codesDeCouleur = Couleur::pluck('code')->all();
    $references = array_column([
        ...$generateur->piecesPourBase(couleurDeCode('AZU'), couleurDeCode('MAR'), DetailCol::Col, true),
        ...$generateur->piecesPourBase(couleurDeCode('BEI'), couleurDeCode('MRO'), DetailCol::Cravate, false),
    ], 'reference');

    $motsFixes = collect($references)
        ->flatMap(fn (string $reference) => explode('-', $reference))
        ->reject(fn (string $mot) => in_array($mot, $codesDeCouleur, true))
        ->unique()->sort()->values()->all();

    expect($motsFixes)->toBe(collect(MotsDesReferences::tous())->sort()->values()->all());
});

it('refuse un code existant', function () {
    $refus = refusDeCouleur(fn () => $this->palette->creer('AZU', 'Bleu ciel', '#4AA3DF'));

    expect($refus->champ)->toBe('code')
        ->and($refus->getMessage())->toBe('Le code AZU est déjà celui de la couleur Bleu azur.')
        ->and(Couleur::count())->toBe(6);
});

it('refuse un nom existant, à la casse près', function () {
    $refus = refusDeCouleur(fn () => $this->palette->creer('GRS', 'gris', '#999999'));

    expect($refus->champ)->toBe('nom')
        ->and($refus->getMessage())->toBe('Le nom gris est déjà celui de la couleur GRI.')
        ->and(Couleur::count())->toBe(6);
});

it('refuse une teinte qui n\'est pas une couleur hexadécimale', function (string $hex) {
    $refus = refusDeCouleur(fn () => $this->palette->creer('VER', 'Vert', $hex));

    expect($refus->champ)->toBe('hex')
        ->and(Couleur::count())->toBe(6);
})->with(['#12345', '#1234567', '#GGGGGG', 'vert', '#12 345', '']);

// --- Service : modification et suppression -------------------------------------------------------------

it('renomme une couleur utilisée sans confirmation, et les libellés suivent', function () {
    $this->palette->modifier($this->azu, 'AZU', 'Bleu ciel', '#3A9AD9');

    expect($this->azu->fresh()->only('code', 'nom', 'hex'))->toBe(['code' => 'AZU', 'nom' => 'Bleu ciel', 'hex' => '#3A9AD9'])
        ->and((new LibellePiece)->pour(pieceParReference('CHE-AZU-COL-GRI')))->toBe('Chemise bleu ciel, col gris');
});

it('demande confirmation avant de changer la teinte d\'une couleur utilisée, avec le nombre de pièces et d\'écoles', function () {
    try {
        $this->palette->modifier($this->azu, 'AZU', 'Bleu azur', '#4aa3df');
        $this->fail('La nouvelle teinte aurait dû demander une confirmation.');
    } catch (TeinteAConfirmer $question) {
        // AZU : CHE-AZU-COL-GRI et les deux robes ROB-GRI-DET-AZU (B1) ; CHE-AZU-COL-MAR, CUL-MAR-BAN-AZU et
        // les deux robes ROB-MAR-DET-AZU (B4). Écoles A (B1) et D (B4).
        expect($question->pieces)->toBe(7)
            ->and($question->ecoles)->toBe(2)
            ->and($question->getMessage())->toBe('Nouvelle teinte pour Bleu azur (#3A9AD9 → #4AA3DF) : elle est portée par 7 pièces et 2 écoles. Leurs pastilles changeront ; les références restent les mêmes.');
    }

    expect($this->azu->fresh()->hex)->toBe('#3A9AD9');

    $this->palette->modifier($this->azu, 'AZU', 'Bleu azur', '#4aa3df', teinteConfirmee: true);

    expect($this->azu->fresh()->hex)->toBe('#4AA3DF');
});

it('refuse de changer le code d\'une couleur utilisée par une base', function () {
    $refus = refusDeCouleur(fn () => $this->palette->modifier($this->azu, 'AZR', 'Bleu azur', '#3A9AD9'));

    expect($refus->champ)->toBe('code')
        ->and($refus->getMessage())->toBe('Le code AZU ne peut plus changer : la couleur Bleu azur est utilisée par les bases '
            .implode(', ', $this->basesAzur).', et ce code est dans des références de pièces. Le nom reste modifiable, la teinte aussi après confirmation.')
        ->and($this->azu->fresh()->code)->toBe('AZU')
        ->and(Couleur::where('code', 'AZR')->exists())->toBeFalse();
});

it('refuse aussi de changer le code d\'une couleur que seules des pièces nomment', function () {
    $vert = $this->palette->creer('VER', 'Vert', '#2E8B57');
    Piece::create(['reference' => 'JUP-VER', 'type' => TypePiece::Jupe, 'couleur_secondaire_id' => $vert->id, 'avec_bandes' => false]);

    $refus = refusDeCouleur(fn () => $this->palette->modifier($vert, 'VRT', 'Vert', '#2E8B57'));

    expect($refus->getMessage())->toContain('la couleur Vert est utilisée par des pièces')
        ->and($vert->fresh()->code)->toBe('VER');
});

it('change le code et la teinte d\'une couleur libre sans confirmation, sans se comparer à elle-même', function () {
    $vert = $this->palette->creer('VER', 'Vert', '#2E8B57');

    $this->palette->modifier($vert, 'VRT', 'Vert', '#228B22');
    $this->palette->modifier(couleurDeCode('GRI'), 'GRI', 'Gris', '#8A8D91');

    expect($vert->fresh()->only('code', 'hex'))->toBe(['code' => 'VRT', 'hex' => '#228B22'])
        ->and(couleurDeCode('GRI')->nom)->toBe('Gris')
        ->and(refusDeCouleur(fn () => $this->palette->modifier($vert->fresh(), 'VRT', 'Gris', '#2E8B57'))->champ)->toBe('nom');
});

it('supprime une couleur libre et refuse de supprimer une couleur utilisée', function () {
    $vert = $this->palette->creer('VER', 'Vert', '#2E8B57');
    $this->palette->supprimer($vert);

    $refus = refusDeCouleur(fn () => $this->palette->supprimer($this->azu));

    expect(Couleur::where('code', 'VER')->exists())->toBeFalse()
        ->and($refus->champ)->toBe('couleur')
        ->and($refus->getMessage())->toBe('La couleur Bleu azur ne peut pas être supprimée : elle est utilisée par les bases '.implode(', ', $this->basesAzur).'.')
        ->and(Couleur::where('code', 'AZU')->exists())->toBeTrue();
});

it('réserve la palette à l\'administrateur', function () {
    expect($this->atelier->can('create', Couleur::class))->toBeFalse()
        ->and($this->atelier->can('update', $this->azu))->toBeFalse()
        ->and($this->atelier->can('delete', $this->azu))->toBeFalse()
        ->and($this->admin->can('create', Couleur::class))->toBeTrue()
        ->and($this->admin->can('update', $this->azu))->toBeTrue()
        ->and($this->admin->can('delete', $this->azu))->toBeTrue();
});

// --- Écran ---------------------------------------------------------------------------------------------

it('ajoute une couleur depuis la palette', function () {
    Livewire::actingAs($this->admin)
        ->test(Combinaisons::class)
        ->assertSee('Ajouter une couleur')
        ->set('couleurCode', 'ver')
        ->set('couleurNom', 'Vert')
        ->set('couleurHex', '#2e8b57')
        ->call('enregistrerCouleur')
        ->assertHasNoErrors()
        ->assertSet('retourCouleur', 'Couleur ajoutée : Vert (VER).')
        ->assertSee('Couleur ajoutée : Vert (VER).')
        ->assertSet('couleurCode', '')
        ->assertSee('<option value="'.couleurDeCode('VER')->id.'" wire:key="chemise-'.couleurDeCode('VER')->id.'">Vert</option>', false);

    expect(couleurDeCode('VER')->hex)->toBe('#2E8B57');
});

it('place chaque refus sous son champ', function (array $saisie, string $champ) {
    $composant = Livewire::actingAs($this->admin)->test(Combinaisons::class);

    foreach (['couleurCode' => 'VER', 'couleurNom' => 'Vert', 'couleurHex' => '#2E8B57', ...$saisie] as $propriete => $valeur) {
        $composant->set($propriete, $valeur);
    }

    $composant->call('enregistrerCouleur')->assertHasErrors($champ)->assertSet('retourCouleur', null);

    expect(Couleur::count())->toBe(6);
})->with([
    'code réservé' => [['couleurCode' => 'DEV'], 'couleurCode'],
    'code existant' => [['couleurCode' => 'MAR'], 'couleurCode'],
    'code vide' => [['couleurCode' => ''], 'couleurCode'],
    'nom existant' => [['couleurNom' => 'Beige'], 'couleurNom'],
    'teinte invalide' => [['couleurHex' => '#ZZZ'], 'couleurHex'],
]);

it('fige le code d\'une couleur utilisée, et laisse changer son nom et sa teinte', function () {
    $composant = Livewire::actingAs($this->admin)
        ->test(Combinaisons::class)
        ->call('modifierCouleur', $this->azu->id)
        ->assertSet('couleurCode', 'AZU')
        ->assertSet('couleurNom', 'Bleu azur')
        ->assertSee('Modifier Bleu azur')
        ->assertSee('Utilisée par les bases '.implode(', ', $this->basesAzur).' : son code ne change plus et elle ne peut pas être supprimée.')
        ->assertSeeHtml('wire:model="couleurCode" disabled')
        ->assertDontSee('Supprimer la couleur');

    // Un code envoyé malgré le champ désactivé est refusé par le service.
    $composant->set('couleurCode', 'AZR')
        ->call('enregistrerCouleur')
        ->assertHasErrors('couleurCode');
    expect($this->azu->fresh()->code)->toBe('AZU');

    $composant->set('couleurCode', 'AZU')
        ->set('couleurNom', 'Bleu ciel')
        ->call('enregistrerCouleur')
        ->assertHasNoErrors()
        ->assertSet('retourCouleur', 'Couleur modifiée : Bleu ciel (AZU).')
        ->assertSet('couleurModifiee', null);
    expect($this->azu->fresh()->nom)->toBe('Bleu ciel');
});

it('montre le nombre de pièces et d\'écoles avant de changer la teinte d\'une couleur utilisée', function () {
    $question = 'Nouvelle teinte pour Bleu azur (#3A9AD9 → #4AA3DF) : elle est portée par 7 pièces et 2 écoles.';

    $composant = Livewire::actingAs($this->admin)
        ->test(Combinaisons::class)
        ->call('modifierCouleur', $this->azu->id)
        ->set('couleurHex', '#4AA3DF')
        ->call('enregistrerCouleur')
        ->assertHasNoErrors()
        ->assertSee($question)
        ->assertSee('Confirmer la nouvelle teinte')
        ->assertSet('retourCouleur', null);
    expect($this->azu->fresh()->hex)->toBe('#3A9AD9');

    $composant->call('confirmerTeinte')
        ->assertHasNoErrors()
        ->assertSet('teinteAConfirmer', null)
        ->assertSet('retourCouleur', 'Couleur modifiée : Bleu azur (AZU).')
        ->assertDontSee('Confirmer la nouvelle teinte');
    expect($this->azu->fresh()->hex)->toBe('#4AA3DF');
});

it('abandonne un changement de teinte non confirmé', function () {
    Livewire::actingAs($this->admin)
        ->test(Combinaisons::class)
        ->call('modifierCouleur', $this->azu->id)
        ->set('couleurHex', '#4AA3DF')
        ->call('enregistrerCouleur')
        ->call('annulerCouleur')
        ->assertSet('teinteAConfirmer', null)
        ->assertSet('couleurModifiee', null)
        ->assertDontSee('Nouvelle teinte pour');

    expect($this->azu->fresh()->hex)->toBe('#3A9AD9');
});

it('supprime depuis la palette une couleur libre, et refuse une couleur utilisée', function () {
    $vert = $this->palette->creer('VER', 'Vert', '#2E8B57');

    Livewire::actingAs($this->admin)
        ->test(Combinaisons::class)
        ->set('couleurChemiseId', $vert->id)
        ->call('modifierCouleur', $vert->id)
        ->assertSee('Supprimer la couleur')
        ->call('supprimerCouleur', $vert->id)
        ->assertHasNoErrors()
        ->assertSet('retourCouleur', 'Couleur supprimée : Vert (VER).')
        ->assertSet('couleurChemiseId', null)
        ->call('supprimerCouleur', $this->azu->id)
        ->assertHasErrors('couleur');

    expect(Couleur::count())->toBe(6);
});

it('refuse la palette à l\'atelier côté serveur, pas seulement à l\'écran', function () {
    $vert = $this->palette->creer('VER', 'Vert', '#2E8B57');

    Livewire::actingAs($this->atelier)
        ->test(Combinaisons::class)
        ->assertSee("L'ajout d'une couleur est réservé à l'administrateur.", false)
        ->assertDontSee('Ajouter une couleur')
        ->assertDontSee('Modifier<span', false);

    Livewire::actingAs($this->atelier)
        ->test(Combinaisons::class)
        ->set('couleurCode', 'ROS')
        ->set('couleurNom', 'Rose')
        ->set('couleurHex', '#F4A6C0')
        ->call('enregistrerCouleur')
        ->assertForbidden();

    Livewire::actingAs($this->atelier)->test(Combinaisons::class)->call('modifierCouleur', $this->azu->id)->assertForbidden();
    Livewire::actingAs($this->atelier)->test(Combinaisons::class)->call('supprimerCouleur', $vert->id)->assertForbidden();

    expect(Couleur::count())->toBe(7)
        ->and(Couleur::where('code', 'ROS')->exists())->toBeFalse()
        ->and($vert->fresh())->not->toBeNull();
});
