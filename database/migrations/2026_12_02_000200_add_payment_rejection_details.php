<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('payments', 'rejection_reason')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->text('rejection_reason')->nullable();
            });
        }

        if (!Schema::hasColumn('payments', 'rejected_by_user_id')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('rejected_by_user_id', 36)->nullable();
            });
        }

        if (!Schema::hasColumn('payments', 'rejected_at')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->timestamp('rejected_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        $columns = array_filter([
            'rejection_reason',
            'rejected_by_user_id',
            'rejected_at',
        ], fn ($column) => Schema::hasColumn('payments', $column));

        if ($columns !== []) {
            Schema::table('payments', function (Blueprint $table) use ($columns) {
                $table->dropColumn(array_values($columns));
            });
        }
    }
};
