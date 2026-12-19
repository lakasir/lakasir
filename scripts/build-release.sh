#!/usr/bin/env bash
set -euo pipefail
export LC_ALL=C

usage() {
    echo "usage: $0 <standard|shared> [version]" >&2
    exit 64
}

MODE="${1:-}"
case "$MODE" in
    standard|shared) ;;
    *) usage ;;
esac

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

if [ -n "${2:-}" ]; then
    VERSION="$2"
else
    VERSION="$(tr -d '[:space:]' < version.txt 2>/dev/null || true)"
    VERSION="${VERSION#v}"
fi

if [ -z "$VERSION" ]; then
    echo "error: version.txt is missing or empty; pass the version as the second argument" >&2
    exit 1
fi

DIST="${DIST_DIR:-dist}"
STAGE="$(mktemp -d)"
cleanup() { rm -rf "$STAGE"; }
trap cleanup EXIT

die() {
    echo "error: $*" >&2
    exit 1
}

CONTENT_EXCLUDES=(
    --include '.env.example'
    --exclude '.env'
    --exclude '.env.*'
    --exclude '.git'
    --exclude '.github'
    --exclude '/dist'
    --exclude '/tasks'
    --exclude '/lakasir-*'
    --exclude '*.bak'
    --exclude 'node_modules'
    --exclude 'vendor/bin'
    --exclude 'tests'
    --exclude '.phpunit.cache'
    --exclude '.phpunit.result.cache'
    --exclude '.agents'
    --exclude '.claude'
    --exclude '.memory'
    --exclude '.playwright-mcp'
    --exclude '.lerd.yaml'
    --exclude '.mcp.json'
    --exclude '/opencode.json'
    --exclude '/docs/plan'
    --exclude '/*.sql'
    --exclude 'storage/logs/*.log'
    --exclude 'storage/framework/views/*'
    --exclude 'storage/framework/cache/*'
    --exclude 'storage/framework/sessions/*'
    --exclude 'storage/framework/testing*'
    --exclude 'storage/app/*'
    --exclude 'storage/debugbar'
    --exclude 'bootstrap/cache/*'
    --exclude 'public/storage'
    --exclude 'public/tmp'
    --exclude 'public/hot'
)

prepare_storage() {
    local base="$1"

    mkdir -p \
        "$base/storage/app/public" \
        "$base/storage/app/tmp" \
        "$base/storage/framework/cache/data" \
        "$base/storage/framework/sessions" \
        "$base/storage/framework/views" \
        "$base/storage/logs" \
        "$base/bootstrap/cache"
}

make_zip() {
    local directory="$1"
    local output="$2"

    mkdir -p "$(dirname "$output")"
    output="$(cd "$(dirname "$output")" && pwd)/$(basename "$output")"
    rm -f "$output"

    find "$directory" -exec touch -t 202001010000.00 {} + 2>/dev/null || true

    (cd "$directory" && find . | sort | TZ=UTC zip -q -X "$output" -@)
}

assert_archive() {
    local archive="$1"
    local prefix="${2:-}"
    local listing
    listing="$(unzip -Z1 "$archive")"

    local forbidden=(
        "${prefix}.env"
    )

    local prefixes=(
        "${prefix}tests/"
        "${prefix}node_modules/"
        "${prefix}vendor/phpunit/"
        "${prefix}vendor/pestphp/"
        "${prefix}vendor/bin/pest"
        "${prefix}vendor/bin/phpunit"
    )

    local empty_dirs=(
        "${prefix}storage/framework/views"
        "${prefix}storage/framework/cache"
        "${prefix}storage/framework/sessions"
        "${prefix}storage/logs"
        "${prefix}bootstrap/cache"
        "${prefix}storage/app/public"
        "${prefix}storage/app/tmp"
    )

    for entry in "${forbidden[@]}"; do
        if grep -qxF "$entry" <<<"$listing"; then
            die "$(basename "$archive") must not contain $entry"
        fi
    done

    for prefix in "${prefixes[@]}"; do
        if grep -q "^${prefix}" <<<"$listing"; then
            die "$(basename "$archive") must not contain ${prefix}"
        fi
    done

    for directory in "${empty_dirs[@]}"; do
        local contents
        contents="$(grep -E "^${directory}/.*[^/]$" <<<"$listing" || true)"

        if [ -n "$contents" ] && grep -qvE '/\.gitignore$' <<<"$contents"; then
            die "$(basename "$archive") must ship ${directory}/ empty"
        fi
    done
}

write_readme() {
    local target="$1"

    cat > "$target" <<'TXT'
Lakasir - shared hosting install
================================

Requirements
------------
* PHP 8.4 or newer - this release does not run on 8.2 or 8.3.
* PHP extensions: bcmath, ctype, curl, dom, fileinfo, filter, gd, hash,
  iconv, intl, mbstring, openssl, pdo, pdo_mysql, session, sodium,
  tokenizer, xml, zip.
* MySQL 5.7+ or MariaDB 10.3+.

Files
-----
  lakasir_app/    -> upload to /home/<user>/lakasir_app   (NOT the docroot)
  public_html/    -> upload the *contents* to /home/<user>/public_html

Steps
-----
1. Upload both folders. lakasir_app must stay outside public_html.
2. In /home/<user>/lakasir_app copy .env.example to .env and edit it:
       APP_URL=https://your-domain.example
       DB_DATABASE / DB_USERNAME / DB_PASSWORD
       PUBLIC_PATH=/home/<user>/public_html
   PUBLIC_PATH is required. Without it every asset URL and the in-app updater
   still look for lakasir_app/public, which does not exist.
3. Create the database and import nothing - the app creates its own tables.
4. Generate the application key (SSH or the host's terminal):
       cd /home/<user>/lakasir_app
       php artisan key:generate
5. Create the tables and the first user:
       php artisan migrate --force
       php artisan db:seed --class=UserSeeder --force
       php artisan db:seed --class=PermissionSeeder --force
       php artisan db:seed --class=PaymentMethodSeeder --force
6. Open https://your-domain.example and sign in with the user from step 5.

No CLI on the host?
-------------------
   Set INSTALL_TOKEN in .env, open https://your-domain.example/install.php?token=<token>
   once, then delete install.php. The installer runs the application key:generate
   for you, so APP_KEY may stay empty in .env.

Uploaded images
---------------
public_html/storage and public_html/tmp serve uploaded files through PHP by
default. If your host supports symlinks (cPanel "File Manager -> Link" or SSH),
delete those two folders and point them at the app storage instead - that is
faster:
       ln -s ../lakasir_app/storage/app/public public_html/storage
       ln -s ../lakasir_app/storage/app/tmp    public_html/tmp

Scheduled jobs
--------------
Add these cron entries (cPanel -> Cron Jobs):

       * * * * * php /home/<user>/lakasir_app/artisan schedule:run >> /dev/null 2>&1
       0 3 * * * php /home/<user>/lakasir_app/artisan app:update >> /dev/null 2>&1

The second line keeps the app updated. Do not rely on the Update button for
large updates: a shared host usually kills the request before it finishes.

Updating manually
-----------------
Upload a newer lakasir-<version>-shared-hosting.zip over the same two folders,
keeping .env and storage/ from your install.
TXT
}

write_shared_env() {
    local target="$1"

    cat > "$target" <<'ENV'
# Lakasir shared-hosting environment.
# Requires PHP 8.4+ with: bcmath, ctype, curl, dom, fileinfo, filter, gd,
# hash, iconv, intl, mbstring, openssl, pdo, pdo_mysql, session, sodium,
# tokenizer, xml, zip.
APP_NAME=Lakasir
APP_ENV=production
APP_LOCAL=en
APP_KEY=
APP_DEBUG=false
APP_URL=https://your-domain.example

# Absolute path to the docroot. Required - the app lives outside it.
PUBLIC_PATH=/home/USER/public_html

LOG_CHANNEL=stack
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=USER_lakasir
DB_USERNAME=USER_lakasir
DB_PASSWORD=

CACHE_DRIVER=file
SESSION_DRIVER=file
SESSION_LIFETIME=120
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
UPLOAD_DISK=public
TMP_DISK=tmp

SELLING_METHOD=normal
SPA_MODE=false
DARK_MODE=false

SANCTUM_EXPIRATION_MINUTES=43200
ENV
}

write_shared_htaccess() {
    local source="$1"
    local target="$2"

    awk '
        { print }
        /RewriteEngine On/ && !done {
            done = 1
            print ""
            print "    # Uploaded files go through PHP unless a real file exists (no symlink needed)"
            print "    RewriteCond %{REQUEST_FILENAME} !-f"
            print "    RewriteRule ^storage/(.*)$ storage/index.php [L,QSA]"
            print "    RewriteCond %{REQUEST_FILENAME} !-f"
            print "    RewriteRule ^tmp/(.*)$ tmp/index.php [L,QSA]"
        }
    ' "$source" > "$target"

    printf '\nDirectoryIndex index.php index.html\n' >> "$target"
}

passthrough_template() {
    cat <<'PHP'
<?php

$segment = '__SEGMENT__';
$disk = '__DISK__';

$root = realpath(__DIR__.'/../../lakasir_app/storage/app/'.$disk);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
$path = (string) preg_replace('#^/'.preg_quote($segment, '#').'/?#', '', $path);

if ($root === false) {
    http_response_code(404);

    exit;
}

$target = realpath($root.'/'.ltrim($path, '/'));

if ($target === false || ! str_starts_with($target, $root.DIRECTORY_SEPARATOR) || ! is_file($target)) {
    http_response_code(404);

    exit;
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($target) ?: 'application/octet-stream';

header('Content-Type: '.$mime);
header('Content-Length: '.filesize($target));
header('Cache-Control: public, max-age=604800');
readfile($target);
PHP
}

write_installer() {
    local target="$1"

    cat > "$target" <<'PHP'
<?php

$appPath = __DIR__.'/../lakasir_app';

if (file_exists($appPath.'/.installed')) {
    http_response_code(404);

    exit;
}

require $appPath.'/vendor/autoload.php';

Dotenv\Dotenv::createImmutable($appPath)->safeLoad();

$token = (string) ($_ENV['INSTALL_TOKEN'] ?? '');

if ($token === '' || ! hash_equals($token, (string) ($_GET['token'] ?? ''))) {
    http_response_code(404);

    exit;
}

header('Content-Type: text/plain; charset=utf-8');

if (file_exists($appPath.'/.env') === false) {
    echo "lakasir_app/.env is missing\n";

    exit;
}

$application = require $appPath.'/bootstrap/app.php';
$kernel = $application->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

if (blank(config('app.key'))) {
    $status = $kernel->call('key:generate', ['--force' => true]);
    echo 'key:generate: '.($status === 0 ? 'ok' : 'failed')."\n";

    if ($status !== 0) {
        echo "APP_KEY could not be written. Add it to lakasir_app/.env by hand, or use the CLI path in the readme.\n";

        exit;
    }
}

$steps = [
    ['migrate', ['--force' => true]],
    ['db:seed', ['--class' => 'UserSeeder', '--force' => true]],
    ['db:seed', ['--class' => 'PermissionSeeder', '--force' => true]],
    ['db:seed', ['--class' => 'PaymentMethodSeeder', '--force' => true]],
];

$failed = false;

foreach ($steps as [$command, $arguments]) {
    $status = $kernel->call($command, $arguments);
    echo $command.': '.($status === 0 ? 'ok' : 'failed')."\n";
    $failed = $failed || $status !== 0;
}

if ($failed) {
    exit;
}

file_put_contents($appPath.'/.installed', date('c'));
echo "installed\n";
PHP
}

write_passthrough_dir() {
    local directory="$1"
    local segment="$2"
    local disk="$3"

    mkdir -p "$directory"
    passthrough_template | sed -e "s/__SEGMENT__/$segment/g" -e "s/__DISK__/$disk/g" > "$directory/index.php"

    cat > "$directory/.htaccess" <<'HTACCESS'
DirectoryIndex index.php
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
HTACCESS
}

build_standard() {
    local archive="$DIST/lakasir-${VERSION}.zip"

    rsync -a "${CONTENT_EXCLUDES[@]}" "$ROOT/" "$STAGE/"

    prepare_storage "$STAGE"
    printf '%s\n' "$VERSION" > "$STAGE/version.txt"

    [ -f "$STAGE/.env.example" ] || die ".env.example is missing from the tree"
    [ ! -e "$STAGE/.env" ] || die ".env leaked into the staging tree"
    [ -f "$STAGE/public/build/manifest.json" ] || die "public/build/manifest.json is missing; run npm run build first"
    [ -d "$STAGE/vendor" ] || die "vendor/ is missing; run composer install --no-dev first"

    make_zip "$STAGE" "$archive"
    assert_archive "$archive"

    echo "$archive"
}

build_shared() {
    local archive="$DIST/lakasir-${VERSION}-shared-hosting.zip"
    local app="$STAGE/lakasir_app"
    local docroot="$STAGE/public_html"

    mkdir -p "$app" "$docroot"

    rsync -a "${CONTENT_EXCLUDES[@]}" \
        app bootstrap config database lang resources routes vendor storage artisan composer.json \
        "$app/"

    prepare_storage "$app"
    rm -f "$app"/bootstrap/cache/*.php
    printf '%s\n' "$VERSION" > "$app/version.txt"
    write_shared_env "$app/.env.example"

    rsync -a \
        --exclude 'storage' \
        --exclude 'tmp' \
        --exclude 'hot' \
        --exclude '.htaccess' \
        --exclude 'index.php' \
        public/ "$docroot/"

    sed "s#__DIR__\.'/\.\./#__DIR__.'/../lakasir_app/#g" public/index.php > "$docroot/index.php"
    write_shared_htaccess public/.htaccess "$docroot/.htaccess"
    cp "$docroot/.htaccess" "$docroot/.htaccess.example"

    write_passthrough_dir "$docroot/storage" storage public
    write_passthrough_dir "$docroot/tmp" tmp tmp
    write_installer "$docroot/install.php"
    write_readme "$STAGE/README-INSTALL.txt"

    [ -f "$app/.env.example" ] || die "lakasir_app/.env.example is missing"
    [ ! -e "$app/.env" ] || die ".env leaked into lakasir_app"
    [ ! -e "$app/public" ] || die "lakasir_app/public must not exist"
    [ ! -L "$docroot/storage" ] || die "public_html/storage must be a real directory"
    [ -f "$docroot/build/manifest.json" ] || die "public_html/build/manifest.json is missing; run npm run build first"
    grep -q "lakasir_app/vendor/autoload.php" "$docroot/index.php" || die "public_html/index.php does not point into lakasir_app"

    make_zip "$STAGE" "$archive"
    assert_archive "$archive" 'lakasir_app/'

    echo "$archive"
}

case "$MODE" in
    standard) build_standard ;;
    shared) build_shared ;;
esac
