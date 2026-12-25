#!/bin/sh
# Les scripts passés à « dans » s'évaluent dans le conteneur : les guillemets simples sont voulus.
# shellcheck disable=SC2016
#
# Contrôle les images de production (cibles prod et web de docker/php/Dockerfile).
# Lancé par la CI (GitHub et GitLab) après la construction, et utilisable en local :
#
#   docker build -f docker/php/Dockerfile --target prod -t alpha-erp-app:local .
#   docker build -f docker/php/Dockerfile --target web  -t alpha-erp-web:local .
#   sh docker/verifier-images.sh alpha-erp-app:local alpha-erp-web:local
#
# Chaque contrôle s'affiche ; le script échoue (code 1) si l'un d'eux rate.
set -u

if [ $# -ne 2 ]; then
  echo "usage : $0 <image app> <image web>" >&2
  exit 2
fi

app="$1"
web="$2"
echecs=0

# verifier "<description>" <commande...> : lance la commande, n'affiche sa sortie qu'en cas d'échec.
verifier() {
  description="$1"
  shift
  if sortie=$("$@" 2>&1); then
    echo "ok     $description"
  else
    echo "ÉCHEC  $description"
    [ -n "$sortie" ] && echo "$sortie" | sed 's/^/       /'
    echecs=$((echecs + 1))
  fi
}

# dans <image> "<script sh>" : exécute un script dans l'image, avec son utilisateur par défaut.
dans() {
  image="$1"
  shift
  docker run --rm --entrypoint sh "$image" -c "$1"
}

racine=/var/www/html

echo "Image app : $app"
verifier "ne tourne pas en root" \
  dans "$app" '[ "$(id -u)" != 0 ]'
verifier "aucun .env dans l'image" \
  dans "$app" "[ ! -e $racine/.env ]"
verifier "aucun public/hot (serveur Vite de développement)" \
  dans "$app" "[ ! -e $racine/public/hot ]"
verifier "ni .git, ni tests, ni node_modules" \
  dans "$app" "[ ! -e $racine/.git ] && [ ! -e $racine/tests ] && [ ! -e $racine/node_modules ]"
verifier "assets compilés (public/build/manifest.json)" \
  dans "$app" "[ -f $racine/public/build/manifest.json ]"
verifier "dépendances installées, sans celles de développement" \
  dans "$app" "[ -f $racine/vendor/autoload.php ] && [ ! -e $racine/vendor/pestphp ]"
verifier "extensions PHP : pdo_pgsql, intl, zip, bcmath, OPcache" \
  dans "$app" 'm=$(php -m); for e in pdo_pgsql intl zip bcmath "Zend OPcache"; do echo "$m" | grep -qx "$e" || { echo "manque $e"; exit 1; }; done'
# Sans icu-data-full, Alpine n'a que les données anglaises : « 2,140 » au lieu de « 2 140 ».
verifier "intl formate à la française (2 140)" \
  dans "$app" 'php -r "exit((new NumberFormatter(\"fr\", NumberFormatter::DECIMAL))->format(2140) === \"2\u{202F}140\" ? 0 : 1);"'
verifier "storage et bootstrap/cache accessibles en écriture" \
  dans "$app" "[ -w $racine/storage/framework ] && [ -w $racine/bootstrap/cache ]"
verifier "Laravel démarre (artisan --version)" \
  dans "$app" "php $racine/artisan --version"

echo "Image web : $web"
verifier "ne tourne pas en root" \
  dans "$web" '[ "$(id -u)" != 0 ]'
verifier "écoute sur 8080" \
  dans "$web" 'grep -q "listen 8080;" /etc/nginx/conf.d/default.conf'
verifier "assets compilés (public/build/manifest.json)" \
  dans "$web" "[ -f $racine/public/build/manifest.json ]"
verifier "aucun public/hot" \
  dans "$web" "[ ! -e $racine/public/hot ]"
# « app » n'existe pas hors de Compose : on le fait pointer sur la machine pour que nginx -t le résolve.
verifier "configuration nginx valide (nginx -t)" \
  docker run --rm --add-host app:127.0.0.1 --entrypoint nginx "$web" -t

if [ "$echecs" -ne 0 ]; then
  echo "$echecs contrôle(s) en échec."
  exit 1
fi
echo "Tous les contrôles sont passés."
