<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The legacy `users.is_owner` column was true for anyone who signed up, so
     * the earlier backfill flagged every membership as ownership. One owner per
     * shop is recoverable: the first account the shop got, i.e. the lowest
     * user id among its members.
     */
    public function up(): void
    {
        DB::table('user_companies')->update(['is_owner' => false]);

        $owners = DB::table('user_companies')
            ->select('company_id', DB::raw('MIN(user_id) as user_id'))
            ->groupBy('company_id')
            ->get();

        foreach ($owners as $owner) {
            DB::table('user_companies')
                ->where('company_id', $owner->company_id)
                ->where('user_id', $owner->user_id)
                ->update(['is_owner' => true]);
        }
    }

    public function down(): void {}
};
