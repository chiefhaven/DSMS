<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AcademicDepartmentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'activitylog.enabled' => false,
        ]);

        (require base_path('vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub'))->up();
        (require base_path('database/migrations/2024_12_07_214253_create_departments_table.php'))->up();

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('instructors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('department_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('lessons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('department_id')->nullable();
            $table->timestamps();
        });

        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        Role::create(['name' => 'student', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_can_manage_academic_departments_and_used_departments_are_protected(): void
    {
        $admin = $this->createUserWithRole('Academic admin', 'admin');
        $this->actingAs($admin);

        $this->get(route('departments.index'))
            ->assertOk()
            ->assertSee('Academic departments')
            ->assertSee('Add department');

        $created = $this->postJson(route('departments.store'), [
            'name' => 'Theory',
            'code' => 'TH',
            'description' => 'Classroom instruction',
        ])->assertCreated()
            ->assertJsonPath('department.name', 'Theory');
        $departmentId = $created->json('department.id');

        $this->putJson(route('departments.update', $departmentId), [
            'name' => 'Theory and Safety',
            'code' => 'TH',
            'description' => null,
        ])->assertOk()
            ->assertJsonPath('department.name', 'Theory and Safety');

        DB::table('lessons')->insert([
            'id' => 'lesson-one',
            'department_id' => $departmentId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->deleteJson(route('departments.destroy', $departmentId))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This department is assigned to instructors or lessons and cannot be deleted.');

        DB::table('lessons')->delete();
        $this->deleteJson(route('departments.destroy', $departmentId))
            ->assertOk();
        $this->assertSoftDeleted('departments', ['id' => $departmentId]);
    }

    public function test_school_departments_routes_are_not_available_to_students(): void
    {
        $student = $this->createUserWithRole('Student', 'student');

        $this->actingAs($student)
            ->get(route('departments.index'))
            ->assertForbidden();
    }

    public function test_practical_and_theory_departments_cannot_be_deleted(): void
    {
        $admin = $this->createUserWithRole('Academic admin', 'admin');
        $this->actingAs($admin);

        foreach (['practical', 'theory'] as $name) {
            $department = Department::create(['name' => $name]);

            $this->deleteJson(route('departments.destroy', $department))
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Practical and theory departments cannot be deleted.');

            $this->assertDatabaseHas('departments', [
                'id' => $department->id,
                'deleted_at' => null,
            ]);
        }
    }

    private function createUserWithRole(string $name, string $role): User
    {
        $user = User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . '@example.test',
            'password' => bcrypt('password'),
        ]);
        $user->assignRole($role);
        $user->setRelation('notifications', collect());
        $user->setRelation('unreadNotifications', collect());

        return $user;
    }
}
