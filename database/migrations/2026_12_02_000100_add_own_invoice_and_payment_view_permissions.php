<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['view own invoices', 'view own fee payments'] as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            $studentRole = Role::where('name', 'student')->where('guard_name', 'web')->first();
            $studentRole?->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep user-assigned permissions when rolling back.
    }
};
