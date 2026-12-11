<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SystemActivitiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);

        (require base_path('vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub'))->up();

        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('administrator_id')->nullable();
            $table->string('instructor_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('administrators', function (Blueprint $table) {
            $table->id();
            $table->string('fname');
            $table->string('sname');
            $table->softDeletes();
        });
        Schema::create('instructors', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('fname');
            $table->string('sname');
            $table->softDeletes();
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->string('causer_type')->nullable();
            $table->string('causer_id')->nullable();
            $table->string('event')->nullable();
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        DB::table('administrators')->insert([
            'id' => 1,
            'fname' => 'Ari',
            'sname' => 'Admin',
        ]);
        DB::table('users')->insert([
            [
                'id' => '00000000-0000-4000-8000-000000000001',
                'name' => 'Unprivileged',
                'administrator_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => '00000000-0000-4000-8000-000000000002',
                'name' => 'Activity viewer',
                'administrator_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function test_system_activities_are_permission_protected_and_return_datatable_rows(): void
    {
        $this->actingAs(User::findOrFail('00000000-0000-4000-8000-000000000001'))
            ->get(route('system-activities.index'))
            ->assertNotFound();

        $this->actingAs(User::findOrFail('00000000-0000-4000-8000-000000000001'))
            ->getJson(route('system-activities.data'))
            ->assertNotFound();

        $permission = Permission::create([
            'name' => 'access management',
            'guard_name' => 'web',
        ]);
        $role = Role::create(['name' => 'activity-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo($permission);

        $user = User::findOrFail('00000000-0000-4000-8000-000000000002');
        $user->assignRole($role);

        $this->actingAs($user)
            ->get(route('system-activities.index'))
            ->assertOk()
            ->assertSee('System Activities')
            ->assertSee('system-activities-table');

        Activity::create([
            'description' => 'Updated system settings',
            'event' => 'updated',
            'properties' => [
                'attributes' => ['invoice_balance' => 200],
                'old' => ['invoice_balance' => 100],
            ],
            'causer_type' => User::class,
            'causer_id' => $user->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('system-activities.data', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'columns' => [
                    ['data' => 'description', 'name' => 'description', 'searchable' => true, 'orderable' => true, 'search' => ['value' => '', 'regex' => false]],
                    ['data' => 'performed_by', 'name' => 'performed_by', 'searchable' => false, 'orderable' => false, 'search' => ['value' => '', 'regex' => false]],
                    ['data' => 'created_at', 'name' => 'created_at', 'searchable' => false, 'orderable' => true, 'search' => ['value' => '', 'regex' => false]],
                ],
                'order' => [['column' => 2, 'dir' => 'desc']],
                'search' => ['value' => '', 'regex' => false],
            ]));
        $response->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.performed_by', 'Ari Admin');
        $this->assertSame(
                'Updated system settings Fields changed: Invoice Balance changed from 100 to 200.',
            $response->json('data.0.description')
        );
    }
}
