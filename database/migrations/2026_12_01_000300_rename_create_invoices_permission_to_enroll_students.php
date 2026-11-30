<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $legacy = Permission::where('name', 'create invoices')->where('guard_name', 'web')->first();
        $renamed = Permission::firstOrCreate([
            'name' => 'Enroll students',
            'guard_name' => 'web',
        ]);

        if ($legacy && $legacy->getKey() !== $renamed->getKey()) {
            foreach ([
                config('permission.table_names.model_has_permissions'),
                config('permission.table_names.role_has_permissions'),
            ] as $table) {
                foreach (DB::table($table)->where('permission_id', $legacy->getKey())->get() as $grant) {
                    $row = (array) $grant;
                    $row['permission_id'] = $renamed->getKey();
                    DB::table($table)->insertOrIgnore($row);
                }

                DB::table($table)->where('permission_id', $legacy->getKey())->delete();
            }

            $legacy->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the renamed permission and grants when rolling back.
    }
};
