<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Codes that are unique per shop, not per install. The create migrations
     * declare the composite today, but an install that ran the older version
     * kept a single-column unique on `code` / `key` and never gained the
     * composite one, so a second company could not reuse CUS0001.
     */
    private array $columns = [
        'members' => ['code', 'email'],
        'settings' => ['key'],
        'barcodes' => ['code'],
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $columns) {
            if (! Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            foreach ($columns as $column) {
                $this->dropSingleColumnUnique($table, $column);

                if (! $this->hasUniqueOn($table, ['company_id', $column])) {
                    Schema::table($table, function (Blueprint $blueprint) use ($column) {
                        $blueprint->unique(['company_id', $column]);
                    });
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->columns as $table => $columns) {
            foreach ($columns as $column) {
                if (! $this->hasUniqueOn($table, ['company_id', $column])) {
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($column) {
                    $blueprint->dropUnique(['company_id', $column]);
                });
            }
        }
    }

    /**
     * A unique index over exactly $column, whatever the install named it.
     */
    private function dropSingleColumnUnique(string $table, string $column): void
    {
        foreach ($this->uniqueIndexes($table) as $name => $indexColumns) {
            if ($indexColumns === [$column]) {
                Schema::table($table, function (Blueprint $blueprint) use ($name) {
                    $blueprint->dropUnique($name);
                });
            }
        }
    }

    private function hasUniqueOn(string $table, array $columns): bool
    {
        return in_array($columns, $this->uniqueIndexes($table), true);
    }

    /**
     * @return array<string, array<int, string>> index name => columns in order
     */
    private function uniqueIndexes(string $table): array
    {
        $indexes = [];

        foreach (DB::select("SHOW INDEX FROM `{$table}`") as $row) {
            if ((int) $row->Non_unique !== 0 || $row->Key_name === 'PRIMARY') {
                continue;
            }

            $indexes[$row->Key_name][(int) $row->Seq_in_index] = $row->Column_name;
        }

        return array_map(
            fn (array $columns): array => array_values($columns),
            $indexes,
        );
    }
};
