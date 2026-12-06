<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maltis_lesson_records', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->after('notes');
            $table->uuid('approved_by')->nullable()->after('status');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->foreign('approved_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
            $table->index(['status', 'entered_at']);
        });
    }

    public function down(): void
    {
        Schema::table('maltis_lesson_records', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropIndex(['status', 'entered_at']);
            $table->dropColumn(['status', 'approved_by', 'approved_at']);
        });
    }
};
