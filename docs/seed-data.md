# Données de démonstration et valeurs attendues

Ces données servent aux seeders et aux tests. Les chiffres sont des exemples, pas les vrais effectifs.

## Écoles

| École | Garçons | Filles | Base | Tenue des filles |
|---|---|---|---|---|
| École A | 520 | 530 | B1 (AZU/GRI, col) | ROBE_DEV |
| École B | 310 | 310 | B2 (MAY/MAR, col) | JUPE |
| École C | 215 | 215 | B3 (BEI/MRO, cravate) | ROBE_DER |
| École D | 270 | 270 | B4 (AZU/MAR, col, bandes) | JUPE |

Coefficients de production = 1. Date limite de stock : 23 août 2027. Rentrée des classes : 1er septembre 2027. Répartition par défaut : N0 10 %, N1 15 %, N2 20 %, N3 25 %, N4 18 %, N5 12 %.

La répartition s'applique au total agrégé de la pièce (toutes écoles), pas école par école. Arrondi au plus fort reste ; à reste égal, la plus petite taille d'abord.

## Besoin calculé attendu

| Référence | Total | N0 | N1 | N2 | N3 | N4 | N5 |
|---|---|---|---|---|---|---|---|
| CHE-AZU-COL-GRI | 520 | 52 | 78 | 104 | 130 | 94 | 62 |
| CUL-GRI | 520 | 52 | 78 | 104 | 130 | 94 | 62 |
| ROB-GRI-DET-AZU-DEV | 530 | 53 | 80 | 106 | 132 | 95 | 64 |
| CHE-MAY-COL-MAR | 620 | 62 | 93 | 124 | 155 | 112 | 74 |
| CUL-MAR | 310 | 31 | 47 | 62 | 77 | 56 | 37 |
| JUP-MAR | 580 | 58 | 87 | 116 | 145 | 104 | 70 |
| CHE-AZU-COL-MAR | 540 | 54 | 81 | 108 | 135 | 97 | 65 |
| CUL-MAR-BAN-AZU | 270 | 27 | 41 | 54 | 67 | 49 | 32 |
| CHE-BEI-CRA-MRO | 215 | 21 | 32 | 43 | 54 | 39 | 26 |
| CUL-MRO | 215 | 21 | 32 | 43 | 54 | 39 | 26 |
| ROB-MRO-DET-BEI-DER | 215 | 21 | 32 | 43 | 54 | 39 | 26 |

Total général : 4 535. Par type : chemises 1 895, culottes 1 315, jupes 580, robes 745.

Contrôles : JUP-MAR = 310 (B) + 270 (D) ; la chemise des filles de B et D est celle des garçons ; aucune jupe grise n'est planifiée (aucune école B1 en jupe), même si B1 a généré la pièce JUP-GRI.

## Scénario de recette

1. Entrée en finitions ROB-GRI-DET-AZU-DEV N2 : 30 → en finitions 30, stocké 0.
2. Stockage ROB-GRI-DET-AZU-DEV N2 : 20 → en finitions 10, stocké 20, couverture N2 = 20/106.
3. Stockage ROB-GRI-DET-AZU-DEV N2 : 15 → 422 `STOCKAGE_SUPERIEUR_EN_FINITIONS`, disponible 10, rien d'enregistré.
4. Renvoi du mouvement 2 avec le même `client_uuid` → 200, stocké reste 20.
5. Entrée en finitions CUL-MRO N3 : 60 → accepté, alerte `DEPASSEMENT_PLANIFIE`, excédent 6 (planifié 54).
6. Ajustement CUL-MRO N3 : +6, motif MESURES_REELLES → planifié 60, plus d'alerte de dépassement sur cette case ; total CUL-MRO 221.
7. Création de B5 (MAY/GRI, col, sans bandes) → CHE-MAY-COL-GRI, ROB-GRI-DET-MAY-DEV, ROB-GRI-DET-MAY-DER créées ; CUL-GRI et JUP-GRI réutilisées (B1 les a déjà générées).
