<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The time zone belongs to the shop. An existing shop starts with the one
     * its owner chose, first in this shop and else in another one. Only this
     * column is written: stored dates and the profiles stay as they are.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('companies', 'timezone')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->string('timezone')->nullable();
            });
        }

        foreach (DB::table('companies')->whereNull('timezone')->pluck('id') as $companyId) {
            $timezone = DB::table('profiles')
                ->join('user_companies', 'user_companies.user_id', '=', 'profiles.user_id')
                ->where('user_companies.company_id', $companyId)
                ->where('user_companies.is_owner', true)
                ->whereNotNull('profiles.timezone')
                ->orderByRaw('profiles.company_id = ? desc', [$companyId])
                ->orderBy('profiles.id')
                ->pluck('profiles.timezone')
                ->first(fn (string $timezone): bool => in_array($timezone, timezone_identifiers_list(), true));

            if ($timezone !== null) {
                DB::table('companies')->where('id', $companyId)->update(['timezone' => $timezone]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};
