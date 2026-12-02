#!/usr/bin/env bash
#
# Builds inbox-lab-deploy.zip for shared hosting (DirectAdmin), next to the project folder.
# Run it on your Mac from the project:   bash bin/make-deploy.sh
#
# The zip holds two folders. Upload it to ~/domains/ejikepius.dev/ on the server and extract:
#   inbox-lab/            the app itself, kept out of the website folder
#   public_html/inboxlab/ the subdomain's web folder: only index.php, .htaccess and the built assets
#
set -euo pipefail

DOMAIN="${DOMAIN:-ejikepius.dev}"
SUB="${SUB:-inboxlab}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
APP="$WORK/inbox-lab"
WEB="$WORK/public_html/$SUB"
ZIP="$ROOT/../inbox-lab-deploy.zip"

echo "→ Building the React front end"
cd "$ROOT"
npm run build

echo "→ Copying the committed code (no .env, no local database, no node_modules)"
mkdir -p "$APP" "$WEB"
git archive HEAD | tar -x -C "$APP"
cp -R public/build "$APP/public/build"

echo "→ Installing PHP packages without the developer tools"
cd "$APP"
composer install --no-dev --optimize-autoloader --no-interaction --quiet

echo "→ Writing the production .env and an empty database"
cp .env.example .env
sed -i '' \
  -e 's/^APP_ENV=.*/APP_ENV=production/' \
  -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' \
  -e "s#^APP_URL=.*#APP_URL=https://$SUB.$DOMAIN#" \
  -e 's/^LOG_LEVEL=.*/LOG_LEVEL=error/' \
  -e 's/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=sync/' \
  .env
php artisan key:generate --force --quiet
touch database/database.sqlite
php artisan migrate --force --quiet

echo "→ Moving the web folder out"
cp -R public/. "$WEB/"
rm -rf public
cat > "$WEB/index.php" <<'PHP'
<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// The app lives outside the website folder: ~/domains/<domain>/inbox-lab
$base = __DIR__.'/../../inbox-lab';

if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

$app = require_once $base.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
PHP

echo "→ Zipping"
rm -f "$ZIP"
cd "$WORK"
zip -qr "$ZIP" inbox-lab public_html
rm -rf "$WORK"

echo
echo "Done: $(cd "$(dirname "$ZIP")" && pwd)/$(basename "$ZIP")"
echo "It contains a production .env with a new APP_KEY: don't share the zip."
