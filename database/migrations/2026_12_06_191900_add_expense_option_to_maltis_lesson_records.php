<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maltis_lesson_records', function (Blueprint $table) {
            $table->uuid('lesson_type_option_id')->nullable()->after('lesson_type');
            $table->foreign('lesson_type_option_id')
                ->references('id')
                ->on('expense_type_options')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('maltis_lesson_records', function (Blueprint $table) {
            $table->dropForeign(['lesson_type_option_id']);
            $table->dropColumn('lesson_type_option_id');
        });
    }
};
