<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $companies = DB::table('companies')->pluck('id');

        if ($companies->isEmpty()) {
            return;
        }

        $orphans = DB::table('roles')->whereNull('company_id')->get(['id', 'name', 'guard_name']);

        foreach ($orphans as $orphan) {
            $companyId = $this->companyFor($orphan->id, $companies);

            if ($companyId === null) {
                continue;
            }

            $duplicate = DB::table('roles')
                ->where('company_id', $companyId)
                ->where('name', $orphan->name)
                ->where('guard_name', $orphan->guard_name)
                ->value('id');

            if ($duplicate === null) {
                DB::table('roles')->where('id', $orphan->id)->update(['company_id' => $companyId]);

                continue;
            }

            $this->mergeInto($orphan->id, (int) $duplicate);
        }
    }

    public function down(): void {}

    private function companyFor(int $roleId, Collection $companies): ?int
    {
        $assigned = DB::table('model_has_roles')
            ->where('role_id', $roleId)
            ->whereNotNull('company_id')
            ->distinct()
            ->pluck('company_id');

        if ($assigned->count() === 1) {
            return (int) $assigned->first();
        }

        return $companies->count() === 1 ? (int) $companies->first() : null;
    }

    /**
     * The company already has a role with this name and guard, so the orphan
     * cannot take its place: fold its permissions and assignments into that
     * role and drop it, or the unique (company_id, name, guard_name) aborts.
     */
    private function mergeInto(int $orphanId, int $roleId): void
    {
        $permissions = DB::table('role_has_permissions')->where('role_id', $orphanId)->pluck('permission_id');

        foreach ($permissions as $permissionId) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }

        $assignments = DB::table('model_has_roles')->where('role_id', $orphanId)->get();

        foreach ($assignments as $assignment) {
            DB::table('model_has_roles')->insertOrIgnore([
                'role_id' => $roleId,
                'company_id' => $assignment->company_id,
                'model_id' => $assignment->model_id,
                'model_type' => $assignment->model_type,
            ]);
        }

        DB::table('model_has_roles')->where('role_id', $orphanId)->delete();
        DB::table('role_has_permissions')->where('role_id', $orphanId)->delete();
        DB::table('roles')->where('id', $orphanId)->delete();
    }
};
