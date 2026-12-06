<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('satellites') && Schema::hasColumn('satellites', 'code')) {
            Schema::table('satellites', function (Blueprint $table) {
                $table->dropUnique(['code']);
                $table->dropColumn('code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('satellites') && ! Schema::hasColumn('satellites', 'code')) {
            Schema::table('satellites', function (Blueprint $table) {
                $table->string('code')->unique()->nullable()->after('name');
            });
        }
    }
};
