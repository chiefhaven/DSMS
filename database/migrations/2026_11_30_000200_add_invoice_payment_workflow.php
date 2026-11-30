<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (!Schema::hasColumn('payments', 'payment_method_id')) {
                $table->string('payment_method_id')->nullable();
            }
            if (!Schema::hasColumn('payments', 'payment_proof')) {
                $table->string('payment_proof')->nullable();
            }
            if (!Schema::hasColumn('payments', 'invoice_id')) {
                $table->unsignedBigInteger('invoice_id')->nullable()->index();
            }
            if (!Schema::hasColumn('payments', 'status')) {
                $table->string('status')->default('approved')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $columns = array_filter([
                Schema::hasColumn('payments', 'invoice_id') ? 'invoice_id' : null,
                Schema::hasColumn('payments', 'status') ? 'status' : null,
            ]);

            if ($columns !== []) {
                $table->dropColumn(array_values($columns));
            }
        });
    }
};
