<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('review invoices', 'web');
        Permission::findOrCreate('approve invoices', 'web');

        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'status')) {
                $table->string('status')->default('approved');
            }
            if (!Schema::hasColumn('invoices', 'payment_proof_path')) {
                $table->string('payment_proof_path')->nullable();
            }
            if (!Schema::hasColumn('invoices', 'reviewed_by_user_id')) {
                $table->string('reviewed_by_user_id', 36)->nullable();
            }
            if (!Schema::hasColumn('invoices', 'reviewed_at')) {
                $table->timestamp('reviewed_at')->nullable();
            }
            if (!Schema::hasColumn('invoices', 'approved_by_user_id')) {
                $table->string('approved_by_user_id', 36)->nullable();
            }
            if (!Schema::hasColumn('invoices', 'approved_at')) {
                $table->timestamp('approved_at')->nullable();
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $columns = array_filter([
                'status',
                'payment_proof_path',
                'reviewed_by_user_id',
                'reviewed_at',
                'approved_by_user_id',
                'approved_at',
            ], fn ($column) => Schema::hasColumn('invoices', $column));

            if ($columns !== []) {
                $table->dropColumn(array_values($columns));
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
