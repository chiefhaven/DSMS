<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'review invoices' => 'review fee payments',
        'approve invoices' => 'approve fee payments',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $table = config('permission.table_names.role_has_permissions');
        foreach (self::PERMISSIONS as $sourceName => $name) {
            $source = Permission::where('name', $sourceName)
                ->where('guard_name', 'web')
                ->first();
            $permission = Permission::where('name', $name)
                ->where('guard_name', 'web')
                ->first();

            if (!$source || !$permission) {
                continue;
            }

            foreach (DB::table($table)->where('permission_id', $source->id)->get() as $assignment) {
                $row = (array) $assignment;
                $row['permission_id'] = $permission->id;
                DB::table($table)->insertOrIgnore($row);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the copied grants to avoid revoking existing access on rollback.
    }
};
