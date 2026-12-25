<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The id an offline till gives a cash movement before it reaches the server. Unique per
     * company, so a movement replayed twice (a lost response, a second tab) is stored once.
     */
    public function up(): void
    {
        if (Schema::hasColumn('cash_movements', 'client_reference')) {
            return;
        }

        Schema::table('cash_movements', function (Blueprint $table) {
            $table->string('client_reference', 64)->nullable()->after('reason');
            $table->unique([
                'company_id',
                'client_reference',
            ]);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('cash_movements', 'client_reference')) {
            return;
        }

        Schema::table('cash_movements', function (Blueprint $table) {
            $table->dropUnique([
                'company_id',
                'client_reference',
            ]);
            $table->dropColumn('client_reference');
        });
    }
};
