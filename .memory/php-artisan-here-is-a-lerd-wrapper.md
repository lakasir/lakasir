---
name: php-artisan-here-is-a-lerd-wrapper
description: The `php` on PATH is a lerd shim that strips DB_* env overrides, so DB_DATABASE=x php artisan migrate silently targets the main database. Use lerd_exec or --database= for isolated runs.
type: gotcha
---

# `php` on PATH is a lerd wrapper, not the host binary

`which php` resolves to `/home/sheenazien8/.local/share/lerd/bin/php`, a shell
script that execs `lerd php "$@"` (PHP 8.4 in the FPM container). The host
binary is `/usr/bin/php` (8.3, which fails this project's
`vendor/composer/platform_check.php`).

## Why

The wrapper does not forward the invoking shell's environment, so inline
prefixes disappear:

```bash
DB_DATABASE=lakasir_fresh_check php artisan migrate   # writes to `lakasir`
```

`config('database.connections.mysql.database')` still reports `lakasir`. This
is easy to misread as "the migration was a no-op" when it actually ran against
production-shaped data.

## How to apply

- Isolated runs: `php artisan migrate --database=testing` with
  `DB_DATABASE_TESTING` set in `.env.testing`, or go through `lerd_exec`.
- Verify the target first: `php artisan tinker --execute="echo DB::connection()->getDatabaseName();"`
- Two MySQL servers are reachable and they are **not** the same instance:
  `lerd-mysql` (what the app uses, `10.89.0.6`) and the `shared_mysql` docker
  container (`172.23.0.2`, also answers to `shared_mysql`). Checking a schema
  against the wrong one produces confusing mismatches.

## Related

- [[company-id-column-must-come-from-a-new-migration]]
