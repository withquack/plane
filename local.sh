#!/usr/bin/env bash
# Runs livery on this Windows computer, from Git Bash, with all it needs inside .local/ (git-ignored): PHP for Windows,
# Composer, Pelican at the version QuackPlane runs (tag, below), and their packages. SQLite stands in for MariaDB and
# files for Valkey. Node.js is the one thing it takes from the computer.
#
#   ./local.sh          sets up on the first run, then serves http://127.0.0.1:8000 in dev mode: a save of the theme's
#                       CSS shows at once, without a reload, and a save of a plugin's PHP or Blade reloads the page
#   ./local.sh admin    makes an admin account
#
# Delete .local/ to start over, or after tag moves to a new Pelican.
set -euo pipefail

root=$(cd "$(dirname "$0")" && pwd)
here=$root/.local
panel=$here/panel
# The Pelican QuackPlane runs; when it moves to a new one, this moves with it.
tag=v1.0.0
win() { cygpath -w "$1"; }

# Every download and cache stays in .local/.
export PATH="$here/php:$PATH"
export COMPOSER_HOME="$here/cache/composer" npm_config_cache="$here/cache/npm" YARN_CACHE_FOLDER="$here/cache/yarn"
export npm_config_update_notifier=false
composer() { php "$here/composer.phar" "$@"; }
yarn() { npx --yes yarn@1.22.22 "$@"; }
mkdir -p "$here/tmp" "$here/cache"

if [ ! -f "$here/php/php.exe" ]; then
  echo "local.sh: PHP for Windows"
  # PHP 8.5, as in Pelican's image, the latest release windows.php.net lists, checked against its hash.
  read -r zip sha < <(curl -fsSL -A livery https://windows.php.net/downloads/releases/releases.json |
    node -e 'let s="";process.stdin.on("data",d=>s+=d).on("end",()=>{const z=JSON.parse(s)["8.5"]["nts-vs17-x64"].zip;
      console.log(z.path,z.sha256)})')
  curl -fsSL -A livery -o "$here/php.zip" "https://windows.php.net/downloads/releases/$zip"
  echo "$sha *$here/php.zip" | sha256sum -c --quiet -
  mkdir -p "$here/php"
  "$SYSTEMROOT/System32/tar.exe" -xf "$(win "$here/php.zip")" -C "$(win "$here/php")"
  rm "$here/php.zip"
fi

# PHP for Windows trusts no certificates of its own, so it takes curl's list of the ones browsers trust, checked against
# the hash curl publishes. Without it, the panel's calls out over HTTPS fail: the newest Wings, Pelican's egg index.
if [ ! -f "$here/php/cacert.pem" ]; then
  curl -fsSL -o "$here/php/cacert.pem" https://curl.se/ca/cacert.pem
  echo "$(curl -fsSL https://curl.se/ca/cacert.pem.sha256 | cut -d' ' -f1) *$here/php/cacert.pem" | sha256sum -c --quiet -
fi

# OPcache keeps the compiled PHP and looks at each file again on every request, so a save is in the next page.
cat > "$here/php/php.ini" <<INI
extension_dir = "$(win "$here/php/ext")"
extension = curl
extension = fileinfo
extension = gd
extension = intl
extension = mbstring
extension = openssl
extension = pdo_mysql
extension = pdo_sqlite
extension = sqlite3
extension = sodium
extension = zip
memory_limit = 1G
opcache.revalidate_freq = 0
curl.cainfo = "$(win "$here/php/cacert.pem")"
openssl.cafile = "$(win "$here/php/cacert.pem")"
sys_temp_dir = "$(win "$here/tmp")"
upload_tmp_dir = "$(win "$here/tmp")"
INI

if [ ! -f "$here/composer.phar" ]; then
  echo "local.sh: Composer"
  curl -fsSL -o "$here/composer.phar" https://getcomposer.org/download/latest-stable/composer.phar
  echo "$(curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar.sha256) *$here/composer.phar" |
    sha256sum -c --quiet -
fi

if [ ! -d "$panel" ]; then
  echo "local.sh: Pelican $tag"
  git clone --quiet --depth 1 --branch "$tag" https://github.com/pelican/panel.git "$panel"
elif [ "$(git -C "$panel" describe --tags 2>/dev/null)" != "$tag" ]; then
  echo "local.sh: the Pelican here is not $tag, which QuackPlane runs: delete .local/ to start over"
fi

cd "$panel"

if [ ! -f .env ]; then
  cat > .env <<ENV
APP_ENV=local
APP_DEBUG=true
APP_KEY=base64:$(head -c 32 /dev/urandom | base64)
APP_URL=http://127.0.0.1:8000
APP_NAME=QuackPlane
APP_INSTALLED=true
DB_CONNECTION=sqlite
CACHE_STORE=file
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
FILAMENT_DEFAULT_THEME=livery
FILAMENT_FORCE_THEME=true
FILAMENT_AVATAR_PROVIDER=livery
PANEL_CLIENT_ALLOCATIONS_ENABLED=true
ENV
fi

if [ ! -d vendor ]; then
  echo "local.sh: Pelican's PHP packages"
  composer install --no-interaction --no-progress
fi

if [ ! -d node_modules/@fontsource ]; then
  echo "local.sh: Pelican's Node packages"
  yarn install --frozen-lockfile --silent
  # IBM Plex, as QuackPlane's build bundles it.
  yarn add --dev --exact --silent @fontsource/ibm-plex-sans@5.3.0 @fontsource/ibm-plex-mono@5.3.0
fi

# Pelican reads its plugins from its own folder; a junction shows it the ones in this repository.
for plugin in "$root"/plugins/*/; do
  name=$(basename "$plugin")
  [ -e "plugins/$name" ] ||
    MSYS_NO_PATHCONV=1 MSYS2_ARG_CONV_EXCL='*' cmd /c mklink /J "$(win "$panel/plugins/$name")" "$(win "$plugin")" >/dev/null
done

# Pelican serves what people upload, such as a server's icon, from public/storage, a link to its storage folder; on
# Windows the link is a junction, as with the plugins.
[ -e public/storage ] ||
  MSYS_NO_PATHCONV=1 MSYS2_ARG_CONV_EXCL='*' cmd /c mklink /J "$(win "$panel/public/storage")" "$(win "$panel/storage/app/public")" >/dev/null

if [ ! -f database/database.sqlite ]; then
  touch database/database.sqlite
  php artisan migrate --force --seed
fi

if [ "${1:-}" = admin ]; then
  exec php artisan p:user:make --admin=1
fi

# Pelican's own Vite setup, with three changes: it takes the junctions under plugins/ at their word, so the theme's
# imports resolve from Pelican's folder as in QuackPlane's build; its dev server stays on 127.0.0.1 and leaves Pelican's
# PHP packages and files alone; and a save of a plugin's PHP or Blade reloads the page, as Pelican's own views do.
cat > "$here/vite.config.mjs" <<'JS'
import config from './panel/vite.config.js';

export default {
  ...config,
  resolve: { ...config.resolve, preserveSymlinks: true },
  server: {
    host: '127.0.0.1',
    port: 5173,
    strictPort: true,
    watch: { ignored: ['**/vendor/**', '**/storage/**', '**/bootstrap/cache/**', '**/public/**'] },
  },
  plugins: [
    ...config.plugins,
    {
      name: 'livery-reload',
      handleHotUpdate({ file, server }) {
        if (/\/plugins\/.+\.php$/.test(file)) {
          server.ws.send({ type: 'full-reload' });
          return [];
        }
      },
    },
  ],
};
JS

# The pictures and GooseQuack are QuackHost's own, kept in tarmac, not here. With tarmac checked out beside livery (or
# at $TARMAC), they are drawn and laid in as QuackPlane's build does; without it, the panel runs without them.
tarmac=${TARMAC:-$root/../tarmac}
if [ -f "$tarmac/art/draw.mjs" ]; then
  node "$tarmac/art/draw.mjs" "$panel/public/art"
  cp "$tarmac/art/goose.svg" "$root/plugins/livery/resources/goose.svg"
fi

for port in 8000 5173; do
  if (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then
    echo "local.sh: port $port is in use; is livery already running in another terminal?" >&2
    exit 1
  fi
done

# Pelican's pages load the theme from Vite's dev server while public/hot names it, and from the last build otherwise.
rm -f public/hot
trap 'kill $(jobs -p) 2>/dev/null; rm -f public/hot' EXIT
php artisan serve --host=127.0.0.1 --port=8000 --no-reload &
node node_modules/vite/bin/vite.js --config "$here/vite.config.mjs" &
wait -n
