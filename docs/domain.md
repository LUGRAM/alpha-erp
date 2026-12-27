# Domaine Alpha ERP — source de vérité

## Sommaire
1. Contexte et périmètre
2. Entités
3. Génération des références
4. Pièces à produire pour une école
5. Valeurs calculées
6. Règles métier
7. Rôles
8. Écrans
9. Points ouverts

## 1. Contexte et périmètre

ALPHAMAK Confection fabrique des uniformes scolaires. La production de la rentrée 2027-2028 se fait entièrement en interne, sans livraison : les pièces sont stockées après les finitions (dont le repassage) jusqu'à la rentrée.

Les couturières enchaînent plusieurs lots dans la même journée. Suivre l'assemblage serait lourd et inutile : l'application commence à l'entrée en finitions.

Tailles fixes et sérialisées : N°0, N°1, N°2, N°3, N°4, N°5 (codes N0 à N5).

Jours travaillés : lundi, mardi, mercredi, jeudi, samedi (le vendredi le marché est fermé ; le dimanche est exceptionnel et non compté).

Hors périmètre : coupe, assemblage, lots, suivi par couturière, paie, quotas individuels, caisse et encaissements, sous-traitance, livraison, financement.

## 2. Entités

**Couleur** : `code` (3 lettres de A à Z, unique), `nom` (unique, à la casse près), `hex` (#RRGGBB). Une saisie en minuscules est mise en majuscules ; après cela, accents, chiffres et espaces sont refusés. Le code ne reprend aucun mot fixe des références (types CHE, CUL, JUP, ROB ; détails COL, CRA ; BAN, DET ; DEV, DER), listés à un seul endroit pour le générateur de références et pour la palette. Ajout, modification et suppression réservés à l'administrateur, dans la palette de l'écran Combinaisons. Une couleur utilisée par une base ne se supprime plus et ne change plus de code (il est dans les références de ses pièces) ; son nom reste modifiable, et sa teinte aussi, après une confirmation qui dit combien de pièces et d'écoles la portent (décisions du propriétaire, 25 et 26 décembre 2026).
Initiales : AZU Bleu azur #3A9AD9, MAY Bleu maya #73C2FB, MAR Bleu marine #1F2F5C, GRI Gris #8A8D91, BEI Beige #D8C3A5, MRO Marron #6B4226.

**Taille** : `code` (N0..N5), `ordre`, `repartition_defaut` (pourcentage : 10, 15, 20, 25, 18 et 12 %, décision du propriétaire du 27 décembre 2026 ; modifiable dans les paramètres).

**Base de couleurs** : `code` (B1, B2…, attribué automatiquement), `couleur_chemise`, `couleur_secondaire`, `detail_col` (COL ou CRA = cravate collée), `bandes_culotte` (booléen). La couleur secondaire sert au col ou à la cravate, à la culotte, à la jupe et à la robe. Les modèles (patrons) existent déjà ; seules couleurs et détails varient.
Initiales : B1 AZU/GRI COL sans bandes ; B2 MAY/MAR COL sans bandes ; B3 BEI/MRO CRA sans bandes ; B4 AZU/MAR COL avec bandes.

**Pièce** : `reference` (unique), `type` (CHE, CUL, JUP, ROB), couleurs et détails. Créée par le service de génération, jamais à la main.

**École** : `nom` (unique, à la casse près), `effectif_garcons`, `effectif_filles`, `base_id`, `tenue_filles` (JUPE, ROBE_DEV, ROBE_DER). Ajoutée par l'administrateur, qui peut ensuite corriger son nom et ses effectifs (décision du propriétaire, 27 décembre 2026) et changer sa base ou la tenue des filles : le planifié se recalcule, les journaux ne bougent pas (les ajustements et ce qui est déjà en finitions ou en stock restent). Une école compte au moins un élève (décision du propriétaire, 27 décembre 2026).

**Ajustement** (journal en ajout seul) : `piece_id`, `taille_id`, `delta` (entier signé), `planifie_avant` (planifié de la case au moment de l'écriture, trace historique ; décision du propriétaire du 25 décembre 2026), `motif` (MESURES_REELLES, MARGE_SECURITE, AUTRE ; un effectif qui change se corrige sur la fiche de l'école, jamais par un ajustement, pour ne pas compter deux fois : décision du propriétaire du 27 décembre 2026), `commentaire`, `auteur_id`, `created_at`.

**Mouvement** (journal en ajout seul) : `piece_id`, `taille_id`, `type` (ENTREE_FINITIONS, STOCKAGE, CORRECTION), `quantite` (> 0), `corrige` (ENTREE_FINITIONS ou STOCKAGE) et `motif`, obligatoires pour une CORRECTION et absents des autres mouvements, `client_uuid` (unique, idempotence), `auteur_id`, `saisi_le` (horodatage appareil), `created_at`.

**Paramètres** : `date_limite_stock` (23 août 2027, rentrée administrative et début de la vente dans certaines écoles ; elle sert à la cadence requise et aux jours travaillés restants), `date_rentree_classes` (1er septembre 2027, affichée seulement, aucun calcul), `coefficient_che`, `coefficient_cul`, `coefficient_jup`, `coefficient_rob` (coefficient de production de chaque type de pièce, décimal d'au moins 1, 1 par défaut ; décisions du propriétaire, 27 décembre 2026), `seuil_couverture_faible` (25 %, validé par le propriétaire le 18 décembre 2026), `date_demarrage` (premier jour de production suivi dans le logiciel ; décision du propriétaire du 18 décembre 2026, voir section 5). Saisis sur la page Paramètres, réservée à l'administrateur.

## 3. Génération des références

Les dérivations ci-dessous sont des règles de l'atelier, appliquées sans saisie.

- Chemise : `CHE-<couleur_chemise>-<COL|CRA>-<couleur_secondaire>`. Un col (ou une cravate) d'une autre couleur que la chemise implique des bandes de manches de cette couleur : c'est inclus dans la pièce, pas un champ.
- Culotte : `CUL-<couleur_secondaire>`, ou avec bandes `CUL-<couleur_secondaire>-BAN-<couleur_chemise>`. Les bandes ont toujours la couleur de la chemise. Avec et sans bandes sont deux pièces distinctes.
- Jupe : `JUP-<couleur_secondaire>`.
- Robe : `ROB-<couleur_secondaire>-DET-<couleur_chemise>-<DEV|DER>`. Une robe a toujours un petit détail de la couleur de la chemise. DEV : fermeture devant, avec col. DER : fermeture derrière, sans col.
- Avec la taille : `<reference>-N3`.

Exemples : B1 → CHE-AZU-COL-GRI, CUL-GRI, JUP-GRI, ROB-GRI-DET-AZU-DEV, ROB-GRI-DET-AZU-DER. B3 → CHE-BEI-CRA-MRO. B4 → CHE-AZU-COL-MAR, CUL-MAR-BAN-AZU.

Créer une base génère ses cinq pièces dérivées en réutilisant celles qui existent déjà (une base B5 MAY/GRI réutilise CUL-GRI de B1).

## 4. Pièces à produire pour une école

- Garçons : la chemise et la culotte de la base.
- Filles en JUPE : la chemise de la base (la même que les garçons) et la jupe.
- Filles en ROBE_DEV ou ROBE_DER : uniquement la robe correspondante.

La quantité à produire vient de l'effectif concerné et du coefficient de production du type de pièce (section 5). L'application ne suit aucun élève ni aucune vente : aucun écran ne doit laisser croire le contraire (décision du propriétaire, 27 décembre 2026).

## 5. Valeurs calculées (jamais stockées)

Les valeurs stockées dans un journal au moment de l'écriture sont des traces historiques autorisées ; elles ne servent jamais aux calculs. (Décision du propriétaire, 25 décembre 2026. Exemple : `planifie_avant` d'un ajustement, qui permet d'afficher « 54 → 60 » dans l'historique ; le planifié reste calculé comme ci-dessous.)

- **Quantité calculée** d'une pièce = effectif concerné (somme, sur les écoles, des garçons ou des filles qui la portent) × coefficient de production de son type, arrondi à l'entier supérieur. L'arrondi porte sur le total des écoles ; la fiche d'une école arrondit sa propre part, la somme des fiches peut donc dépasser le planifié de quelques unités. Par taille : quantité × répartition, arrondie par la méthode du plus fort reste, pour que la somme des tailles égale exactement le total.
- **Planifié**(pièce, taille) = calculé + somme des `delta` des ajustements.
- **Reçu en finitions** = somme des ENTREE_FINITIONS − corrections d'entrées. **Stocké** = somme des STOCKAGE − corrections de stockages. **En finitions** = reçu − stocké.
- **Totaux** : par pièce = somme des tailles ; par taille = somme des pièces ; par type (chemises, culottes, jupes, robes).
- **Couverture** = stocké ÷ planifié. **Charge restante** = planifié − stocké. **Reste à recevoir** = planifié − reçu.
- **Cadence de stockage** = stockages des 5 derniers jours travaillés ÷ 5. **Cadence requise** = charge restante ÷ jours travaillés restants avant `date_limite_stock` (aujourd'hui compté s'il est travaillé, la date limite non comptée). Changer la date change la cadence aussitôt : rien n'est stocké.
- **Inventaire de départ** (décision du propriétaire, 18 décembre 2026) : au démarrage, ce qui existe déjà (stocké, en finitions) est saisi avec les mouvements ordinaires avant la `date_demarrage`. Ces mouvements comptent dans le reçu et le stocké, mais pas dans la cadence de stockage : les jours qui précèdent le démarrage sortent de la fenêtre des 5 jours. Les premiers jours, la moyenne porte sur les jours écoulés depuis le démarrage (moins de 5), et vaut 0 avant le démarrage (décision du propriétaire, 27 décembre 2026).
- **Corrections et cadence** (choix d'implémentation) : une correction de stockage se déduit le jour où elle est saisie ; la cadence ne descend pas sous 0.

## 6. Règles métier

1. Un STOCKAGE ne dépasse jamais l'en-finitions de sa pièce et de sa taille : refus 422, code `STOCKAGE_SUPERIEUR_EN_FINITIONS`, avec la quantité disponible dans la réponse. Contrôle dans une transaction avec verrou sur la paire (pièce, taille).
2. Une ENTREE_FINITIONS qui fait dépasser le planifié est acceptée et renvoie `alerte: DEPASSEMENT_PLANIFIE` avec l'excédent.
3. Un mouvement dont le `client_uuid` existe déjà renvoie le mouvement existant (200), sans rien créer.
4. Ajustements et mouvements : ni `UPDATE` ni `DELETE`. Une correction est une écriture de plus : ajustement opposé, ou mouvement CORRECTION (règle 7).
5. Unicité des références en base. Unicité des couples (couleur_chemise, couleur_secondaire, detail_col, bandes_culotte) pour les bases.
6. Dans une école en jupe, filles et garçons ont la même chemise (découle de la section 4, à tester).
7. CORRECTION (décision du propriétaire, 27 décembre 2026) : réservée à l'administrateur, motif obligatoire. Elle retire une quantité des entrées en finitions ou des stockages d'une pièce et d'une taille ; retirer un stockage remet les pièces en finitions. Elle ne rend jamais négatifs l'en-finitions ni le stock : refus 422, code `CORRECTION_IMPOSSIBLE`, avec la quantité disponible, sous le même verrou que le stockage. Une quantité oubliée s'ajoute par un mouvement ordinaire.

## 7. Rôles

- **Administrateur** : tout, dont la création de couleurs (validé) et leur modification (25 décembre 2026).
- **Atelier** : saisie des mouvements, consultation.
- Ajustements, bases, écoles et corrections de mouvements : administrateur seul (décision du propriétaire, 27 décembre 2026).
- **Comptes** : créés par l'administrateur seul (pas d'inscription libre), page Comptes. Un compte se désactive, il ne se supprime pas : les journaux gardent leur auteur. Il reste toujours au moins un administrateur actif ; un administrateur ne peut ni se désactiver ni se retirer son rôle (décision du propriétaire, 25 décembre 2026).

## 8. Écrans

Menu : Tableau de bord, Combinaisons, Planification, Finitions, Stock, Écoles et effectifs. Sous-page : Fiche école.

- **Tableau de bord** : stockées / planifié, charge restante (dont en finitions), cadence de stockage contre cadence requise, jours travaillés restants avant la date limite de stock (avec la rentrée des classes, pour information), effectif total, avancement par type, alertes (couverture faible, dépassements).
- **Combinaisons** : bases existantes, création d'une base (le code est attribué), aperçu des références avec statut « nouvelle » ou « existe déjà », règles automatiques, palette (ajout, modification et suppression d'une couleur par l'administrateur).
- **Planification** : grille pièce × taille avec totaux, cellules ajustées surlignées, répartition par taille, formulaire et historique des ajustements (« avant → après », écart, motif, date : « 54 → 60 · +6 · Mesures réelles · 28 nov. »).
- **Finitions** : tableau par pièce (planifié, reçu, en finitions, stocké), formulaire (mouvement, pièce, taille, quantité) avec l'en-finitions de la case dès que la pièce et la taille sont choisies, derniers mouvements. L'atelier a les deux mouvements ; l'administrateur a aussi la correction.
- **Stock** : par pièce (planifié, stocké, reste, couverture), grille pièce × taille (stocké / planifié, couverture), couvertures les plus faibles, dernière entrée. Dans Stock et Finitions, les pièces sans planifié ni mouvement sont masquées ; un filtre les affiche.
- **Écoles et effectifs** : chaque école (effectif, garçons, base, filles, tenue des filles) avec les totaux, ajout d'une école, bases de couleurs avec leurs écoles, pièces portées par au moins deux écoles.
- **Fiche école** : effectifs, tenue des garçons et des filles selon la base, pièces partagées avec d'autres écoles, pièces à produire par taille, et modification de l'école (nom, effectifs, base, tenue des filles), avec un aperçu des quantités avant et après et des pièces déjà reçues au-delà de leur nouveau planifié.

Les maquettes validées sont conservées par le propriétaire, qui peut en fournir des captures.

## 9. Points ouverts

Tous tranchés au 27 décembre 2026. Une nouvelle question se note ici et ne se tranche pas à la place du propriétaire.

1. Répartition par taille : tranché, 10, 15, 20, 25, 18 et 12 % (section 2).
2. Droits des ajustements : tranché, administrateur seul (section 7).
3. Date de rentrée : tranché, date limite de stock et rentrée des classes (section 2).
4. Correction d'un mouvement erroné : tranché, mouvement CORRECTION (section 6, règle 7).
5. Pièces par élève : tranché, un coefficient de production par type de pièce (sections 2 et 5).
