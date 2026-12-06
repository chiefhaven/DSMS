<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('satellites')) {
            return;
        }

        $satelliteId = (string) Str::uuid();
        $satellite = DB::table('satellites')->where('name', 'Daron')->first();

        if ($satellite) {
            $satelliteId = $satellite->id;
        } else {
            DB::table('satellites')->insert([
                'id' => $satelliteId,
                'name' => 'Daron',
                'address' => null,
                'phone' => null,
                'email' => null,
                'description' => 'Default main satellite.',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('classrooms') && Schema::hasColumn('classrooms', 'satellite_id')) {
            DB::table('classrooms')
                ->whereNull('satellite_id')
                ->update(['satellite_id' => $satelliteId]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('satellites')) {
            return;
        }

        $satellite = DB::table('satellites')->where('name', 'Daron')->first();

        if (! $satellite) {
            return;
        }

        if (Schema::hasTable('classrooms') && Schema::hasColumn('classrooms', 'satellite_id')) {
            DB::table('classrooms')
                ->where('satellite_id', $satellite->id)
                ->update(['satellite_id' => null]);
        }

        DB::table('satellites')->where('id', $satellite->id)->delete();
    }
};
