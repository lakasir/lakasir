<?php

namespace Database\Seeders;

use App\Constants\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as ModelsRole;

class PermissionSeeder extends Seeder
{
    public function run()
    {
        $this->deletePermission();
        $permissions = $this->getPermissions();
        $permissions->each(fn ($roles) => $this->savePermission($roles));
    }

    private function crudRolePermission(): array
    {
        return [
            [
                'role' => [Role::admin],
                'permissions' => [
                    'user' => [
                        'permission' => [
                            'c', 'r', 'u', 'd', 'assign',
                        ],
                        'guard' => ['web'],
                    ],
                    'category' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'product' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'product stock' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'member' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'selling' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'selling method' => [
                        'permission' => [
                            'set',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'payment method' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'cash drawer' => [
                        'permission' => [
                            'open', 'enable', 'close', 'movement',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'friend price' => [
                        'permission' => [
                            'use',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'friend price below cost' => [
                        'permission' => [
                            'use',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'enable secure initial price' => [
                        'permission' => [
                            '',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'secure initial price' => [
                        'permission' => [
                            'verify',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'currency' => [
                        'permission' => [
                            'u',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'role' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web'],
                    ],
                    'permission' => [
                        'permission' => [
                            'r',
                        ],
                        'guard' => ['web'],
                    ],
                    'cashier report' => [
                        'permission' => [
                            'generate',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'selling report' => [
                        'permission' => [
                            'generate',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'product report' => [
                        'permission' => [
                            'generate',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'purchasing report' => [
                        'permission' => [
                            'generate',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'import product' => [
                        'permission' => [
                            '',
                        ],
                        'guard' => ['web'],
                    ],
                    'default tax' => [
                        'permission' => [
                            'set',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'about' => [
                        'permission' => [
                            'r', 'u',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'detail initial price' => [
                        'permission' => [
                            'r',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'set the minimum stock notification' => [
                        'permission' => [
                            '',
                        ],
                        'guard' => ['sanctum'],
                    ],
                    'purchasing' => [
                        'permission' => [
                            'c', 'r', 'u', 'd', 'approve',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'stock opname' => [
                        'permission' => [
                            'c', 'r', 'u', 'd', 'approve',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'receivable' => [
                        'permission' => [
                            'r',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'receivable payment' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'voucher' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'print selling' => [
                        'permission' => [
                            'can',
                        ],
                        'guard' => ['web'],
                    ],
                    'print label' => [
                        'permission' => [
                            'can',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'revenue overview' => [
                        'permission' => [
                            'r',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'sales overview' => [
                        'permission' => [
                            'r',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'setting' => [
                        'permission' => [
                            'r', 'u',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'discount overview' => [
                        'permission' => [
                            'r',
                        ],
                        'guard' => ['web'],
                    ],
                    'supplier' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'table' => [
                        'permission' => [
                            'c', 'r', 'u', 'd',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'feature flag' => [
                        'permission' => [
                            'access',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'update app' => [
                        'permission' => [
                            'can',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'restore app' => [
                        'permission' => [
                            'can',
                        ],
                        'guard' => ['web', 'sanctum'],
                    ],
                    'general setting' => [
                        'permission' => [
                            'access',
                        ],
                        'guard' => ['web'],
                    ],
                    'channel setting' => [
                        'permission' => [
                            'access',
                        ],
                        'guard' => ['web'],
                    ],
                    'printer' => [
                        'permission' => [
                            'access',
                        ],
                        'guard' => ['web'],
                    ],
                    'report' => [
                        'permission' => [
                            'access',
                        ],
                        'guard' => ['web'],
                    ],
                ],
            ],
        ];
    }

    private function normalizeCrudPermission()
    {
        $normalize = [];
        foreach ($this->crudRolePermission() as $permissions) {
            foreach ($permissions['permissions'] as $feature => $crud) {
                $actions = [];
                for ($i = 0; $i < count($crud['permission']); $i++) {
                    $action = '';
                    switch ($crud['permission'][$i]) {
                        case 'c':
                            $action = "create $feature";
                            break;
                        case 'r':
                            $action = "read $feature";
                            break;
                        case 'u':
                            $action = "update $feature";
                            break;
                        case 'd':
                            $action = "delete $feature";
                            break;
                        default:
                            $action = $crud['permission'][$i]." $feature";
                            break;
                    }
                    $actions[$i] = $action;
                }
                foreach ($actions as $action) {
                    $normalize[] = [
                        'role' => $permissions['role'],
                        'action' => trim($action),
                        'guard' => $crud['guard'],
                    ];
                }
            }
        }

        return $normalize;
    }

    private function getPermissions(): Collection
    {
        return collect(array_merge($this->normalizeCrudPermission(), [

        ]));
    }

    private function savePermission($roles): void
    {
        foreach ($roles['guard'] as $guard) {
            $permission = Permission::firstOrCreate(['name' => $roles['action'], 'guard_name' => $guard]);
            $this->givePermissionToRole($roles['role'], $permission);
        }
    }

    private function givePermissionToRole($role, $permission): void
    {
        // Roles are per team, so the lookup must not match another shop's role
        // of the same name. create() would fill company_id from the current
        // team itself, but firstOrCreate cannot, hence the explicit pair.
        /** @var ModelsRole $role */
        $role = ModelsRole::firstOrCreate([
            'name' => $role[0],
            'company_id' => getPermissionsTeamId(),
        ]);
        $role->permissions()->syncWithoutDetaching($permission);
    }

    private function deletePermission()
    {
        Permission::query()
            ->whereNotIn('name', $this->getPermissions()->pluck('action'))
            ->where('guard_name', 'web')
            ->delete();
    }
}
