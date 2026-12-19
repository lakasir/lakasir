<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sellings', 'channel')) {
            return;
        }

        Schema::table('sellings', function (Blueprint $table) {
            $table->string('channel', 32)->nullable()->after('fee');
        });
    }

    public function down(): void
    {
        Schema::table('sellings', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
    }
};
