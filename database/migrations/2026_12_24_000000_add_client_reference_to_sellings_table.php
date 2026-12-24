<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The id an offline till gives a sale before it reaches the server. Unique, so a
     * sale replayed twice (a lost response, a second device tab) is stored once.
     */
    public function up(): void
    {
        if (Schema::hasColumn('sellings', 'client_reference')) {
            return;
        }

        Schema::table('sellings', function (Blueprint $table) {
            $table->string('client_reference', 64)->nullable()->unique()->after('code');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sellings', 'client_reference')) {
            return;
        }

        Schema::table('sellings', function (Blueprint $table) {
            $table->dropUnique(['client_reference']);
            $table->dropColumn('client_reference');
        });
    }
};
