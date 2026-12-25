# Alpha ERP

Application interne d'ALPHAMAK Confection. Elle répond à une seule question pour la rentrée
2027-2028 : combien de pièces faut-il, combien sont en finitions et combien sont stockées, par
pièce et par taille. Elle commence à l'entrée en finitions et ne suit pas les personnes.

Laravel 13, Livewire 3, Tailwind, PostgreSQL 16, Pest. Tout tourne dans Docker.

## Démarrer

```
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan test
```

Application sur http://localhost:8080. Les tests tournent uniquement sur PostgreSQL
(`alpha_erp_test`), jamais sur SQLite.

## Documentation

- [docs/domain.md](docs/domain.md) : le métier, source de vérité (entités, règles, écrans,
  points ouverts).
- [docs/seed-data.md](docs/seed-data.md) : données de démonstration et scénario de recette.
- [docs/docker.md](docs/docker.md) : conteneurs de développement et de production.

## Règles

- Les totaux (stock, en finitions, couverture, planifié) se calculent depuis les journaux ; ils ne
  sont jamais stockés.
- Les journaux (`ajustements`, `mouvements`) sont en ajout seul.
- On ne stocke que ce qui est en finitions ; un dépassement du planifié alerte sans bloquer.
- Les règles métier vivent dans `app/Domain/` ; les composants Livewire restent minces.
