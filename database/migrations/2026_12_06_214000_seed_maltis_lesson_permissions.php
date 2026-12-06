<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'create maltis lesson records',
        'edit maltis lesson records',
        'delete maltis lesson records',
        'review maltis lesson records',
        'approve maltis lesson records',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            foreach (Role::whereIn('name', ['superAdmin', 'Super-Admin', 'admin'])->where('guard_name', 'web')->get() as $role) {
                $role->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permissions and role grants to avoid revoking access on rollback.
    }
};
