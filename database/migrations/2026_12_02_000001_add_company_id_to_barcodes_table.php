<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * barcodes is the one business table whose create migration declares
     * company_id but which installs that ran it before the multi-company
     * rewrite never gained the column, so CompanyScope fails on every
     * read (`Unknown column 'barcodes.company_id'`).
     *
     * The barcode belongs to a product, and a product belongs to a company,
     * so the value is copied from the product. A barcode without that product
     * is left alone — the foreign key is ON DELETE CASCADE, so there is none.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('barcodes', 'company_id')) {
            Schema::table('barcodes', function (Blueprint $table) {
                $table->foreignId('company_id')->nullable()->after('id')->index();
            });
        }

        DB::statement('
            UPDATE barcodes
            JOIN products ON products.id = barcodes.product_id
            SET barcodes.company_id = products.company_id
            WHERE barcodes.company_id IS NULL
        ');

        $this->dropSingleColumnUnique('barcodes', 'code');

        if (! $this->hasUniqueOn(['company_id', 'code'])) {
            Schema::table('barcodes', function (Blueprint $table) {
                $table->unique(['company_id', 'code']);
            });
        }
    }

    public function down(): void
    {
        if ($this->hasUniqueOn(['company_id', 'code'])) {
            Schema::table('barcodes', function (Blueprint $table) {
                $table->dropUnique(['company_id', 'code']);
            });
        }

        if (Schema::hasColumn('barcodes', 'company_id')) {
            Schema::table('barcodes', function (Blueprint $table) {
                $table->dropColumn('company_id');
            });
        }
    }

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

    private function hasUniqueOn(array $columns): bool
    {
        return in_array($columns, $this->uniqueIndexes('barcodes'), true);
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

        return array_map(fn (array $columns): array => array_values($columns), $indexes);
    }
};
