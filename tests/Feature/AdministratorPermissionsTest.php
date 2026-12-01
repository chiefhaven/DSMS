<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdministratorPermissionsTest extends TestCase
{
    private const BANK_NAME = 'CONTINENTAL DISCOUNT HOUSE LTD';
    private const BRANCH_NAME = 'UMODZI PARK AGENCY';
    private const OTHER_BRANCH_NAME = 'CHITAWIRA';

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
        foreach (['superAdmin', 'Super-Admin', 'admin', 'financeAdmin', 'instructor', 'student'] as $name) {
            Role::create(['name' => $name, 'guard_name' => 'web']);
        }
        (require base_path('database/migrations/2026_11_11_120000_seed_access_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_002000_seed_administrator_permissions.php'))->up();
        Permission::findOrCreate('process payroll', 'web');
        Schema::create('administrators', function (Blueprint $table) {
            $table->id();
            foreach (['fname', 'sname', 'gender', 'phone', 'address', 'date_of_birth', 'district_id', 'hr_department_id', 'designation_id', 'salary_grade_id', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_number', 'bank_account_type'] as $name) {
                $table->string($name)->nullable();
            }
            $table->decimal('basic_salary', 12, 2)->nullable();
            $table->date('employment_date')->nullable();
            $table->string('employment_type')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('hr_departments', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->softDeletes();
        });
        Schema::create('designations', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->softDeletes();
        });
        Schema::create('salary_grades', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('code');
            $table->string('name');
            $table->decimal('basic_salary', 12, 2);
            $table->softDeletes();
        });
        Schema::create('payrolls', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('instructor_id')->nullable();
            $table->unsignedBigInteger('administrator_id')->nullable();
            $table->string('payment_month');
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('allowances', 12, 2);
            $table->decimal('bonus', 12, 2);
            $table->decimal('deductions', 12, 2);
            $table->decimal('net_pay', 12, 2);
            $table->date('payment_date')->nullable();
            $table->string('status');
            $table->softDeletes();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->integer('administrator_id')->nullable();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->boolean('is_active')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('districts', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
        });
        DB::table('districts')->insert(['id' => 'central', 'name' => 'Central']);
        DB::table('administrators')->insert([
            'id' => 1, 'fname' => 'Example', 'sname' => 'Administrator',
            'bank_name' => self::BANK_NAME, 'bank_branch' => self::BRANCH_NAME,
        ]);
        DB::table('users')->insert([
            'id' => 'target', 'administrator_id' => 1, 'name' => 'Target',
            'email' => 'target@example.test', 'password' => 'original',
        ]);
        $this->target()->assignRole(['admin', 'instructor']);
    }

    public function test_viewer_sees_read_only_profile_and_role_based_navigation(): void
    {
        $role = Role::create(['name' => 'administrator-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('view administrators');
        $this->authenticate($role);
        $this->get('/administrators')->assertOk()->assertDontSee('Add Administrator');
        $row = $this->getJson('/administrators', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0');
        $this->assertStringContainsString('View Profile', $row['actions']);
        $this->assertStringNotContainsString('Edit Profile', $row['actions']);
        $this->assertStringNotContainsString('Delete', $row['actions']);
        $this->get('/administrators/1')->assertOk()->assertSee('Example Administrator')
            ->assertDontSee('Edit Profile')->assertDontSee('id="account-tab"', false)
            ->assertSee('id="hrm-tab"', false)->assertSee('Employment date')->assertDontSee('Basic salary')
            ->assertDontSee('Payroll history')
            ->assertDontSee('const account =', false);
        $this->getJson('/administrators/create')->assertForbidden();
        $this->postJson('/storeadministrator')->assertForbidden();
        $this->getJson('/editadministrator/1')->assertForbidden();
        $this->postJson('/updateadministrator')->assertForbidden();
        $this->deleteJson('/deleteadministrator/1')->assertForbidden();
        $this->putJson('/administrators/1/account')->assertForbidden();
        $this->assertStringContainsString('Administrators', view('layouts.partials.main_nav')->render());
    }

    public function test_payroll_permission_allows_salary_details_in_the_hrm_tab(): void
    {
        $role = Role::create(['name' => 'administrator-payroll-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo(['view administrators', 'process payroll']);
        $this->authenticate($role);
        DB::table('administrators')->where('id', 1)->update(['basic_salary' => 1234.50]);
        DB::table('payrolls')->insert([
            'id' => 'administrator-payroll',
            'administrator_id' => 1,
            'payment_month' => '2026-10',
            'basic_salary' => 1234.50,
            'allowances' => 100,
            'bonus' => 50,
            'deductions' => 25,
            'net_pay' => 1359.50,
            'payment_date' => '2026-11-05',
            'status' => 'Paid',
        ]);

        $this->get('/administrators/1')->assertOk()
            ->assertSee('id="hrm-tab"', false)
            ->assertSee('Basic salary')
            ->assertSee('K1,234.50')
            ->assertSee('Payroll history')
            ->assertSee('2026-10')
            ->assertSee('K1,359.50');
    }

    public function test_editing_profile_cannot_change_account_or_roles_without_separate_permissions(): void
    {
        $role = Role::create(['name' => 'administrator-editor', 'guard_name' => 'web']);
        $role->givePermissionTo('edit administrators');
        $this->authenticate($role);
        $this->get('/administrators/1/edit')->assertOk()
            ->assertSee('readonly')
            ->assertSee('Employment date')
            ->assertSee('Employment type')
            ->assertSee('End date')
            ->assertSee('Bank account details')
            ->assertSee('CONTINENTAL DISCOUNT HOUSE LTD')
            ->assertSee('UMODZI PARK AGENCY')
            ->assertDontSee('name="role"', false);
        $data = $this->profileData();
        $this->putJson('/administrators/1', array_merge($data, ['email' => 'other@example.test']))->assertForbidden();
        $this->putJson('/administrators/1', array_merge($data, ['password' => 'new-password']))->assertForbidden();
        $this->putJson('/administrators/1', array_merge($data, ['role' => 'superAdmin']))->assertForbidden();
        $this->putJson('/administrators/1', array_merge($data, ['role' => 'admin']))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => 'target', 'email' => 'target@example.test', 'password' => 'original']);
        $this->assertEqualsCanonicalizing(['admin', 'instructor'], $this->target()->getRoleNames()->all());
        $this->post('/updateadministrator', array_merge($data, ['administrator_id' => 1]))->assertRedirect(route('administrators.index'));
        $this->assertDatabaseHas('administrators', [
            'id' => 1,
            'fname' => 'Updated',
            'employment_date' => '2020-03-15',
            'employment_type' => 'Full time',
            'end_date' => '2025-03-14',
            'bank_name' => 'CONTINENTAL DISCOUNT HOUSE LTD',
            'bank_branch' => 'UMODZI PARK AGENCY',
            'bank_account_name' => 'Updated Administrator',
            'bank_account_number' => '000123456789',
            'bank_account_type' => 'Current',
        ]);
        $this->assertEqualsCanonicalizing(['admin', 'instructor'], $this->target()->getRoleNames()->all());
    }

    public function test_role_change_requires_permission_and_accepts_only_assignable_roles(): void
    {
        $role = Role::create(['name' => 'administrator-role-editor', 'guard_name' => 'web']);
        $role->givePermissionTo(['edit administrators', 'assign administrator roles']);
        $this->authenticate($role);
        $this->get('/administrators/1/edit')->assertOk()
            ->assertSee('Keep current roles')
            ->assertSee('value="financeAdmin"', false)
            ->assertDontSee('value="instructor"', false)
            ->assertDontSee('value="student"', false)
            ->assertDontSee('value="superAdmin"', false);
        $this->put('/administrators/1', array_merge($this->profileData(), ['role' => '']))
            ->assertRedirect(route('administrators.index'));
        $this->assertEqualsCanonicalizing(['admin', 'instructor'], $this->target()->getRoleNames()->all());
        $this->put('/administrators/1', array_merge($this->profileData(), ['role' => 'financeAdmin']))
            ->assertRedirect(route('administrators.index'));
        $this->assertSame(['financeAdmin'], $this->target()->getRoleNames()->all());
        $this->putJson('/administrators/1', array_merge($this->profileData(), ['role' => 'instructor']))
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->putJson('/administrators/1', array_merge($this->profileData(), ['role' => 'student']))
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->put('/administrators/1', array_merge($this->profileData(), ['role' => 'superAdmin']))
            ->assertForbidden();
        $this->assertSame(['financeAdmin'], $this->target()->getRoleNames()->all());
        $role->givePermissionTo('manage system');
        $this->authenticate($role);
        $this->get('/administrators/1/edit')->assertOk()->assertSee('value="superAdmin"', false);
        $this->put('/administrators/1', array_merge($this->profileData(), ['role' => 'superAdmin']))
            ->assertRedirect(route('administrators.index'));
        $this->assertSame(['superAdmin'], $this->target()->getRoleNames()->all());
    }

    public function test_accountless_profile_can_be_edited_without_creating_a_login(): void
    {
        DB::table('administrators')->insert(['id' => 2, 'fname' => 'No', 'sname' => 'Account']);
        $role = Role::create(['name' => 'accountless-editor', 'guard_name' => 'web']);
        $role->givePermissionTo('edit administrators');
        $this->authenticate($role);
        $data = $this->profileData();
        unset($data['email']);
        $this->put('/administrators/2', $data)->assertRedirect(route('administrators.index'));
        $this->assertDatabaseHas('administrators', ['id' => 2, 'fname' => 'Updated']);
        $this->assertDatabaseMissing('users', ['administrator_id' => 2]);
        $this->putJson('/administrators/2', array_merge($data, [
            'email' => 'new-account@example.test', 'role' => 'admin',
        ]))->assertForbidden();
        $this->assertDatabaseMissing('users', ['administrator_id' => 2]);
        $role->givePermissionTo('assign administrator roles');
        $this->authenticate($role);
        $this->putJson('/administrators/2', array_merge($data, [
            'email' => 'new-account@example.test', 'role' => 'financeAdmin',
        ]))->assertForbidden();
        $role->givePermissionTo('manage administrator accounts');
        $this->authenticate($role);
        $this->put('/administrators/2', array_merge($data, [
            'email' => 'new-account@example.test', 'role' => 'financeAdmin',
        ]))->assertRedirect(route('administrators.index'));
        $this->assertTrue(User::where('administrator_id', 2)->firstOrFail()->hasRole('financeAdmin'));
    }

    public function test_broad_administration_permission_alone_no_longer_authorizes_account_updates(): void
    {
        $role = Role::create(['name' => 'old-admin-manager', 'guard_name' => 'web']);
        $role->givePermissionTo('manage administration');
        $this->authenticate($role);
        $this->putJson('/administrators/1/account', [])->assertForbidden();
    }

    public function test_guests_cannot_access_administrator_actions(): void
    {
        $this->getJson('/administrators')->assertUnauthorized();
        $this->getJson('/viewadministrator')->assertUnauthorized();
        $this->putJson('/administrators/1', [])->assertUnauthorized();
        $this->deleteJson('/deleteadministrator/1')->assertUnauthorized();
    }

    public function test_creation_requires_role_assignment_and_deletion_has_its_own_permission(): void
    {
        $role = Role::create(['name' => 'administrator-creator', 'guard_name' => 'web']);
        $role->givePermissionTo('create administrators');
        $this->authenticate($role);
        $this->getJson('/addadministrator')->assertForbidden();
        $this->postJson('/administrators')->assertForbidden();
        $role->givePermissionTo('assign administrator roles');
        $this->authenticate($role);
        $this->get('/administrators/create')->assertOk()
            ->assertSee('Employment date')
            ->assertSee('Employment type')
            ->assertSee('End date')
            ->assertSee('Bank account details')
            ->assertSee('CONTINENTAL DISCOUNT HOUSE LTD')
            ->assertSee('UMODZI PARK AGENCY')
            ->assertDontSee('value="instructor"', false)
            ->assertDontSee('value="student"', false)
            ->assertDontSee('value="superAdmin"', false);
        $data = array_merge($this->profileData(), [
            'email' => 'new@example.test', 'username' => 'new-admin',
            'password' => 'password123', 'role' => 'financeAdmin',
            'employment_date' => '2021-06-01',
            'employment_type' => 'Contract',
            'end_date' => '2026-05-31',
        ]);
        $this->postJson('/administrators', array_merge($data, ['bank_branch' => self::OTHER_BRANCH_NAME]))
            ->assertUnprocessable()->assertJsonValidationErrors('bank_branch');
        $this->postJson('/administrators', array_merge($data, ['role' => 'student']))
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson('/administrators', array_merge($data, ['role' => 'instructor']))
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson('/administrators', array_merge($data, ['role' => 'superAdmin']))
            ->assertForbidden();
        $this->post('/administrators', $data)->assertRedirect(route('administrators.index'));
        $newUser = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertTrue($newUser->hasRole('financeAdmin'));
        $this->assertDatabaseHas('administrators', [
            'id' => $newUser->administrator_id,
            'employment_date' => '2021-06-01',
            'employment_type' => 'Contract',
            'end_date' => '2026-05-31',
            'bank_name' => self::BANK_NAME,
            'bank_branch' => self::BRANCH_NAME,
            'bank_account_name' => 'Updated Administrator',
            'bank_account_number' => '000123456789',
            'bank_account_type' => 'Current',
        ]);

        $role->givePermissionTo('manage system');
        $this->authenticate($role);
        $this->get('/administrators/create')->assertOk()->assertSee('value="superAdmin"', false);
        $systemAdminData = array_merge($data, [
            'email' => 'system@example.test',
            'username' => 'system-admin',
            'role' => 'superAdmin',
        ]);
        $this->post('/administrators', $systemAdminData)->assertRedirect(route('administrators.index'));
        $this->assertTrue(User::where('email', 'system@example.test')->firstOrFail()->hasRole('superAdmin'));

        $this->deleteJson('/administrators/'.$newUser->administrator_id)->assertForbidden();
        $role->givePermissionTo('delete administrators');
        $this->authenticate($role);
        $this->delete('/administrators/'.$newUser->administrator_id)->assertRedirect(route('administrators.index'));
        $this->assertSoftDeleted('administrators', ['id' => $newUser->administrator_id]);
        $this->assertSoftDeleted('users', ['id' => $newUser->id]);
    }

    public function test_migration_preserves_legacy_role_and_direct_grants_idempotently(): void
    {
        $role = Role::create(['name' => 'legacy-admin-manager', 'guard_name' => 'web']);
        $role->givePermissionTo('manage administration');
        DB::table(config('permission.table_names.model_has_permissions'))->insert([
            'permission_id' => Permission::findByName('manage administration', 'web')->id,
            'model_type' => (new User())->getMorphClass(), 'model_id' => 'direct-manager',
        ]);
        $migration = require base_path('database/migrations/2026_11_12_002000_seed_administrator_permissions.php');
        $migration->up();
        $migration->up();
        foreach ([
            'view administrators', 'create administrators', 'edit administrators', 'delete administrators',
            'manage administrator accounts', 'assign administrator roles',
        ] as $name) {
            $this->assertTrue($role->fresh()->hasPermissionTo($name));
            $this->assertDatabaseHas(config('permission.table_names.model_has_permissions'), [
                'permission_id' => Permission::findByName($name, 'web')->id,
                'model_type' => (new User())->getMorphClass(), 'model_id' => 'direct-manager',
            ]);
        }
    }

    public function test_add_form_lists_assignable_web_roles_excluding_student_and_instructor(): void
    {
        $role = Role::create(['name' => 'administrator-role-assigner', 'guard_name' => 'web']);
        $role->givePermissionTo(['create administrators', 'assign administrator roles']);
        $this->authenticate($role);

        $this->get('/administrators/create')->assertOk()
            ->assertSee('value="admin"', false)
            ->assertSee('value="financeAdmin"', false)
            ->assertDontSee('value="instructor"', false)
            ->assertDontSee('value="student"', false)
            ->assertDontSee('value="superAdmin"', false)
            ->assertDontSee('value="Super-Admin"', false);
    }

    private function profileData(): array
    {
        return [
            'first_name' => 'Updated', 'sir_name' => 'Administrator', 'email' => 'target@example.test',
            'address' => 'Address', 'gender' => 'male', 'date_of_birth' => '1990-01-01',
            'district' => 'Central', 'phone' => '123',
            'employment_date' => '2020-03-15', 'employment_type' => 'Full time', 'end_date' => '2025-03-14',
            'bank_name' => self::BANK_NAME,
            'bank_branch' => self::BRANCH_NAME,
            'bank_account_name' => 'Updated Administrator',
            'bank_account_number' => '000123456789',
            'bank_account_type' => 'Current',
        ];
    }

    private function target(): User
    {
        return User::where('id', 'target')->firstOrFail();
    }

    private function authenticate(Role $role): void
    {
        $user = new User(['name' => 'Administrator permissions test']);
        $user->id = 'manager';
        $user->setRelation('roles', collect([$role]));
        $user->setRelation('notifications', collect());
        $user->setRelation('unreadNotifications', collect());
        $this->actingAs($user);
    }
}
