<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

function uniqueIndexes(string $table): array
{
    $indexes = [];

    foreach (DB::select("SHOW INDEX FROM `{$table}`") as $row) {
        if ((int) $row->Non_unique !== 0 || $row->Key_name === 'PRIMARY') {
            continue;
        }

        $indexes[$row->Key_name][(int) $row->Seq_in_index] = $row->Column_name;
    }

    return array_map(fn (array $columns): array => array_values($columns), $indexes);
}

function runScopeUniqueMigration(): void
{
    $migration = require database_path('migrations/2026_12_02_000000_scope_unique_columns_to_company.php');
    $migration->up();
}

test('a fresh install already scopes every unique column to the company', function () {
    foreach (['members' => ['code', 'email'], 'settings' => ['key'], 'barcodes' => ['code']] as $table => $columns) {
        foreach ($columns as $column) {
            expect(uniqueIndexes($table))->toContain(['company_id', $column]);
        }
    }
});

test('the migration replaces a legacy single-column unique with the composite one', function () {
    foreach (['members' => 'code', 'settings' => 'key', 'barcodes' => 'code'] as $table => $column) {
        DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$table}_company_id_{$column}_unique`");
        DB::statement("ALTER TABLE `{$table}` ADD UNIQUE `{$table}_{$column}_unique` (`{$column}`)");
    }

    runScopeUniqueMigration();

    foreach (['members' => 'code', 'settings' => 'key', 'barcodes' => 'code'] as $table => $column) {
        $indexes = uniqueIndexes($table);

        expect($indexes)->not->toContain([$column])
            ->and($indexes)->toContain(['company_id', $column]);
    }
});

test('a second company can reuse a customer code', function () {
    DB::statement('ALTER TABLE `members` DROP INDEX `members_company_id_code_unique`');
    DB::statement('ALTER TABLE `members` DROP INDEX `members_company_id_email_unique`');
    DB::statement('ALTER TABLE `members` ADD UNIQUE `members_code_unique` (`code`)');
    DB::statement('ALTER TABLE `members` ADD UNIQUE `members_email_unique` (`email`)');

    runScopeUniqueMigration();

    $first = mockCompany('Toko Satu');
    \App\Models\Tenants\Member::create(['name' => 'A', 'code' => 'CUS0001']);

    $second = mockCompany('Toko Dua');
    \App\Models\Tenants\Member::create(['name' => 'B', 'code' => 'CUS0001']);

    expect($first->id)->not->toBe($second->id)
        ->and(DB::table('members')->where('code', 'CUS0001')->count())->toBe(2);
});
