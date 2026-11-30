---
name: company-id-column-must-come-from-a-new-migration
description: Editing an existing create migration to add company_id silently skips installs that already ran it; always add the column in a new idempotent migration instead.
type: gotcha
---

# Never add `company_id` by editing an existing create migration

Commit `8f5af3f6` (stancl/tenancy → single-DB multi-company) rewrote
`create_settings_table`, `create_members_table` and
`create_barcodes_table` _in place_ to declare `company_id` plus a composite
unique. `2026_11_25_000002_add_company_id_to_business_tables.php`
deliberately skips those three tables on the assumption the create migration
supplies the column.

## Why

A create migration only runs once. Any database that had already executed the
pre-multi-company version has the entry in `migrations`, so the rewritten
`up()` never runs — the table keeps its old shape and never gains
`company_id`. The result is
`SQLSTATE[42S22]: Unknown column 'settings.company_id' in 'where clause'` on
every read, because `BelongsToCompany` adds a global scope that filters on that
column.

It also left an install-wide unique (`settings_key_unique`,
`members_code_unique`, `members_email_unique`, `barcodes_code_unique`), so a
second shop could not reuse a setting key or a barcode even after the column
existed.

Fresh installs and long-lived installs therefore diverge silently. Migrations
that pass CI on `migrate:fresh` say nothing about an existing database.

## How to apply

- Add the column in a **new** migration, guarded with
  `Schema::hasColumn(...)` so a fresh install is a no-op.
- Do not rely on "the create migration already has it" — check the live
  schema, not the migration files.
- Rebuild indexes by inspecting `show index` rather than assuming names; the
  same index can carry a legacy single-column name on one DB and a composite
  name on another.
- Reference implementation:
  `database/migrations/2026_11_28_030000_add_company_id_to_scoped_unique_tables.php`.

## Related

- [[php-artisan-here-is-a-lerd-wrapper]]
- Audit detail on Kanban card CARD-88.
