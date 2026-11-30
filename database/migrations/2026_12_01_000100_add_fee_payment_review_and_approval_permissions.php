<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'review fee payments' => 'review invoices',
        'approve fee payments' => 'approve invoices',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $table = config('permission.table_names.model_has_permissions');
        foreach (self::PERMISSIONS as $name => $sourceName) {
            $permission = Permission::findOrCreate($name, 'web');
            $source = Permission::where('name', $sourceName)
                ->where('guard_name', 'web')
                ->first();

            if (!$source) {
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
        // Keep the new permissions and grants to avoid revoking access on rollback.
    }
};
