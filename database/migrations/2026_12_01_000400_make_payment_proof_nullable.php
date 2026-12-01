<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payments') || !Schema::hasColumn('payments', 'payment_proof')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->string('payment_proof')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep payment proofs nullable to preserve payments recorded without an upload.
    }
};
