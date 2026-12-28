<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('stocks', 'active_selling_price')) {
            return;
        }

        Schema::table('stocks', function (Blueprint $table) {
            $table->double('active_selling_price')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            $table->dropColumn('active_selling_price');
        });
    }
};
