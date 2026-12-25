# Conteneurs : développement et production

Un seul Dockerfile multi-étapes sert le développement et la production, pour que les deux environnements partagent les mêmes extensions PHP. Reprends ces fichiers à l'identique ; s'il faut en changer un, dis pourquoi dans le compte rendu.

## Sommaire
1. Arborescence
2. Dockerfile
3. Nginx
4. Développement (docker-compose.yml)
5. Production (compose.prod.yml)
6. Déploiement et sauvegardes
7. Points ouverts

## 1. Arborescence

```
alpha-erp/
├── docker-compose.yml          développement
├── compose.prod.yml            production
├── .dockerignore
├── deploy.sh
└── docker/
    ├── verifier-images.sh      contrôles des images prod et web (CI)
    ├── php/
    │   ├── Dockerfile          cibles : dev, prod, web
    │   └── opcache-prod.ini
    ├── nginx/default.conf
    ├── caddy/Caddyfile
    └── postgres/init.sql       base de test (dev seulement)
```

## 2. docker/php/Dockerfile

Construit depuis la racine du dépôt (`context: .`), car la cible prod copie le code.

`icu-data-full` (phase 5) : sous Alpine, `icu-libs` n'embarque par défaut que les données anglaises (`icu-data-en`). Sans elles, `intl` formate « 2,140 » au lieu de « 2 140 » et les dates en anglais, en développement comme en production. La CI GitHub, sur Ubuntu, a toutes les données : seul le contrôle de `docker/verifier-images.sh` le verrait.

```dockerfile
FROM php:8.3-fpm-alpine AS base
RUN apk add --no-cache libpq icu-libs icu-data-full libzip \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev icu-dev libzip-dev \
 && docker-php-ext-install pdo_pgsql intl zip bcmath opcache \
 && apk del .build-deps
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

FROM base AS dev
ARG UID=1000
ARG GID=1000
RUN apk add --no-cache shadow \
 && usermod -u ${UID} www-data && groupmod -g ${GID} www-data
USER www-data

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

FROM base AS prod
COPY docker/php/opcache-prod.ini /usr/local/etc/php/conf.d/opcache-prod.ini
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist \
 && chown -R www-data:www-data storage bootstrap/cache
USER www-data

FROM nginxinc/nginx-unprivileged:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=prod /var/www/html/public /var/www/html/public
USER nginx
```

**docker/php/opcache-prod.ini**

```ini
opcache.enable=1
opcache.validate_timestamps=0
opcache.memory_consumption=128
opcache.max_accelerated_files=20000
```

**.dockerignore** : `.git`, `node_modules`, `vendor`, `.env*`, `storage/logs/*`, `public/build`, `public/hot`, `tests`. Le `.env` ne doit jamais entrer dans une image. Ni `public/hot` : ce fichier du serveur Vite de développement ferait pointer les pages de production vers un serveur qui n'existe pas.

**docker/verifier-images.sh** : à chaque poussée, le job CI `images` (GitHub, et son équivalent GitLab en Docker-in-Docker) construit les cibles `prod` et `web`, puis ce script les contrôle : utilisateur non root, aucun `.env` ni `public/hot`, ni `.git`, ni `tests`, assets compilés, `vendor` sans dépendances de développement, extensions PHP, `storage` accessible en écriture, `artisan` qui démarre, nginx sur 8080 avec une configuration valide (`nginx -t`). Les images ne sont pas publiées : la phase 8 ajoute le scan Trivy et la publication dans le registre privé. En local : `sh docker/verifier-images.sh <image app> <image web>` après les deux `docker build`.

## 3. docker/nginx/default.conf

```nginx
server {
    listen 8080;
    root /var/www/html/public;
    index index.php;
    client_max_body_size 10m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass app:9000;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

## 4. Développement : docker-compose.yml

```yaml
services:
  app:
    build:
      context: .
      dockerfile: docker/php/Dockerfile
      target: dev
      args:
        UID: ${UID:-1000}
        GID: ${GID:-1000}
    volumes:
      - .:/var/www/html
    depends_on:
      db:
        condition: service_healthy

  web:
    image: nginxinc/nginx-unprivileged:1.27-alpine
    ports:
      - "8080:8080"
    volumes:
      - .:/var/www/html:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on:
      - app

  db:
    image: postgres:16-alpine
    environment:
      POSTGRES_DB: alpha_erp
      POSTGRES_USER: alpha
      POSTGRES_PASSWORD: secret
    ports:
      - "5432:5432"
    volumes:
      - pgdata:/var/lib/postgresql/data
      - ./docker/postgres/init.sql:/docker-entrypoint-initdb.d/init.sql:ro
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U alpha -d alpha_erp"]
      interval: 5s
      retries: 10

  vite:
    image: node:22-alpine
    working_dir: /var/www/html
    command: sh -c "npm install && npm run dev -- --host"
    ports:
      - "5173:5173"
    volumes:
      - .:/var/www/html

volumes:
  pgdata:
```

**docker/postgres/init.sql** : `CREATE DATABASE alpha_erp_test OWNER alpha;`

`.env` : `DB_CONNECTION=pgsql`, `DB_HOST=db`, `DB_PORT=5432`, `DB_DATABASE=alpha_erp`, `DB_USERNAME=alpha`, `DB_PASSWORD=secret`. `phpunit.xml` : `DB_DATABASE=alpha_erp_test`. `vite.config.js` : `server: { host: true, hmr: { host: 'localhost' }, watch: { usePolling: true, interval: 1000, ignored: [vendor, storage, public, bootstrap, database, tests, docs, docker, .github] } }`. Le sondage (`usePolling`) est nécessaire sous Docker Desktop (Windows, macOS) : une modification faite sur l'hôte n'émet aucun événement de fichier dans le conteneur, et sans lui Vite ne régénère pas le CSS de Tailwind quand une vue Blade change. Il se limite aux dossiers utiles au CSS et au rechargement (resources, app, routes, lang, config) : sonder vendor/ coûterait cher en processeur. Une vue Blade **nouvelle** n'est prise en compte qu'à la modification suivante d'une vue existante (ou au redémarrage de `vite`).

Les tests tournent sur PostgreSQL, jamais sur SQLite : le contrôle concurrent du stockage repose sur `pg_advisory_xact_lock`, que SQLite ignore. Un test de concurrence qui passe sur SQLite ne prouve rien.

Démarrage : `docker compose up -d --build`, puis dans `app` : `composer install`, `php artisan key:generate`, `php artisan migrate --seed`, `php artisan test`. Application sur http://localhost:8080.

## 5. Production : compose.prod.yml

> **Décision du propriétaire (18 décembre 2026), effective en phase 8.** Le serveur ne construit rien : la CI construit les images `app` et `web`, les scanne avec Trivy puis les publie dans un registre privé. Les blocs `build:` ci-dessous et le `docker compose build` de `deploy.sh` (section 6) sont donc remplacés, en phase 8, par `image: <registre>/alpha-erp-…:${VERSION}` et un `docker compose pull`. Le fichier ci-dessous montre la structure des services, pas le mode d'obtention des images.

```yaml
services:
  app:
    image: alpha-erp-app:${VERSION:-latest}
    build:
      context: .
      dockerfile: docker/php/Dockerfile
      target: prod
    env_file: .env.production
    volumes:
      - storage:/var/www/html/storage
    depends_on:
      db:
        condition: service_healthy
    restart: unless-stopped

  web:
    image: alpha-erp-web:${VERSION:-latest}
    build:
      context: .
      dockerfile: docker/php/Dockerfile
      target: web
    depends_on:
      - app
    restart: unless-stopped

  caddy:
    image: caddy:2-alpine
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./docker/caddy/Caddyfile:/etc/caddy/Caddyfile:ro
      - caddy_data:/data
    depends_on:
      - web
    restart: unless-stopped

  db:
    image: postgres:16-alpine
    env_file: .env.db
    volumes:
      - pgdata:/var/lib/postgresql/data
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U $${POSTGRES_USER} -d $${POSTGRES_DB}"]
      interval: 10s
      retries: 10
    restart: unless-stopped

  backup:
    image: postgres:16-alpine
    env_file: .env.db
    volumes:
      - ./backups:/backups
    entrypoint: >
      sh -c 'while true; do
        PGPASSWORD=$$POSTGRES_PASSWORD pg_dump -h db -U $$POSTGRES_USER $$POSTGRES_DB | gzip > /backups/alpha_erp_$$(date +%F).sql.gz;
        find /backups -name "*.sql.gz" -mtime +14 -delete;
        sleep 86400;
      done'
    depends_on:
      db:
        condition: service_healthy
    restart: unless-stopped

volumes:
  pgdata:
  storage:
  caddy_data:
```

**docker/caddy/Caddyfile** (le certificat HTTPS est obtenu et renouvelé automatiquement) :

```
{$DOMAINE} {
    reverse_proxy web:8080
}
```

Différences voulues avec le développement : la base n'expose aucun port, pas de Vite (assets compilés dans l'image), pas de code monté, opcache sans vérification des fichiers, secrets dans `.env.production` et `.env.db`, jamais versionnés, avec un `.env.production.example` qui, lui, l'est.

## 6. Déploiement et sauvegardes

> Version de départ : la décision de la section 5 remplace `docker compose build` par la connexion au registre et un `docker compose pull`. `git pull` ne sert plus qu'à récupérer `compose.prod.yml` et la configuration.

**deploy.sh** (sur le serveur) :

```bash
#!/usr/bin/env bash
set -euo pipefail
export VERSION=$(git rev-parse --short HEAD)
git pull --ff-only
docker compose -f compose.prod.yml build
docker compose -f compose.prod.yml run --rm app php artisan migrate --force
docker compose -f compose.prod.yml up -d
docker compose -f compose.prod.yml exec app php artisan optimize
```

- Les migrations passent avant le redémarrage, pour que le nouveau code ne tourne jamais sur un schéma ancien. Toute migration doit être compatible avec le code précédent le temps du déploiement.
- Les sauvegardes quotidiennes restent sur le même serveur : elles protègent d'une erreur, pas de la perte du serveur. Une copie hors serveur est nécessaire (point ouvert).
- Une restauration doit être testée au moins une fois avant la mise en service : une sauvegarde jamais restaurée n'est pas une sauvegarde.

## 7. Points ouverts

1. **Hébergement** : VPS dans le cloud ou serveur local ? Un serveur à Libreville subit les mêmes délestages que l'atelier ; un VPS hors réseau local reste joignable tant que les postes ont du réseau. À décider par le propriétaire.
2. **Domaine** pour HTTPS (`DOMAINE` dans `.env` du serveur).
3. **Copie des sauvegardes hors serveur** : destination à choisir (stockage objet, autre machine).
