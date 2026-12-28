<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('cash_movements', 'receivable_payment_id')) {
            return;
        }

        Schema::table('cash_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('receivable_payment_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cash_movements', function (Blueprint $table) {
            $table->dropColumn('receivable_payment_id');
        });
    }
};
