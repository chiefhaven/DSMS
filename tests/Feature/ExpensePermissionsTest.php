<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\MaltisLessonApproved;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpensePermissionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.maintenance.enabled' => false,
        ]);
        (require base_path('vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub'))->up();
        foreach (['superAdmin', 'Super-Admin', 'admin', 'financeAdmin', 'instructor', 'student'] as $name) {
            Role::create(['name' => $name, 'guard_name' => 'web']);
        }
        (require base_path('database/migrations/2026_11_11_120000_seed_access_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_001000_seed_expense_permissions.php'))->up();
        (require base_path('database/migrations/2026_12_06_214000_seed_maltis_lesson_permissions.php'))->up();
        Schema::create('settings', fn (Blueprint $table) => $table->id());
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('student_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('administrators', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('fname');
            $table->string('sname');
            $table->softDeletes();
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('group');
            $table->string('added_by');
            $table->boolean('approved')->default(false);
            $table->string('group_type')->nullable();
            $table->string('description')->nullable();
            $table->decimal('amount')->default(0);
            $table->string('edited_by')->nullable();
            $table->string('approved_by')->nullable();
            $table->timestamp('date_approved')->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });
        Schema::create('expense_types', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('expense_type_options', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('expense_type_id');
            $table->string('name')->nullable();
            $table->boolean('requires_maltis')->default(false);
        });
        Schema::create('students', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('course_id')->nullable();
            $table->string('fname');
            $table->string('mname')->nullable();
            $table->string('sname');
            $table->string('trn')->nullable();
            $table->softDeletes();
        });
        Schema::create('expense_student', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
            $table->string('expense_id');
            $table->string('expense_type')->nullable();
            $table->decimal('amount')->nullable();
            $table->boolean('repeat')->nullable();
            $table->boolean('status')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_entered_by')->nullable();
            $table->string('payment_method')->nullable();
            $table->decimal('balance')->nullable();
            $table->decimal('paid')->nullable();
            $table->timestamps();
        });
        DB::table('administrators')->insert([
            ['id' => 'admin-1', 'fname' => 'Test', 'sname' => 'Admin'],
            ['id' => 'admin-2', 'fname' => 'Other', 'sname' => 'Admin'],
        ]);
        DB::table('expenses')->insert([
            ['id' => '00000000-0000-4000-8000-000000000011', 'group' => '01/01/2026', 'added_by' => 'admin-1', 'approved' => 0],
            ['id' => '00000000-0000-4000-8000-000000000012', 'group' => '02/01/2026', 'added_by' => 'admin-1', 'approved' => 1],
            ['id' => '00000000-0000-4000-8000-000000000013', 'group' => '03/01/2026', 'added_by' => 'admin-2', 'approved' => 0],
        ]);
        DB::table('expense_student')->insert([
            ['student_id' => 'student-1', 'expense_id' => '00000000-0000-4000-8000-000000000011'],
            ['student_id' => 'student-1', 'expense_id' => '00000000-0000-4000-8000-000000000012'],
        ]);
        (require base_path('database/migrations/2026_12_06_190500_create_maltis_lesson_records_table.php'))->up();
        (require base_path('database/migrations/2026_12_06_191900_add_expense_option_to_maltis_lesson_records.php'))->up();
        (require base_path('database/migrations/2026_12_06_213800_add_approval_workflow_to_maltis_lesson_records.php'))->up();
        (require base_path('database/migrations/2026_12_06_230500_add_rejection_details_to_maltis_lesson_records.php'))->up();
        (require base_path('database/migrations/2026_12_06_233000_add_review_stage_to_maltis_lesson_records.php'))->up();
    }

    public function test_reader_can_view_but_not_mutate_or_review_expenses(): void
    {
        $role = Role::create(['name' => 'expense-reader', 'guard_name' => 'web']);
        $role->givePermissionTo('view expenses');
        $this->authenticate($role);

        $this->get('/expenses')->assertOk()->assertDontSee('Add expense');
        $response = $this->getJson('/api/expenses')->assertOk()->json('data');
        $this->assertCount(2, $response);
        $this->assertStringContainsString('View', $response[0]['actions']);
        $this->assertStringNotContainsString('Edit', $response[0]['actions']);
        $this->assertStringNotContainsString('Delete', $response[0]['actions']);
        $this->get('/expenses/create')->assertForbidden();
        $this->get('/review-expense/00000000-0000-4000-8000-000000000011')->assertForbidden();
        $this->postJson('/expenses', [])->assertForbidden();
        $this->putJson('/expenses/00000000-0000-4000-8000-000000000011', [])->assertForbidden();
        $this->deleteJson('/expenses/00000000-0000-4000-8000-000000000011')->assertForbidden();
        $this->postJson('/removeStudent', ['student' => 'student-1', 'expenseId' => '00000000-0000-4000-8000-000000000011'])->assertForbidden();
        $this->postJson('/approveList', [])->assertForbidden();
        $this->get('/expensedownload/00000000-0000-4000-8000-000000000011')->assertForbidden();
        $this->get('/expense-payment-report/00000000-0000-4000-8000-000000000011')->assertForbidden();
        $html = view('layouts.partials.main_nav')->render();
        $this->assertStringContainsString('All expenses', $html);
        $this->assertStringNotContainsString('Add expense', $html);
    }

    public function test_student_linked_accounts_can_fetch_expense_type_options(): void
    {
        DB::table('students')->insert([
            'id' => 'student-1',
            'fname' => 'Test',
            'sname' => 'Student',
        ]);
        DB::table('expense_type_options')->insert([
            'id' => 'option-1',
            'expense_type_id' => 'type-1',
            'name' => 'Road test',
        ]);

        $studentRole = Role::findByName('student', 'web');
        $this->authenticate($studentRole);
        auth()->user()->student_id = 'student-1';

        $this->getJson('/api/getExpenseTypeOptions')
            ->assertOk()
            ->assertExactJson([['id' => 'option-1', 'name' => 'Road test']]);

        $unlinkedRole = Role::create(['name' => 'unlinked-expense-options', 'guard_name' => 'web']);
        $this->authenticate($unlinkedRole);
        $this->getJson('/api/getExpenseTypeOptions')->assertForbidden();

        $staffRole = Role::create(['name' => 'expense-type-viewer', 'guard_name' => 'web']);
        $staffRole->givePermissionTo('view expenses');
        $this->authenticate($staffRole);
        $this->getJson('/api/getExpenseTypeOptions')->assertOk();
    }

    public function test_creator_and_reviewer_have_independent_actions(): void
    {
        $role = Role::create(['name' => 'expense-creator', 'guard_name' => 'web']);
        $role->givePermissionTo('create expenses');
        $this->authenticate($role);
        $this->get('/expenses/create')->assertOk();
        $this->getJson('/api/fetch-expense-types')->assertOk()->assertExactJson([]);
        $this->postJson('/checkStudent', [])->assertUnprocessable();
        $this->getJson('/expense-student-search?student=Test')->assertOk()->assertExactJson([]);
        $this->postJson('/approveList', [])->assertForbidden();
        $this->assertStringContainsString('Add expense', view('layouts.partials.main_nav')->render());

        $reviewer = Role::create(['name' => 'expense-reviewer', 'guard_name' => 'web']);
        $reviewer->givePermissionTo('review expenses');
        $this->authenticate($reviewer);
        $this->getJson('/api/fetch-expense-types')->assertOk()->assertExactJson([]);
        $this->get('/review-expense/00000000-0000-4000-8000-000000000011')->assertOk()
            ->assertDontSee('@click="approveList"', false)
            ->assertDontSee('Edit Expense');
        $this->postJson('/approveList', [])->assertForbidden();
        $this->postJson('/removeStudent', ['student' => 'student-1', 'expenseId' => '00000000-0000-4000-8000-000000000011'])->assertOk();
        $this->assertDatabaseMissing('expense_student', ['student_id' => 'student-1', 'expense_id' => '00000000-0000-4000-8000-000000000011']);
        $reviewer->givePermissionTo('approve expenses');
        $this->authenticate($reviewer);
        $this->get('/review-expense/00000000-0000-4000-8000-000000000011')->assertOk()->assertSee('@click="approveList"', false);
        $this->postJson('/approveList', [])->assertUnprocessable();
    }

    public function test_expense_creation_returns_field_errors_for_inline_validation(): void
    {
        $role = Role::create(['name' => 'expense-inline-validation', 'guard_name' => 'web']);
        $role->givePermissionTo('create expenses');
        $this->authenticate($role);

        $this->postJson('/expenses', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expenseGroupName', 'students']);
    }

    public function test_approved_expenses_cannot_be_changed_or_deleted(): void
    {
        $role = Role::create(['name' => 'expense-editor', 'guard_name' => 'web']);
        $role->givePermissionTo(['edit expenses', 'delete expenses']);
        $this->authenticate($role);

        $this->put('/expenses/00000000-0000-4000-8000-000000000012', ['expenseGroupName' => 'changed', 'students' => [['id' => 'student-1']]])->assertRedirect();
        $this->postJson('/removeStudent', ['student' => 'student-1', 'expenseId' => '00000000-0000-4000-8000-000000000012'])->assertStatus(409);
        $this->deleteJson('/expenses/00000000-0000-4000-8000-000000000012')->assertStatus(409);
        $this->assertDatabaseHas('expenses', ['id' => '00000000-0000-4000-8000-000000000012', 'group' => '02/01/2026', 'approved' => 1]);
        $this->assertDatabaseHas('expense_student', ['student_id' => 'student-1', 'expense_id' => '00000000-0000-4000-8000-000000000012']);
    }

    public function test_admin_cannot_read_or_mutate_another_administrators_expense(): void
    {
        $role = Role::findByName('admin');
        $role->givePermissionTo(['view expenses', 'edit expenses', 'delete expenses']);

        $user = new User(['name' => 'Admin IDOR test']);
        $user->id = '00000000-0000-4000-8000-000000000001';
        $user->administrator_id = 'admin-1';
        $user->setRelation('roles', collect([$role]));
        $user->setRelation('notifications', collect());
        $user->setRelation('unreadNotifications', collect());
        $this->actingAs($user);

        $foreignId = '00000000-0000-4000-8000-000000000013';
        $this->get("/expenses/{$foreignId}/edit")->assertNotFound();
        $this->putJson("/expenses/{$foreignId}", ['expenseGroupName' => 'changed', 'students' => []])->assertNotFound();
        $this->deleteJson("/expenses/{$foreignId}")->assertNotFound();
        $this->postJson('/removeStudent', ['student' => 'student-1', 'expenseId' => $foreignId])->assertNotFound();
    }

    public function test_bulk_attendance_lookup_keeps_its_existing_access_boundary(): void
    {
        $role = Role::create(['name' => 'attendance-manager', 'guard_name' => 'web']);
        $role->givePermissionTo(['access management', 'manage operations']);
        $this->authenticate($role);
        $this->getJson('/expense-student-search?student=Test')->assertOk()->assertExactJson([]);
        $role->revokePermissionTo('access management');
        $this->authenticate($role);
        $this->getJson('/expense-student-search?student=Test')->assertForbidden();
    }

    public function test_expense_student_search_requires_verified_trn_except_for_trn_expenses(): void
    {
        $role = Role::create(['name' => 'expense-trn-selector', 'guard_name' => 'web']);
        $role->givePermissionTo('create expenses');
        $this->authenticate($role);

        DB::table('expense_types')->insert([
            ['id' => 'type-trn', 'name' => 'TRN'],
            ['id' => 'type-theory', 'name' => 'Theory'],
        ]);
        DB::table('students')->insert([
            [
                'id' => 'student-verified',
                'course_id' => 'course-1',
                'fname' => 'Test',
                'sname' => 'Verified',
                'trn' => 'TRN-123',
            ],
            [
                'id' => 'student-unverified',
                'course_id' => 'course-1',
                'fname' => 'Test',
                'sname' => 'Unverified',
                'trn' => null,
            ],
        ]);

        $nonTrnResults = $this->getJson('/expense-student-search?student=Test&expenseSelection=1&expenseGroupType=type-theory')
            ->assertOk()
            ->json();
        $this->assertSame(['student-verified'], array_column($nonTrnResults, 'id'));

        $trnResults = $this->getJson('/expense-student-search?student=Test&expenseSelection=1&expenseGroupType=type-trn')
            ->assertOk()
            ->json();
        $this->assertCount(2, $trnResults);
        $this->assertContains('student-verified', array_column($trnResults, 'id'));
        $this->assertContains('student-unverified', array_column($trnResults, 'id'));
    }

    public function test_expense_student_search_supports_trn_caps_results_and_ignores_deleted_students(): void
    {
        $role = Role::create(['name' => 'expense-student-search', 'guard_name' => 'web']);
        $role->givePermissionTo('create expenses');
        $this->authenticate($role);

        $students = [];
        for ($index = 1; $index <= 21; $index++) {
            $students[] = [
                'id' => 'search-student-'.$index,
                'course_id' => 'course-1',
                'fname' => 'Student',
                'sname' => 'Search '.$index,
                'trn' => 'TRN-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
                'deleted_at' => $index === 21 ? now() : null,
            ];
        }
        DB::table('students')->insert($students);

        $this->getJson('/expense-student-search?student=T')
            ->assertOk()
            ->assertExactJson([]);

        $results = $this->getJson('/expense-student-search?student=TRN-')
            ->assertOk()
            ->json();

        $this->assertCount(20, $results);
        $this->assertContains('TRN-001', array_column($results, 'trn'));
        $this->assertNotContains('search-student-21', array_column($results, 'id'));
        $this->assertSame(
            array_column($results, 'id'),
            collect($results)->sortBy('name')->pluck('id')->values()->all()
        );
    }

    public function test_expense_student_search_matches_name_parts_when_query_contains_spaces(): void
    {
        $role = Role::create(['name' => 'expense-spaced-student-search', 'guard_name' => 'web']);
        $role->givePermissionTo('create expenses');
        $this->authenticate($role);

        DB::table('students')->insert([
            'id' => 'student-no-middle-name',
            'course_id' => 'course-1',
            'fname' => 'Jane',
            'sname' => 'Doe',
        ]);

        $this->getJson('/expense-student-search?student='.urlencode('Jane Doe'))
            ->assertOk()
            ->assertJsonPath('0.id', 'student-no-middle-name')
            ->assertJsonPath('0.name', 'Jane Doe')
            ->assertJsonPath('0.fname', 'Jane')
            ->assertJsonPath('0.mname', null)
            ->assertJsonPath('0.sname', 'Doe');

        $this->getJson('/expense-student-search?student='.urlencode('Jane Nobody'))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_maltis_student_search_matches_name_parts_when_query_contains_spaces(): void
    {
        $this->authenticate(Role::findByName('superAdmin', 'web'));

        DB::table('students')->insert([
            'id' => 'maltis-student-no-middle-name',
            'course_id' => 'course-1',
            'fname' => 'Jane',
            'sname' => 'Doe',
        ]);

        $this->getJson('/maltis-lessons/student-search?student='.urlencode('Jane Doe'))
            ->assertOk()
            ->assertJsonPath('0.id', 'maltis-student-no-middle-name')
            ->assertJsonPath('0.name', 'Jane Doe');

        $this->getJson('/maltis-lessons/student-search?student=J')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_maltis_actions_require_their_assigned_role_permissions(): void
    {
        $creatorId = '00000000-0000-4000-8000-000000000011';
        $recordId = '00000000-0000-4000-8000-000000000025';
        $this->seedMaltisRecord($recordId, $creatorId);

        $reader = Role::create(['name' => 'maltis-reader', 'guard_name' => 'web']);
        $reader->givePermissionTo('access management');
        $this->authenticate($reader);
        $deniedResponses = [
            $this->postJson('/maltis-lessons', []),
            $this->putJson("/maltis-lessons/{$recordId}", []),
            $this->getJson("/maltis-lessons/{$recordId}/review"),
            $this->postJson("/maltis-lessons/{$recordId}/approve"),
            $this->deleteJson("/maltis-lessons/{$recordId}"),
        ];
        foreach ($deniedResponses as $response) {
            $this->assertContains($response->getStatusCode(), [403, 404]);
        }

        $reviewer = Role::create(['name' => 'maltis-reviewer', 'guard_name' => 'web']);
        $reviewer->givePermissionTo(['access management', 'review maltis lesson records']);
        $this->authenticate($reviewer);
        $this->getJson("/maltis-lessons/{$recordId}/review")->assertOk();
        $this->assertContains(
            $this->postJson("/maltis-lessons/{$recordId}/approve")->getStatusCode(),
            [403, 404]
        );
    }

    public function test_maltis_delete_permission_controls_record_deletion(): void
    {
        $recordId = '00000000-0000-4000-8000-000000000026';
        $this->seedMaltisRecord($recordId, '00000000-0000-4000-8000-000000000011');
        Storage::fake('local');
        Storage::disk('local')->put('maltis-lessons/original.jpg', 'proof');

        $role = Role::create(['name' => 'maltis-delete-manager', 'guard_name' => 'web']);
        $role->givePermissionTo('delete maltis lesson records');
        $this->authenticate($role);

        $this->deleteJson("/maltis-lessons/{$recordId}")->assertOk();
        $this->assertSoftDeleted('maltis_lesson_records', ['id' => $recordId]);
    }

    public function test_maltis_record_can_be_reviewed_and_approved_by_another_user(): void
    {
        $creatorId = '00000000-0000-4000-8000-000000000011';
        $approverId = '00000000-0000-4000-8000-000000000001';
        $recordId = '00000000-0000-4000-8000-000000000021';
        $studentId = '00000000-0000-4000-8000-000000000031';
        $studentUserId = '00000000-0000-4000-8000-000000000042';
        Notification::fake();
        $this->seedMaltisRecord($recordId, $creatorId);
        DB::table('users')->insert([
            'id' => $studentUserId,
            'name' => 'Jane Doe',
            'email' => 'jane@example.test',
            'student_id' => $studentId,
        ]);
        $studentUser = User::findOrFail($studentUserId);
        $this->authenticate(Role::findByName('superAdmin', 'web'), $approverId);

        $this->getJson("/maltis-lessons/{$recordId}")
            ->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('can_review', true)
            ->assertJsonPath('can_approve', false);

        $this->postJson("/maltis-lessons/{$recordId}/review")
            ->assertOk()
            ->assertJsonPath('status', 'reviewed');
        $this->assertDatabaseHas('maltis_lesson_records', [
            'id' => $recordId,
            'status' => 'reviewed',
            'reviewed_by' => $approverId,
        ]);
        $this->assertNotNull(DB::table('maltis_lesson_records')->where('id', $recordId)->value('reviewed_at'));
        $this->putJson("/maltis-lessons/{$recordId}", [
            'student_id' => '00000000-0000-4000-8000-000000000031',
            'lesson_type_option_id' => '00000000-0000-4000-8000-000000000041',
            'entered_at' => '2026-12-06 09:30:00',
            'notes' => 'changed',
        ])->assertStatus(409);
        $this->deleteJson("/maltis-lessons/{$recordId}")->assertStatus(409);

        $this->getJson("/maltis-lessons/{$recordId}")
            ->assertOk()
            ->assertJsonPath('can_approve', true);
        $this->postJson("/maltis-lessons/{$recordId}/approve")
            ->assertOk()
            ->assertJsonPath('status', 'approved');
        $this->assertDatabaseHas('maltis_lesson_records', [
            'id' => $recordId,
            'status' => 'approved',
            'approved_by' => $approverId,
        ]);
        $this->assertNotNull(DB::table('maltis_lesson_records')->where('id', $recordId)->value('created_at'));
        Notification::assertSentTo($studentUser, MaltisLessonApproved::class, function ($notification, $channels) use ($studentUser, $recordId, $studentId) {
            $databaseData = $notification->toDatabase($studentUser);
            $mailText = implode(' ', $notification->toMail($studentUser)->introLines);

            return $channels === ['database', SmsChannel::class, 'mail']
                && $databaseData['type'] === 'maltis_lesson_approved'
                && $databaseData['maltis_lesson_record_id'] === $recordId
                && $databaseData['student_id'] === $studentId
                && str_contains($notification->toSms($studentUser), 'entered.')
                && str_contains($notification->toSms($studentUser), 'Driving')
                && str_contains($mailText, 'approved');
        });
    }

    public function test_maltis_record_creation_does_not_notify_before_approval(): void
    {
        $studentId = '00000000-0000-4000-8000-000000000031';
        $studentUserId = '00000000-0000-4000-8000-000000000042';
        $approverId = '00000000-0000-4000-8000-000000000001';
        Notification::fake();
        Storage::fake('local');
        $this->seedMaltisRecord('00000000-0000-4000-8000-000000000027', '00000000-0000-4000-8000-000000000011');
        DB::table('users')->insert([
            'id' => $studentUserId,
            'name' => 'Jane Doe',
            'email' => 'jane@example.test',
            'student_id' => $studentId,
        ]);
        $this->authenticate(Role::findByName('superAdmin', 'web'), $approverId);

        $response = $this->postJson('/maltis-lessons', [
            'student_id' => $studentId,
            'lesson_type_option_id' => '00000000-0000-4000-8000-000000000041',
            'entered_at' => '2026-12-06T09:00:00',
            'proof' => UploadedFile::fake()->image('proof.jpg'),
        ])->assertCreated();

        $response->assertJsonPath('record.student_id', $studentId);
        Notification::assertNothingSent();
    }

    public function test_maltis_approver_can_open_review_without_review_permission(): void
    {
        $recordId = '00000000-0000-4000-8000-000000000032';
        $this->seedMaltisRecord($recordId, '00000000-0000-4000-8000-000000000011');
        $role = Role::create(['name' => 'maltis-approver-only', 'guard_name' => 'web']);
        $role->givePermissionTo('approve maltis lesson records');
        $this->authenticate(Role::findByName('superAdmin', 'web'));
        $this->postJson("/maltis-lessons/{$recordId}/review")->assertOk();
        $this->authenticate($role);

        $this->getJson("/maltis-lessons/{$recordId}/review")
            ->assertOk()
            ->assertJsonPath('can_approve', true);
    }

    public function test_maltis_record_creator_cannot_approve_their_own_record(): void
    {
        $creatorId = '00000000-0000-4000-8000-000000000001';
        $recordId = '00000000-0000-4000-8000-000000000022';
        $this->seedMaltisRecord($recordId, $creatorId);
        $role = Role::create(['name' => 'maltis-approver-no-self-approve', 'guard_name' => 'web']);
        $role->givePermissionTo(['approve maltis lesson records', 'review maltis lesson records']);
        $this->authenticate($role, $creatorId);
        $this->postJson("/maltis-lessons/{$recordId}/review")->assertOk();

        $this->postJson("/maltis-lessons/{$recordId}/approve")->assertForbidden();
        $this->assertDatabaseHas('maltis_lesson_records', ['id' => $recordId, 'status' => 'reviewed']);
    }

    public function test_super_admin_can_review_and_approve_their_own_maltis_records(): void
    {
        $creatorId = '00000000-0000-4000-8000-000000000001';
        $approvedRecordId = '00000000-0000-4000-8000-000000000029';
        $this->seedMaltisRecord($approvedRecordId, $creatorId);
        $this->authenticate(Role::findByName('superAdmin', 'web'), $creatorId);

        $this->getJson("/maltis-lessons/{$approvedRecordId}/review")
            ->assertOk()
            ->assertJsonPath('can_review', true)
            ->assertJsonPath('can_approve', false)
            ->assertJsonPath('can_reject', false);
        $this->postJson("/maltis-lessons/{$approvedRecordId}/review")
            ->assertOk()
            ->assertJsonPath('status', 'reviewed');
        $this->getJson("/maltis-lessons/{$approvedRecordId}/review")
            ->assertOk()
            ->assertJsonPath('can_approve', true);
        $this->postJson("/maltis-lessons/{$approvedRecordId}/approve")
            ->assertOk()
            ->assertJsonPath('status', 'approved');
    }

    public function test_maltis_record_can_be_rejected_with_a_required_reason(): void
    {
        $creatorId = '00000000-0000-4000-8000-000000000011';
        $rejecterId = '00000000-0000-4000-8000-000000000001';
        $recordId = '00000000-0000-4000-8000-000000000027';
        $this->seedMaltisRecord($recordId, $creatorId);
        $this->authenticate(Role::findByName('superAdmin', 'web'), $rejecterId);

        $this->postJson("/maltis-lessons/{$recordId}/reject")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rejection_reason');

        $this->postJson("/maltis-lessons/{$recordId}/reject", [
            'rejection_reason' => 'The screenshot does not show the lesson date.',
        ])->assertOk()->assertJsonPath('status', 'rejected');

        $this->assertDatabaseHas('maltis_lesson_records', [
            'id' => $recordId,
            'status' => 'rejected',
            'rejected_by' => $rejecterId,
            'rejection_reason' => 'The screenshot does not show the lesson date.',
        ]);
        $this->assertNotNull(DB::table('maltis_lesson_records')->where('id', $recordId)->value('rejected_at'));
        $this->getJson("/maltis-lessons/{$recordId}")
            ->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('rejection_reason', 'The screenshot does not show the lesson date.')
            ->assertJsonPath('rejecter_name', 'MaLTIS approver')
            ->assertJsonPath('can_approve', false);

        $this->putJson("/maltis-lessons/{$recordId}", [
            'student_id' => '00000000-0000-4000-8000-000000000031',
            'lesson_type_option_id' => '00000000-0000-4000-8000-000000000041',
            'entered_at' => '2026-12-06 09:30:00',
            'notes' => 'changed',
        ])->assertStatus(409);
        $this->deleteJson("/maltis-lessons/{$recordId}")->assertStatus(409);
    }

    public function test_maltis_record_creator_cannot_reject_their_own_record(): void
    {
        $creatorId = '00000000-0000-4000-8000-000000000001';
        $recordId = '00000000-0000-4000-8000-000000000028';
        $this->seedMaltisRecord($recordId, $creatorId);
        $role = Role::create(['name' => 'maltis-approver-no-self-reject', 'guard_name' => 'web']);
        $role->givePermissionTo(['approve maltis lesson records', 'review maltis lesson records']);
        $this->authenticate($role, $creatorId);
        $this->postJson("/maltis-lessons/{$recordId}/review")->assertOk();

        $this->postJson("/maltis-lessons/{$recordId}/reject", [
            'rejection_reason' => 'A reason',
        ])->assertForbidden();
        $this->assertDatabaseHas('maltis_lesson_records', ['id' => $recordId, 'status' => 'reviewed']);
    }

    public function test_pending_maltis_record_can_be_edited_without_replacing_proof(): void
    {
        $creatorId = '00000000-0000-4000-8000-000000000011';
        $recordId = '00000000-0000-4000-8000-000000000023';
        $studentId = '00000000-0000-4000-8000-000000000031';
        $optionId = '00000000-0000-4000-8000-000000000041';
        $this->seedMaltisRecord($recordId, $creatorId, 'original-notes');
        $this->authenticate(Role::findByName('superAdmin', 'web'));

        $this->putJson("/maltis-lessons/{$recordId}", [
            'student_id' => $studentId,
            'lesson_type_option_id' => $optionId,
            'entered_at' => '2026-12-06 09:30:00',
            'notes' => 'updated notes',
        ])->assertOk();

        $this->assertDatabaseHas('maltis_lesson_records', [
            'id' => $recordId,
            'notes' => 'updated notes',
            'proof_path' => 'maltis-lessons/original.jpg',
            'status' => 'pending',
        ]);
    }

    public function test_approved_maltis_records_cannot_be_edited_or_deleted(): void
    {
        $recordId = '00000000-0000-4000-8000-000000000024';
        $this->seedMaltisRecord($recordId, '00000000-0000-4000-8000-000000000011');
        DB::table('maltis_lesson_records')->where('id', $recordId)->update(['status' => 'approved']);
        $this->authenticate(Role::findByName('superAdmin', 'web'));

        $this->putJson("/maltis-lessons/{$recordId}", [
            'student_id' => '00000000-0000-4000-8000-000000000031',
            'lesson_type_option_id' => '00000000-0000-4000-8000-000000000041',
            'entered_at' => '2026-12-06 09:30:00',
            'notes' => 'changed',
        ])->assertStatus(409);
        $this->deleteJson("/maltis-lessons/{$recordId}")->assertStatus(409);
        $this->assertDatabaseHas('maltis_lesson_records', [
            'id' => $recordId,
            'status' => 'approved',
            'notes' => 'original-notes',
        ]);
    }

    public function test_check_student_requires_an_approved_matching_maltis_record(): void
    {
        $role = Role::create(['name' => 'expense-trn-message-selector', 'guard_name' => 'web']);
        $role->givePermissionTo('create expenses');
        $this->authenticate($role);

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
            $table->softDeletes();
        });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
            $table->softDeletes();
        });

        DB::table('expense_types')->insert([
            'id' => 'type-theory',
            'name' => 'Theory',
        ]);
        DB::table('expense_type_options')->insert([
            ['id' => 'option-theory', 'expense_type_id' => 'type-theory', 'name' => 'Theory I', 'requires_maltis' => true],
            ['id' => 'option-other', 'expense_type_id' => 'type-theory', 'name' => 'Theory II', 'requires_maltis' => false],
        ]);
        DB::table('students')->insert([
            'id' => 'student-unverified',
            'course_id' => 'course-1',
            'fname' => 'Test',
            'sname' => 'Unverified',
            'trn' => null,
        ]);
        DB::table('invoices')->insert([
            'student_id' => 'student-unverified',
        ]);

        DB::table('maltis_lesson_records')->insert([
            'id' => '00000000-0000-4000-8000-000000000057',
            'student_id' => 'student-unverified',
            'lesson_type' => 'Theory II',
            'lesson_type_option_id' => 'option-other',
            'entered_at' => '2026-12-06 09:00:00',
            'proof_path' => 'maltis-lessons/test.jpg',
            'status' => 'approved',
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $checkStudent = [
            'student' => 'student-unverified',
            'expenseTypesOption' => 'option-theory',
        ];

        $this->postJson('/checkStudent', $checkStudent)->assertOk()->assertJson([
            'feedback' => 'error',
            'message' => 'Theory I MaLTIS lessons not entered for Test Unverified, cannot be added to this expense.',
        ]);

        DB::table('maltis_lesson_records')
            ->where('id', '00000000-0000-4000-8000-000000000057')
            ->update([
                'lesson_type_option_id' => 'option-theory',
                'status' => 'pending',
                'approved_at' => null,
            ]);

        $this->postJson('/checkStudent', $checkStudent)->assertOk()->assertJsonPath('feedback', 'error')
            ->assertJsonPath('message', 'Theory I MaLTIS lessons not entered for Test Unverified, cannot be added to this expense.');

        DB::table('maltis_lesson_records')
            ->where('id', '00000000-0000-4000-8000-000000000057')
            ->update(['status' => 'approved', 'approved_at' => now()]);

        $this->postJson('/checkStudent', $checkStudent)->assertOk()->assertJson([
            'feedback' => 'error',
            'message' => 'A verified TRN is required to add this student to Theory expenses.',
        ]);

        Schema::create('licence_classes', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('class');
        });
        Schema::create('courses', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('licence_class_id');
            $table->softDeletes();
        });
        Schema::create('expense_type_licence_class', function (Blueprint $table) {
            $table->string('expense_type_id');
            $table->string('licence_class_id');
        });
        DB::table('expense_types')->insert(['id' => 'type-trn', 'name' => 'TRN']);
        DB::table('expense_type_options')->insert([
            'id' => 'option-trn',
            'expense_type_id' => 'type-trn',
            'name' => 'TRN',
        ]);
        DB::table('licence_classes')->insert(['id' => 'class-b', 'class' => 'B']);
        DB::table('courses')->insert([
            'id' => 'course-1',
            'licence_class_id' => 'class-b',
            'deleted_at' => null,
        ]);
        DB::table('expense_type_licence_class')->insert([
            'expense_type_id' => 'type-trn',
            'licence_class_id' => 'class-b',
        ]);

        $this->postJson('/checkStudent', [
            'student' => 'student-unverified',
            'expenseTypesOption' => 'option-trn',
        ])->assertOk()->assertJsonPath('feedback', 'success');

        DB::table('students')->where('id', 'student-unverified')->update(['trn' => 'TRN-123']);
        DB::table('expense_type_licence_class')->insert([
            'expense_type_id' => 'type-theory',
            'licence_class_id' => 'class-b',
        ]);
        $this->postJson('/checkStudent', [
            'student' => 'student-unverified',
            'expenseTypesOption' => 'option-other',
        ])->assertOk()->assertJsonPath('feedback', 'success');
    }

    public function test_expense_store_rejects_students_without_an_approved_matching_maltis_record(): void
    {
        $role = Role::create(['name' => 'expense-maltis-check', 'guard_name' => 'web']);
        $role->givePermissionTo('create expenses');
        $this->authenticate($role);

        $expenseTypeId = '00000000-0000-4000-8000-000000000061';
        $optionId = '00000000-0000-4000-8000-000000000062';
        $studentId = '00000000-0000-4000-8000-000000000063';
        DB::table('expense_types')->insert([
            'id' => $expenseTypeId,
            'name' => 'Driving',
        ]);
        DB::table('expense_type_options')->insert([
            'id' => $optionId,
            'expense_type_id' => $expenseTypeId,
            'name' => 'Driving lesson',
            'requires_maltis' => true,
        ]);
        DB::table('students')->insert([
            'id' => $studentId,
            'course_id' => 'course-1',
            'fname' => 'Jane',
            'sname' => 'Doe',
        ]);
        DB::table('maltis_lesson_records')->insert([
            'id' => '00000000-0000-4000-8000-000000000064',
            'student_id' => $studentId,
            'lesson_type' => 'Driving lesson',
            'lesson_type_option_id' => $optionId,
            'entered_at' => '2026-12-06 09:00:00',
            'proof_path' => 'maltis-lessons/pending.jpg',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/expenses', [
            'expenseGroupName' => '07/12/2026',
            'expenseGroupType' => $expenseTypeId,
            'students' => [[
                'studentId' => $studentId,
                'studentName' => 'Jane Doe',
                'expenseTypesOption' => $optionId,
                'expenseTypesOptionAmount' => 500,
                'expenses' => [['pivot' => ['repeat' => 0]]],
            ]],
        ])->assertUnprocessable()
            ->assertJson([
                'message' => 'Driving lesson MaLTIS lessons for Jane Doe have not been entered. The student cannot be added to this expense; please contact an administrator.',
            ]);

        $this->assertDatabaseCount('expenses', 3);
    }

    public function test_expense_store_does_not_require_maltis_record_for_trn_expenses(): void
    {
        $role = Role::create(['name' => 'expense-trn-maltis-exemption', 'guard_name' => 'web']);
        $role->givePermissionTo('create expenses');
        $user = new User(['name' => 'Expense test']);
        $user->id = '00000000-0000-4000-8000-000000000001';
        $user->administrator_id = 'admin-1';
        $user->setRelation('roles', collect([$role]));
        $user->setRelation('notifications', collect());
        $user->setRelation('unreadNotifications', collect());
        $this->actingAs($user);

        $expenseTypeId = '00000000-0000-4000-8000-000000000071';
        $optionId = '00000000-0000-4000-8000-000000000072';
        $studentId = '00000000-0000-4000-8000-000000000073';
        DB::table('expense_types')->insert(['id' => $expenseTypeId, 'name' => 'TRN']);
        DB::table('expense_type_options')->insert([
            'id' => $optionId,
            'expense_type_id' => $expenseTypeId,
            'name' => 'TRN',
        ]);
        DB::table('students')->insert([
            'id' => $studentId,
            'course_id' => 'course-1',
            'fname' => 'Jane',
            'sname' => 'Doe',
        ]);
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

        $this->postJson('/expenses', [
            'expenseGroupName' => '07/12/2026',
            'expenseGroupType' => $expenseTypeId,
            'students' => [[
                'studentId' => $studentId,
                'studentName' => 'Jane Doe',
                'expenseTypesOption' => $optionId,
                'expenseTypesOptionAmount' => 500,
                'expenses' => [['pivot' => ['repeat' => 0]]],
            ]],
        ])->assertOk();

        $this->assertDatabaseHas('expense_student', [
            'student_id' => $studentId,
            'expense_type' => $optionId,
        ]);
    }

    public function test_migration_preserves_qualified_role_and_direct_grants(): void
    {
        $role = Role::create(['name' => 'legacy-expense-manager', 'guard_name' => 'web']);
        $role->givePermissionTo(['access management', 'manage administration']);
        $partial = Role::create(['name' => 'system-only', 'guard_name' => 'web']);
        $partial->givePermissionTo('manage system');
        $user = new User();
        $user->id = 'legacy-direct';
        foreach (['access management', 'manage system'] as $name) {
            DB::table(config('permission.table_names.model_has_permissions'))->insert([
                'permission_id' => Permission::findByName($name)->id,
                'model_type' => $user->getMorphClass(),
                'model_id' => $user->id,
            ]);
        }
        (require base_path('database/migrations/2026_11_12_001000_seed_expense_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_001000_seed_expense_permissions.php'))->up();

        $this->assertTrue($role->fresh()->hasPermissionTo('edit expenses'));
        $this->assertFalse($role->fresh()->hasPermissionTo('approve expenses'));
        $this->assertFalse($partial->fresh()->hasPermissionTo('delete expenses'));
        $this->assertDatabaseHas(config('permission.table_names.model_has_permissions'), [
            'permission_id' => Permission::findByName('approve expenses')->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);
    }

    private function seedMaltisRecord(string $recordId, string $creatorId, string $notes = 'original-notes'): void
    {
        $studentId = '00000000-0000-4000-8000-000000000031';
        $optionId = '00000000-0000-4000-8000-000000000041';
        foreach ([
            ['id' => $creatorId, 'name' => 'MaLTIS creator'],
            ['id' => '00000000-0000-4000-8000-000000000001', 'name' => 'MaLTIS approver'],
        ] as $user) {
            DB::table('users')->updateOrInsert(['id' => $user['id']], ['name' => $user['name']]);
        }
        DB::table('students')->updateOrInsert(
            ['id' => $studentId],
            ['course_id' => 'course-1', 'fname' => 'Jane', 'sname' => 'Doe']
        );
        DB::table('expense_types')->updateOrInsert(
            ['id' => '00000000-0000-4000-8000-000000000051'],
            ['name' => 'Lesson', 'is_active' => true]
        );
        DB::table('expense_type_options')->updateOrInsert(
            ['id' => $optionId],
            ['expense_type_id' => '00000000-0000-4000-8000-000000000051', 'name' => 'Driving']
        );
        DB::table('maltis_lesson_records')->insert([
            'id' => $recordId,
            'student_id' => $studentId,
            'lesson_type' => 'Driving',
            'lesson_type_option_id' => $optionId,
            'entered_at' => '2026-12-06 09:00:00',
            'proof_path' => 'maltis-lessons/original.jpg',
            'notes' => $notes,
            'created_by' => $creatorId,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function authenticate(Role $role, string $userId = '00000000-0000-4000-8000-000000000001'): void
    {
        $user = new User(['name' => 'Expense test']);
        $user->id = $userId;
        $user->setRelation('roles', collect([$role]));
        $user->setRelation('notifications', collect());
        $user->setRelation('unreadNotifications', collect());
        $this->actingAs($user);
    }
}
