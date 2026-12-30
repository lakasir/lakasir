<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The path of an uploaded file holds the folder of the shop and the
     * encoded name of the file, together often more than 255 characters.
     */
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->text('file_path')->change();
        });
    }

    public function down(): void
    {
        DB::table('imports')->update(['file_path' => DB::raw('SUBSTR(file_path, 1, 255)')]);

        Schema::table('imports', function (Blueprint $table) {
            $table->string('file_path')->change();
        });
    }
};
