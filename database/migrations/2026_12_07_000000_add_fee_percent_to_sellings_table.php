<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sellings', 'fee_percent')) {
            return;
        }

        Schema::table('sellings', function (Blueprint $table) {
            $table->double('fee_percent')->nullable()->after('fee');
        });
    }

    public function down(): void
    {
        Schema::table('sellings', function (Blueprint $table) {
            $table->dropColumn('fee_percent');
        });
    }
};
