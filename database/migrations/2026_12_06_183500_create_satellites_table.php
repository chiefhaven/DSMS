<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('satellites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        if (Schema::hasTable('classrooms')) {
            Schema::table('classrooms', function (Blueprint $table) {
                $table->uuid('satellite_id')->nullable()->after('location');
                $table->foreign('satellite_id')->references('id')->on('satellites')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('classrooms') && Schema::hasColumn('classrooms', 'satellite_id')) {
            Schema::table('classrooms', function (Blueprint $table) {
                $table->dropForeign(['satellite_id']);
                $table->dropColumn('satellite_id');
            });
        }

        Schema::dropIfExists('satellites');
    }
};
