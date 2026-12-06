<?php

namespace Tests\Feature;

use App\Models\TrainingLevel;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TrainingLevelManagementTest extends TestCase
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
        (require base_path('database/migrations/2025_06_05_225458_create_training_levels_table.php'))->up();

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('students', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('trainingLevel_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        Role::create(['name' => 'student', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_can_manage_unused_custom_training_levels(): void
    {
        $this->actingAs($this->createUserWithRole('Training admin', 'admin'));

        $this->get(route('training-levels.index'))
            ->assertOk()
            ->assertSee('Training levels')
            ->assertSee('Add training level');

        $created = $this->postJson(route('training-levels.store'), ['name' => 'Road test'])
            ->assertCreated()
            ->assertJsonPath('training_level.name', 'Road test');
        $trainingLevelId = $created->json('training_level.id');

        $this->putJson(route('training-levels.update', $trainingLevelId), ['name' => 'Advanced road test'])
            ->assertOk()
            ->assertJsonPath('training_level.name', 'Advanced road test');

        $this->deleteJson(route('training-levels.destroy', $trainingLevelId))
            ->assertOk();
        $this->assertSoftDeleted('training_levels', ['id' => $trainingLevelId]);
    }

    public function test_required_training_levels_cannot_be_renamed_or_deleted(): void
    {
        $this->actingAs($this->createUserWithRole('Training admin', 'admin'));

        foreach (['registered', 'practical', 'theory', 'finished'] as $name) {
            $trainingLevel = TrainingLevel::create(['name' => $name]);

            $this->putJson(route('training-levels.update', $trainingLevel), ['name' => $name . ' updated'])
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Required training levels cannot be renamed.');
            $this->deleteJson(route('training-levels.destroy', $trainingLevel))
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Required training levels cannot be deleted.');

            $this->assertDatabaseHas('training_levels', [
                'id' => $trainingLevel->id,
                'name' => $name,
                'deleted_at' => null,
            ]);
        }
    }

    public function test_training_levels_assigned_to_even_soft_deleted_students_cannot_be_deleted(): void
    {
        $this->actingAs($this->createUserWithRole('Training admin', 'admin'));
        $trainingLevel = TrainingLevel::create(['name' => 'Road test']);

        DB::table('students')->insert([
            'id' => 'student-one',
            'trainingLevel_id' => $trainingLevel->id,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => now(),
        ]);

        $this->deleteJson(route('training-levels.destroy', $trainingLevel))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This training level is assigned to students and cannot be deleted.');

        $this->assertDatabaseHas('training_levels', [
            'id' => $trainingLevel->id,
            'deleted_at' => null,
        ]);
    }

    public function test_training_levels_routes_are_not_available_to_students(): void
    {
        $student = $this->createUserWithRole('Student', 'student');

        $this->actingAs($student)
            ->get(route('training-levels.index'))
            ->assertForbidden();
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
