<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'rejected_by_user_id')) {
                $table->string('rejected_by_user_id', 36)->nullable();
            }
            if (!Schema::hasColumn('invoices', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable();
            }
            if (!Schema::hasColumn('invoices', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable();
            }
        });
    }

    public function down(): void
    {
        $columns = array_filter([
            'rejected_by_user_id',
            'rejected_at',
            'rejection_reason',
        ], fn ($column) => Schema::hasColumn('invoices', $column));

        if ($columns !== []) {
            Schema::table('invoices', function (Blueprint $table) use ($columns) {
                $table->dropColumn(array_values($columns));
            });
        }
    }
};
