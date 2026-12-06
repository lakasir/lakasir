# Installation

Lakasir ships two archives per release. Pick the one that matches how you can
deploy:

| Archive | For |
| --- | --- |
| `lakasir-<version>.zip` | a server where you run PHP from a shell: VPS, docker, lerd/Herd, shared host with SSH |
| `lakasir-<version>-shared-hosting.zip` | cPanel-class hosting: no composer, no npm, no node, and `public_html` separated from the app folder |

Both archives are built from the same tree and contain the production
`vendor/` and the compiled frontend assets, so **neither one needs composer or
npm on the server**. Both can be updated from inside the app.

## Requirements

PHP **8.4 or newer**. The `composer.json` platform requirement refuses to boot
on 8.2 or 8.3, which is still the default on many hosts.

Required PHP extensions:

```
bcmath ctype curl dom fileinfo filter gd hash iconv intl mbstring
openssl pdo pdo_mysql session sodium tokenizer xml zip
```

`zip` is needed to install updates, `dom`/`mbstring` by the PDF writer
(dompdf), `gd` for product image thumbnails and `intl` by Filament.

MySQL 5.7+ or MariaDB 10.3+.

---

## Standard install

```bash
unzip lakasir-<version>.zip -d /var/www/lakasir
cd /var/www/lakasir
cp .env.example .env
```

Edit `.env`: `APP_URL`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, and the
service hosts (`DB_HOST`, `REDIS_HOST`, `MAIL_HOST`) for your setup. Leave
`PUBLIC_PATH` empty — a standard install serves from `<app>/public`.

```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=UserSeeder --force
php artisan db:seed --class=PermissionSeeder --force
php artisan db:seed --class=PaymentMethodSeeder --force
php artisan storage:link
```

Point the web server document root at `/var/www/lakasir/public` and open the
site. The first user is `superadmin@admin.com` / `password` unless
`ADMIN_EMAIL` / `ADMIN_PASSWORD` were set before seeding — change the password
immediately.

To build from source instead of using an archive:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan filament:assets
php artisan livewire:publish --assets
```

---

## Shared hosting install

```
/home/<user>/lakasir_app/     <- upload lakasir_app/* here (outside the docroot)
/home/<user>/public_html/     <- upload public_html/* here
```

1. Upload both folders from `lakasir-<version>-shared-hosting.zip`. Keep
   `lakasir_app` outside `public_html`.
2. `cp lakasir_app/.env.example lakasir_app/.env` and edit it:
   - `APP_URL=https://your-domain.example`
   - `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   - `PUBLIC_PATH=/home/<user>/public_html`

   `PUBLIC_PATH` is **required**. It is how the app knows the docroot is not
   `<app>/public`; without it every asset URL and the in-app updater point at a
   directory that does not exist.
3. Generate the key and create the tables:

   ```bash
   cd /home/<user>/lakasir_app
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --class=UserSeeder --force
   php artisan db:seed --class=PermissionSeeder --force
   php artisan db:seed --class=PaymentMethodSeeder --force
   ```

4. Open `https://your-domain.example` and sign in.

### Uploaded files

The archive ships `public_html/storage` and `public_html/tmp` as small PHP
passthrough scripts, because a zip cannot carry the symlinks
`storage:link` creates. They work, but every image goes through PHP.

If the host allows symlinks (SSH or cPanel *File Manager → Link*), remove those
two folders and link them instead — Apache then serves the files directly:

```bash
rm -rf public_html/storage public_html/tmp
ln -s ../lakasir_app/storage/app/public public_html/storage
ln -s ../lakasir_app/storage/app/tmp    public_html/tmp
```

### No CLI on the host

If the host has no SSH and no "Terminal" in cPanel, set `INSTALL_TOKEN` in
`.env` and open `https://your-domain.example/install.php?token=<token>` once.
The file ships in the archive: it generates the application key when `APP_KEY`
is empty, runs the migrations and the seeders, writes a `.installed` marker and
404s from then on. Delete the file afterwards.

### Cron

```cron
* * * * * php /home/<user>/lakasir_app/artisan schedule:run >> /dev/null 2>&1
0 3 * * * php /home/<user>/lakasir_app/artisan app:update >> /dev/null 2>&1
```

The first line runs the daily maintenance tasks. The second one keeps the app
updated: `app:update` compares `version.txt` against the latest release and does
nothing when they match.

---

## Updating

The in-app updater downloads the release archive named for the install it runs
in: `lakasir-<version>.zip` on a standard install, and
`lakasir-<version>-shared-hosting.zip` when `PUBLIC_PATH` is set. It copies the
application over `base_path()` and, on a shared install, the rebuilt docroot
over `public_path()`, then runs the migrations listed in `config/updater.php`.

- **cron is the reliable path.** `php artisan app:update` on a shared host runs
  outside the web server's `max_execution_time`. The Update page still works on
  hosts that allow long requests, but closing the tab can leave a half-copied
  `vendor/`.
- `.env`, `storage/`, and a `.htaccess` that already exists at the docroot are
  never overwritten.
- `public_html/build`, `css` and `js` are replaced, so a stale Vite manifest
  cannot survive the update.
- The archive must match the `sha256:` digest the release API reports, and the
  update is refused when the archive layout and the install disagree (shared
  archive without `PUBLIC_PATH`, or the standard archive on a shared install).
- `php artisan app:restore-app` unzips the most recent backup from
  `storage/app/backups` and rolls the migrations back.

---

## Troubleshooting

**Assets 404 after installing the shared archive.** `PUBLIC_PATH` is missing or
points at the wrong directory. It must be the absolute path of `public_html`.

**The panel loads without CSS.** `public_html/build/manifest.json` is missing —
the upload dropped the gitignored `build/` folder. Copy it again from the
archive.

**Uploaded images 404.** Either the passthrough folders were removed without
creating the symlinks, or `public_html/storage` points at the wrong place.

**Update says "No update archive found".** The release it is pointed at has no
asset matching its own layout. Check `config('updater.url')` (override with
`UPDATER_URL`) and the asset names on the release.

**Update says "You are already on the latest version" after a release.** The
tag was published as a prerelease: GitHub's `releases/latest` excludes them. A
release tag must not contain a hyphen (`1.2.0`, not `1.2.0-rc1`) to be picked up.
