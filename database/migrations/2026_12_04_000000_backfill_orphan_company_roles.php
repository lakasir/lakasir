<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $companies = DB::table('companies')->pluck('id');

        if ($companies->isEmpty()) {
            return;
        }

        $orphans = DB::table('roles')->whereNull('company_id')->pluck('id');

        foreach ($orphans as $roleId) {
            $companyId = DB::table('model_has_roles')
                ->where('role_id', $roleId)
                ->whereNotNull('company_id')
                ->distinct()
                ->pluck('company_id');

            $target = $companyId->count() === 1
                ? $companyId->first()
                : ($companies->count() === 1 ? $companies->first() : null);

            if ($target !== null) {
                DB::table('roles')->where('id', $roleId)->update(['company_id' => $target]);
            }
        }
    }

    public function down(): void {}
};
