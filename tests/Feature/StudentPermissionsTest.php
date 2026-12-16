<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Invoice;
use App\Notifications\StudentTrnApprovalRequestedNotification;
use App\Notifications\StudentTrnChangeRejectedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ViewErrorBag;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentPermissionsTest extends TestCase
{
    private const ACCOUNT_STUDENT = '00000000-0000-4000-8000-000000000022';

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
        (require base_path('database/migrations/2026_11_12_000200_seed_student_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_000400_seed_lesson_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_000500_seed_classroom_fleet_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_001000_seed_expense_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_15_000300_seed_student_account_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_25_000100_seed_student_trn_permission.php'))->up();
        (require base_path('database/migrations/2026_11_25_000200_seed_student_trn_entry_permission.php'))->up();
        (require base_path('database/migrations/2026_11_25_000500_seed_student_trn_approval_permission.php'))->up();

        Schema::create('instructors', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->softDeletes();
        });
        Schema::create('fleets', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('instructor_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('classrooms', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->softDeletes();
        });
        Schema::create('classroom_instructor', function (Blueprint $table) {
            $table->string('classroom_id');
            $table->string('instructor_id');
        });
        Schema::create('students', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('sname')->nullable();
            $table->string('status')->nullable();
            $table->string('phone')->nullable();
            $table->string('gender')->nullable();
            $table->string('address')->nullable();
            $table->string('date_of_birth')->nullable();
            $table->string('district_id')->nullable();
            $table->string('signature')->nullable();
            $table->string('trn')->nullable();
            $table->string('trn_picture')->nullable();
            $table->string('fleet_id')->nullable();
            $table->string('classroom_id')->nullable();
            $table->string('course_id')->nullable();
            $table->string('trainingLevel_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        foreach (['users', 'invoices', 'attendances'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->string('id')->primary();
                $table->string('student_id')->nullable();
                if ($name === 'attendances') {
                    $table->string('lesson_id')->nullable();
                }
                if ($name === 'invoices') {
                    $table->string('status')->nullable();
                }
                if ($name === 'users') {
                    $table->string('name')->nullable();
                    $table->string('email')->nullable();
                }
                $table->timestamps();
                $table->softDeletes();
            });
        }
        (require base_path('database/migrations/2026_11_25_000400_create_student_trn_approval_requests_table.php'))->up();
        Schema::create('districts', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
        });
        Schema::create('training_levels', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->softDeletes();
        });
        Schema::create('courses', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name')->nullable();
            $table->string('trainingLevel_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('lessons', function (Blueprint $table) {
            $table->string('id')->primary();
        });
        Schema::create('course_lesson', function (Blueprint $table) {
            $table->string('course_id');
            $table->string('lesson_id');
            $table->unsignedInteger('lesson_quantity')->default(0);
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });
        DB::table('training_levels')->insert([['id' => 'theory', 'name' => 'theory'], ['id' => 'practical', 'name' => 'practical']]);
        DB::table('instructors')->insert([['id' => 'one'], ['id' => 'two']]);
        DB::table('fleets')->insert([['id' => 'fleet-one', 'instructor_id' => 'one'], ['id' => 'fleet-two', 'instructor_id' => 'two']]);
        DB::table('classrooms')->insert(['id' => 'class-one']);
        DB::table('classroom_instructor')->insert(['classroom_id' => 'class-one', 'instructor_id' => 'one']);
        DB::table('students')->insert([
            ['id' => 'car', 'fname' => 'Car', 'status' => 'In progress', 'fleet_id' => 'fleet-one', 'classroom_id' => null, 'created_at' => now()],
            ['id' => 'class', 'fname' => 'Class', 'status' => 'In progress', 'fleet_id' => null, 'classroom_id' => 'class-one', 'created_at' => now()],
            ['id' => 'other', 'fname' => 'Other', 'status' => 'In progress', 'fleet_id' => 'fleet-two', 'classroom_id' => null, 'created_at' => now()],
        ]);
    }

    public function test_default_grants_and_seeder_are_idempotent(): void
    {
        (require base_path('database/migrations/2026_11_12_000200_seed_student_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_15_000300_seed_student_account_permissions.php'))->up();
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('create students'));
        $this->assertFalse(Role::findByName('admin')->hasPermissionTo('delete students'));
        $this->assertTrue(Role::findByName('superAdmin')->hasPermissionTo('approve student TRN'));
        $this->assertFalse(Role::findByName('admin')->hasPermissionTo('approve student TRN'));
        $this->assertTrue(Role::findByName('financeAdmin')->hasPermissionTo('view all students'));
        $this->assertFalse(Role::findByName('instructor')->hasPermissionTo('view all students'));
        $this->assertFalse(Role::findByName('student')->hasPermissionTo('view students'));
    }

    public function test_student_account_permission_preserves_existing_edit_grants_idempotently(): void
    {
        $role = Role::create(['name' => 'legacy-student-editor', 'guard_name' => 'web']);
        $role->givePermissionTo('edit students');
        $unrelatedRole = Role::create(['name' => 'student-reader', 'guard_name' => 'web']);
        $user = new User();
        $user->id = 'direct-student-editor';
        DB::table(config('permission.table_names.model_has_permissions'))->insert([
            'permission_id' => Permission::findByName('edit students', 'web')->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);

        $migration = require base_path('database/migrations/2026_11_15_000300_seed_student_account_permissions.php');
        $migration->up();
        $migration->up();

        $this->assertTrue($role->fresh()->hasPermissionTo('manage student accounts'));
        $this->assertFalse($unrelatedRole->fresh()->hasPermissionTo('manage student accounts'));
        $this->assertDatabaseHas(config('permission.table_names.model_has_permissions'), [
            'permission_id' => Permission::findByName('manage student accounts', 'web')->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);
    }

    public function test_instructor_web_and_api_lists_only_include_assigned_students(): void
    {
        $this->authenticate('instructor', 'one');

        foreach (['/fetch-students', '/api/students'] as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertArrayNotHasKey('error', $response->json());
            $this->assertEqualsCanonicalizing(['car', 'class'], collect($response->json('data'))->pluck('id')->all());
        }
        $this->getJson('/viewstudent/other')->assertNotFound();
        $this->getJson('/students/other')->assertNotFound();
        $this->getJson('/api/instructor-students?instructorId=two')->assertForbidden();
    }

    public function test_missing_profile_and_student_role_cannot_access_student_lists(): void
    {
        $this->authenticate('instructor');
        $this->getJson('/fetch-students')->assertForbidden();
        $this->getJson('/api/students')->assertForbidden();

        $this->authenticate('student');
        $this->getJson('/fetch-students')->assertForbidden();
        $this->getJson('/api/students')->assertForbidden();
    }

    public function test_finance_administrator_can_read_all_students(): void
    {
        $this->authenticate('financeAdmin');
        $response = $this->getJson('/api/students')->assertOk();
        $this->assertArrayNotHasKey('error', $response->json());
        $this->assertEqualsCanonicalizing(['car', 'class', 'other'], collect($response->json('data'))->pluck('id')->all());
    }

    public function test_unenrolled_student_filter_excludes_students_with_a_course(): void
    {
        DB::table('students')->insert([
            'id' => 'enrolled',
            'fname' => 'Enrolled',
            'status' => 'In progress',
            'course_id' => 'course-one',
            'created_at' => now(),
        ]);
        DB::table('students')->insert([
            'id' => 'finished',
            'fname' => 'Finished',
            'status' => 'Finished',
            'course_id' => null,
            'created_at' => now(),
        ]);
        $this->authenticate('financeAdmin');

        $response = $this->getJson('/api/students?status=unenrolled')->assertOk();

        $this->assertEqualsCanonicalizing(
            ['car', 'class', 'other'],
            collect($response->json('data'))->pluck('id')->all()
        );
    }

    public function test_unenrolled_students_have_a_dedicated_page_and_legacy_filter_redirects(): void
    {
        DB::table('students')->insert([
            ['id' => 'unenrolled-pending', 'fname' => 'Pending', 'status' => 'Pending', 'course_id' => null, 'fleet_id' => null, 'classroom_id' => null, 'trainingLevel_id' => null, 'created_at' => now()],
            ['id' => 'unenrolled-finished', 'fname' => 'Finished', 'status' => 'Finished', 'course_id' => null, 'fleet_id' => null, 'classroom_id' => null, 'trainingLevel_id' => null, 'created_at' => now()],
            ['id' => 'unenrolled-reviewing', 'fname' => 'Reviewing', 'status' => 'In progress', 'course_id' => null, 'fleet_id' => null, 'classroom_id' => null, 'trainingLevel_id' => null, 'created_at' => now()],
            ['id' => 'unenrolled-waiting', 'fname' => 'Waiting', 'status' => 'In progress', 'course_id' => null, 'fleet_id' => null, 'classroom_id' => null, 'trainingLevel_id' => null, 'created_at' => now()],
            ['id' => 'unenrolled-returned', 'fname' => 'Returned', 'status' => 'In progress', 'course_id' => null, 'fleet_id' => null, 'classroom_id' => null, 'trainingLevel_id' => null, 'created_at' => now()],
            ['id' => 'enrolled-student', 'fname' => 'Enrolled', 'status' => 'In progress', 'course_id' => 'course-one', 'fleet_id' => 'fleet-one', 'classroom_id' => null, 'trainingLevel_id' => null, 'created_at' => now()],
        ]);
        DB::table('invoices')->insert([
            ['id' => 'reviewing-invoice', 'student_id' => 'unenrolled-reviewing', 'status' => 'pending_review'],
            ['id' => 'waiting-invoice', 'student_id' => 'unenrolled-waiting', 'status' => 'reviewed'],
            ['id' => 'returned-invoice', 'student_id' => 'unenrolled-returned', 'status' => 'rejected'],
        ]);
        $this->authenticate('financeAdmin');

        $this->get(route('students.unenrolled'))
            ->assertOk()
            ->assertViewIs('students.students')
            ->assertViewHas('studentStatus', 'unenrolled')
            ->assertViewHas('notEnrolledYetCount', 4)
            ->assertViewHas('reviewingCount', 1)
            ->assertViewHas('waitingApprovalCount', 1)
            ->assertViewHas('returnedForCorrectionsCount', 1)
            ->assertSee('Not enrolled students')
            ->assertSee('Not enrolled yet')
            ->assertSee('Reviewing')
            ->assertSee('Waiting approval')
            ->assertSee('Returned for corrections')
            ->assertSee('Actions')
            ->assertDontSee('Students report')
            ->assertDontSee('TRN approvals');

        $this->get('/students?status=unenrolled')
            ->assertRedirect(route('students.unenrolled'));

        $finishedUnenrolled = $this->getJson('/fetch-students?status=finished&unenrolled_only=1&draw=1&start=0&length=25')
            ->assertOk();
        $this->assertSame(1, $finishedUnenrolled->json('recordsFiltered'));
        $this->assertSame(
            ['unenrolled-finished'],
            collect($finishedUnenrolled->json('data'))->pluck('id')->all()
        );

        $reviewingUnenrolled = $this->getJson('/fetch-students?status=unenrolled&unenrolled_only=1&enrollment_status=reviewing&draw=1&start=0&length=25')
            ->assertOk();
        $this->assertSame(
            ['unenrolled-reviewing'],
            collect($reviewingUnenrolled->json('data'))->pluck('id')->all()
        );
    }

    public function test_unenrolled_student_default_sort_is_created_at_oldest_first(): void
    {
        DB::table('students')->insert([
            ['id' => 'oldest', 'fname' => 'Oldest', 'status' => 'In progress', 'course_id' => null, 'created_at' => now()->subDays(2)],
            ['id' => 'newest', 'fname' => 'Newest', 'status' => 'In progress', 'course_id' => null, 'created_at' => now()],
        ]);
        $this->authenticate('financeAdmin');

        $response = $this->getJson('/api/students?status=unenrolled')->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertSame('oldest', $ids[0]);
        $this->assertTrue(array_search('oldest', $ids) < array_search('newest', $ids));
    }

    public function test_student_list_default_sort_is_created_at_newest_first(): void
    {
        DB::table('students')->insert([
            ['id' => 'oldest', 'fname' => 'Oldest', 'status' => 'In progress', 'created_at' => now()->subDays(2)],
            ['id' => 'newest', 'fname' => 'Newest', 'status' => 'In progress', 'created_at' => now()],
        ]);
        $this->authenticate('financeAdmin');

        $response = $this->getJson('/fetch-students?draw=1&start=0&length=25')->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $newestPosition = array_search('newest', $ids, true);
        $oldestPosition = array_search('oldest', $ids, true);

        $this->assertNotFalse($newestPosition);
        $this->assertNotFalse($oldestPosition);
        $this->assertLessThan($oldestPosition, $newestPosition);
    }

    public function test_student_list_shows_invoice_review_stage_and_enrollment_labels(): void
    {
        DB::table('courses')->insert([
            'id' => 'course-one',
            'name' => 'Defensive Driving',
        ]);
        DB::table('students')->insert([
            ['id' => 'reviewing', 'fname' => 'Reviewing', 'status' => 'In progress', 'course_id' => null, 'created_at' => now()],
            ['id' => 'waiting-approval', 'fname' => 'Waiting', 'status' => 'In progress', 'course_id' => null, 'created_at' => now()],
            ['id' => 'course-enrolled', 'fname' => 'Enrolled', 'status' => 'In progress', 'course_id' => 'course-one', 'created_at' => now()],
        ]);
        DB::table('invoices')->insert([
            ['id' => '101', 'student_id' => 'reviewing', 'status' => 'pending_review', 'created_at' => now()],
            ['id' => '102', 'student_id' => 'waiting-approval', 'status' => 'reviewed', 'created_at' => now()],
            ['id' => '103', 'student_id' => 'course-enrolled', 'status' => 'approved', 'created_at' => now()],
        ]);
        $this->authenticate('financeAdmin');

        $response = $this->getJson('/api/students')->assertOk();
        $rows = collect($response->json('data'))->keyBy('id');

        $this->assertSame('Reviewing', $rows['reviewing']['course_enrolled']);
        $this->assertSame('Waiting Approval', $rows['waiting-approval']['course_enrolled']);
        $this->assertSame('Defensive Driving', $rows['course-enrolled']['course_enrolled']);
        $this->assertSame('Not enrolled yet', $rows['class']['course_enrolled']);
        $this->assertStringNotContainsString('>Review</a>', $rows['reviewing']['actions']);
        $this->assertStringNotContainsString('>Approve</a>', $rows['waiting-approval']['actions']);

        $role = Role::findByName('financeAdmin', 'web');
        $role->givePermissionTo([
            Permission::findOrCreate('review invoices', 'web'),
            Permission::findOrCreate('approve invoices', 'web'),
        ]);
        $this->authenticate('financeAdmin');

        $rows = collect($this->getJson('/fetch-students')->assertOk()->json('data'))->keyBy('id');
        $this->assertMatchesRegularExpression(
            '~<div class="dropdown-menu dropdown-menu-end">\s*<a class="dropdown-item" href="' . preg_quote(route('invoices.show', 101), '~') . '"><i class="fa fa-check me-2" aria-hidden="true"></i>Review</a>~',
            $rows['reviewing']['actions']
        );
        $this->assertStringNotContainsString('Approve</a>', $rows['reviewing']['actions']);
        $this->assertMatchesRegularExpression(
            '~<div class="dropdown-menu dropdown-menu-end">\s*<a class="dropdown-item" href="' . preg_quote(route('invoices.show', 102), '~') . '"><i class="fa fa-user-check me-2" aria-hidden="true"></i>Approve</a>~',
            $rows['waiting-approval']['actions']
        );
        $this->assertStringNotContainsString('Review</a>', $rows['waiting-approval']['actions']);
    }

    public function test_student_list_shows_enroll_action_only_with_permission_and_without_course_or_invoice(): void
    {
        DB::table('invoices')->insert([
            'id' => 'invoice-car',
            'student_id' => 'car',
            'created_at' => now(),
        ]);
        DB::table('students')->insert([
            'id' => 'enrolled-action',
            'fname' => 'Enrolled',
            'status' => 'In progress',
            'course_id' => 'course-one',
            'created_at' => now(),
        ]);
        Permission::findOrCreate('Enroll students', 'web');
        $role = Role::findByName('financeAdmin', 'web');

        $this->authenticate('financeAdmin');
        $rows = $this->getJson('/api/students')->assertOk()->json('data');
        $classRow = collect($rows)->firstWhere('id', 'class');
        $this->assertStringNotContainsString('Enroll', $classRow['actions']);
        $this->assertStringNotContainsString('Enroll', collect($rows)->firstWhere('id', 'enrolled-action')['actions']);

        $role->givePermissionTo('Enroll students');
        $this->authenticate('financeAdmin');

        $rows = $this->getJson('/api/students')->assertOk()->json('data');
        $actions = collect($rows)->keyBy('id')->map(function ($student) {
            return $student['actions'];
        });

        $this->assertStringNotContainsString('Enroll', $actions['car']);
        $this->assertStringContainsString('Enroll', $actions['class']);
        $this->assertMatchesRegularExpression(
            '~<div class="dropdown-menu dropdown-menu-end">\s*<a class="dropdown-item" href="[^"]+">.*?Enroll\s*</a>~s',
            $actions['class']
        );
        $this->assertStringNotContainsString('Enroll', $actions['enrolled-action']);
    }

    public function test_unapproved_student_cannot_be_assigned_to_vehicle_or_classroom(): void
    {
        DB::table('students')->insert([
            'id' => 'pending-assignment',
            'fname' => 'Pending',
            'status' => 'In progress',
            'created_at' => now(),
        ]);
        DB::table('invoices')->insert([
            'id' => 'invoice-pending-assignment',
            'student_id' => 'pending-assignment',
            'status' => 'pending_review',
            'created_at' => now(),
        ]);
        $role = Role::create(['name' => 'student-assignment-manager', 'guard_name' => 'web']);
        $role->givePermissionTo(['assign students', 'view all students']);
        $this->authenticate('student-assignment-manager');

        $this->postJson('/assignCar', ['student' => 'pending-assignment', 'fleet' => 'Unknown'])
            ->assertStatus(422);
        $this->postJson('/unAssignCar', ['student' => 'pending-assignment'])
            ->assertStatus(422);
        $this->postJson('/assign-class-room', ['student' => 'pending-assignment', 'classroom' => 'class-one'])
            ->assertStatus(422);

        $this->assertDatabaseHas('students', [
            'id' => 'pending-assignment',
            'fleet_id' => null,
            'classroom_id' => null,
        ]);
    }

    public function test_student_search_renders_for_an_all_students_reader(): void
    {
        $this->authenticate('financeAdmin');
        auth()->user()->setRelation('notifications', collect());
        auth()->user()->setRelation('unreadNotifications', collect());

        $this->get('/search-student?search=Car')->assertOk();
    }

    public function test_student_account_tab_renders_linked_portal_account_state(): void
    {
        $linkedHtml = view('students.partials.studentAccount', [
            'student' => (object) [
                'user' => (object) [
                    'name' => 'Student Username',
                    'email' => 'portal@example.test',
                    'is_active' => false,
                    'email_verified_at' => null,
                ],
            ],
        ])->render();

        $this->assertStringContainsString('portal@example.test', $linkedHtml);
        $this->assertStringContainsString('Student Username', $linkedHtml);
        $this->assertStringContainsString('Inactive', $linkedHtml);
        $this->assertStringContainsString('Not verified', $linkedHtml);

        $unlinkedHtml = view('students.partials.studentAccount', [
            'student' => (object) ['user' => null],
        ])->render();

        $this->assertStringContainsString('No student portal account is linked.', $unlinkedHtml);
    }

    public function test_custom_role_needs_each_specific_action_permission(): void
    {
        $role = Role::create(['name' => 'reader', 'guard_name' => 'web']);
        $role->givePermissionTo('view students');
        $this->authenticate('reader', 'one');

        $this->postJson('/storestudent', [])->assertForbidden();
        $this->postJson('/assignCar', [])->assertForbidden();
        $this->postJson('/updateStudentStatus/car', [])->assertForbidden();
        $this->deleteJson('/student-delete/car')->assertForbidden();
        $this->postJson('/lesson-report/car')->assertForbidden();
        $this->postJson('/trafic-card-reference-letter/car')->assertForbidden();
    }

    public function test_student_trn_updates_use_a_dedicated_permission_and_enforce_uniqueness(): void
    {
        Storage::fake('local');
        $entryRole = Role::create(['name' => 'trn-entry', 'guard_name' => 'web']);
        $entryRole->givePermissionTo(['view students', 'view all students', 'enter student TRN', 'approve student TRN']);
        $this->authenticate('trn-entry');
        $this->postJson('/students/car/trn', ['trn' => 'TRN-123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('trn_picture');
        $this->postJson('/students/car/trn', [
            'trn' => 'TRN-123',
            'trn_picture' => UploadedFile::fake()->image('trn-card.png'),
        ])
            ->assertOk()
            ->assertJson(['message' => 'Student TRN updated and approved successfully.', 'trn' => 'TRN-123']);
        $this->assertDatabaseHas('student_trn_approval_requests', [
            'student_id' => 'car',
            'status' => 'approved',
            'requested_trn' => 'TRN-123',
        ]);
        $this->postJson('/students/car/trn', ['trn' => 'TRN-456'])->assertForbidden();
        $picturePath = DB::table('students')->where('id', 'car')->value('trn_picture');
        $this->assertNotEmpty($picturePath);
        Storage::disk('local')->assertExists($picturePath);
        $this->get(route('students.trn-picture', ['student' => 'car']))->assertOk();

        $editRole = Role::create(['name' => 'trn-editor', 'guard_name' => 'web']);
        $editRole->givePermissionTo(['view all students', 'edit student TRN', 'approve student TRN']);
        $this->authenticate('trn-editor');
        $this->postJson('/students/class/trn', ['trn' => 'TRN-456'])->assertForbidden();
        DB::table('students')->where('id', 'class')->update(['trn' => 'TRN-OLD']);
        $this->postJson('/students/class/trn', [
            'trn' => 'TRN-456',
            'trn_picture' => UploadedFile::fake()->image('trn-card.png'),
        ])
            ->assertOk()
            ->assertJson(['trn' => 'TRN-456']);
        $this->assertDatabaseHas('students', ['id' => 'class', 'trn' => 'TRN-456']);
        $this->assertDatabaseMissing('student_trn_approval_requests', ['student_id' => 'class', 'status' => 'pending']);
        $this->postJson('/students/class/trn', ['trn' => 'TRN-456'])->assertOk();
        DB::table('students')->where('id', 'other')->update(['trn' => 'TRN-456']);
        $this->postJson('/students/other/trn', [
            'trn' => 'TRN-456',
            'trn_picture' => UploadedFile::fake()->image('trn-card.png'),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('trn');
    }

    public function test_non_approver_trn_changes_wait_for_approval_and_can_be_rejected(): void
    {
        Storage::fake('local');
        Notification::fake();
        $requesterId = '00000000-0000-4000-8000-000000000001';
        DB::table('users')->insert([
            'id' => $requesterId,
            'name' => 'TRN Editor',
            'email' => 'trn-editor@example.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $requester = User::findOrFail($requesterId);

        $approverRole = Role::create(['name' => 'trn-approver', 'guard_name' => 'web']);
        $approverRole->givePermissionTo('approve student TRN');
        $approver = new User();
        $approver->id = '00000000-0000-4000-8000-000000000005';
        $approver->name = 'TRN Approver';
        $approver->email = 'trn-approver@example.test';
        $approver->save();
        $approver->assignRole($approverRole);

        $requesterRole = Role::create(['name' => 'trn-requester', 'guard_name' => 'web']);
        $requesterRole->givePermissionTo(['view students', 'view all students', 'enter student TRN']);
        $this->authenticate('trn-requester');

        $this->postJson('/students/car/trn', [
            'trn' => 'TRN-PENDING',
            'trn_picture' => UploadedFile::fake()->image('pending-trn.png'),
        ])
            ->assertOk()
            ->assertJson(['approval_status' => 'pending', 'message' => 'Student TRN change submitted for approval.']);

        $this->assertDatabaseHas('students', ['id' => 'car', 'trn' => null, 'trn_picture' => null]);
        $approval = DB::table('student_trn_approval_requests')->where('student_id', 'car')->first();
        $this->assertSame('pending', $approval->status);
        $this->assertSame('TRN-PENDING', $approval->requested_trn);
        Storage::disk('local')->assertExists($approval->picture_path);
        $this->get(route('students.trn-approvals.index'))->assertForbidden();
        Notification::assertSentTo($approver, StudentTrnApprovalRequestedNotification::class);

        $this->authenticate('trn-approver');
        $this->get(route('students.trn-approvals.index'))->assertOk()->assertSee('TRN-PENDING');
        $this->get(route('students.trn-approvals.picture', ['approval' => $approval->id]))->assertOk();
        $this->post(route('students.trn-approvals.approve', ['approval' => $approval->id]))
            ->assertRedirect(route('students.trn-approvals.index'));

        $this->assertDatabaseHas('students', ['id' => 'car', 'trn' => 'TRN-PENDING']);
        $this->assertDatabaseHas('student_trn_approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
        ]);
        Storage::disk('local')->assertExists($approval->picture_path);

        $this->authenticate('trn-requester');
        $this->postJson('/students/class/trn', [
            'trn' => 'TRN-REJECTED',
            'trn_picture' => UploadedFile::fake()->image('rejected-trn.png'),
        ])->assertOk()->assertJson(['approval_status' => 'pending']);
        $rejectedApproval = DB::table('student_trn_approval_requests')->where('student_id', 'class')->where('status', 'pending')->first();
        Storage::disk('local')->assertExists($rejectedApproval->picture_path);

        $this->authenticate('trn-approver');
        $this->post(route('students.trn-approvals.reject', ['approval' => $rejectedApproval->id]))
            ->assertRedirect(route('students.trn-approvals.index'));
        $this->assertDatabaseHas('student_trn_approval_requests', [
            'id' => $rejectedApproval->id,
            'status' => 'rejected',
        ]);
        $this->assertDatabaseHas('students', ['id' => 'class', 'trn' => null]);
        Storage::disk('local')->assertMissing($rejectedApproval->picture_path);
        Notification::assertSentTo($requester, StudentTrnChangeRejectedNotification::class);
    }

    public function test_student_list_hides_actions_without_their_permissions(): void
    {
        $role = Role::create(['name' => 'reader', 'guard_name' => 'web']);
        $role->givePermissionTo('view students');
        $this->authenticate('reader', 'one');
        auth()->user()->setRelation('notifications', collect());
        auth()->user()->setRelation('unreadNotifications', collect());

        $this->view('students.students', ['fleet' => collect(), 'errors' => new ViewErrorBag(), 'studentStatus' => 'active'])
            ->assertDontSee('Add student')
            ->assertDontSee('Students report')
            ->assertDontSee('id="change-status"', false);
    }

    public function test_student_trn_action_modal_requires_its_specific_permission(): void
    {
        $role = Role::create(['name' => 'trn-editor', 'guard_name' => 'web']);
        $role->givePermissionTo(['view students', 'enter student TRN']);
        $this->authenticate('trn-editor', 'one');
        auth()->user()->setRelation('notifications', collect());
        auth()->user()->setRelation('unreadNotifications', collect());

        $this->view('students.students', ['fleet' => collect(), 'errors' => new ViewErrorBag(), 'studentStatus' => 'active'])
            ->assertSee('id="editStudentTrnModal"', false)
            ->assertSee('id="startTrnCamera"', false)
            ->assertSee('id="captureTrnPicture"', false)
            ->assertDontSee('name="trn_picture"', false)
            ->assertSee('Enter or edit TRN');
    }

    public function test_navigation_shows_links_for_direct_permission_grants(): void
    {
        $user = new User();
        $user->id = '00000000-0000-4000-8000-000000000004';
        $user->save();
        $user->givePermissionTo(Permission::findOrCreate('view invoices', 'web'));
        $this->actingAs($user);

        $this->view('layouts.partials.main_nav')
            ->assertSee('Students')
            ->assertSee('/invoices')
            ->assertDontSee('All students')
            ->assertDontSee('/payments');
    }

    public function test_student_expense_panel_uses_view_expenses_permission(): void
    {
        $role = Role::create(['name' => 'student-expense-reader', 'guard_name' => 'web']);
        $this->authenticate('student-expense-reader');
        $student = (object) ['expenses' => collect()];

        $this->view('students.partials.studentExpensesList', ['student' => $student])
            ->assertDontSee('id="expensesList"', false);

        $role->givePermissionTo('view expenses');
        $this->authenticate('student-expense-reader');
        $this->view('students.partials.studentExpensesList', ['student' => $student])
            ->assertSee('id="expensesList"', false);
    }

    public function test_student_invoice_and_payment_tabs_recognize_direct_permission_grants(): void
    {
        $invoicePermission = Permission::findOrCreate('view invoices', 'web');
        $paymentPermission = Permission::findOrCreate('view fee payments', 'web');
        $user = new User();
        $user->id = '00000000-0000-4000-8000-000000000003';
        $user->save();
        $user->givePermissionTo($invoicePermission);
        $this->actingAs($user);
        $this->assertTrue($user->can('view invoices'));
        $student = (object) ['id' => self::ACCOUNT_STUDENT, 'invoice' => null, 'payment' => collect()];

        $this->view('students.partials.invoicesPayments', ['student' => $student])
            ->assertSee('id="invoices"', false)
            ->assertDontSee('id="payments"', false);

        $user->givePermissionTo($paymentPermission);
        $this->actingAs($user);
        $this->view('students.partials.invoicesPayments', ['student' => $student])
            ->assertSee('id="invoices"', false)
            ->assertSee('id="payments"', false);
    }

    public function test_invoice_review_actions_are_available_in_the_student_invoice_tab(): void
    {
        $invoice = (new Invoice())->forceFill([
            'id' => 101,
            'created_at' => now(),
            'date_created' => now(),
            'invoice_number' => 'INV-101',
            'invoice_total' => 100,
            'invoice_balance' => 70,
            'invoice_payment_due_date' => now(),
            'status' => 'pending_review',
        ]);
        $student = (object) [
            'id' => 'reviewing',
            'invoice' => $invoice,
            'payment' => collect(),
            'enrollment_status_label' => 'Reviewing',
        ];
        $reviewer = new User();
        $reviewer->id = 'invoice-tab-reviewer';
        $reviewer->save();
        $reviewer->givePermissionTo(Permission::findOrCreate('review invoices', 'web'));
        $this->actingAs($reviewer);

        $this->view('students.partials.invoicesPayments', ['student' => $student])
            ->assertSee('id="invoices"', false)
            ->assertSee('>Review</a>', false)
            ->assertSee(route('invoices.show', 101), false);

        $invoice->status = 'reviewed';
        $student->enrollment_status_label = 'Waiting Approval';
        $approver = new User();
        $approver->id = 'invoice-tab-approver';
        $approver->save();
        $approver->givePermissionTo(Permission::findOrCreate('approve invoices', 'web'));
        $this->actingAs($approver);

        $this->view('students.partials.invoicesPayments', ['student' => $student])
            ->assertSee('id="invoices"', false)
            ->assertSee('>Approve</a>', false)
            ->assertSee(route('invoices.show', 101), false);
    }

    public function test_student_login_email_requires_account_permission_but_profile_edits_do_not(): void
    {
        DB::table('districts')->insert(['id' => 'district-one', 'name' => 'Central']);
        DB::table('students')->insert([
            'id' => self::ACCOUNT_STUDENT, 'fname' => 'Test', 'sname' => 'Student',
            'gender' => 'other', 'address' => 'Address', 'date_of_birth' => '2000-01-01',
            'district_id' => 'district-one', 'phone' => '123', 'status' => 'In progress',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->insert([
            'id' => 'account-user', 'student_id' => self::ACCOUNT_STUDENT,
            'name' => 'Original Username',
            'email' => 'student@example.test', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $role = Role::create(['name' => 'student-profile-editor', 'guard_name' => 'web']);
        $role->givePermissionTo(['edit students', 'view all students']);
        $this->authenticate('student-profile-editor');

        $this->get('/students/'.self::ACCOUNT_STUDENT.'/edit')->assertOk()
            ->assertSee('id="email"', false)->assertSee('readonly', false);
        $data = [
            'fname' => 'Updated', 'mname' => '', 'sname' => 'Student',
            'gender' => 'other', 'address' => 'Address', 'date_of_birth' => '2000-01-01',
            'district' => 'Central', 'phone' => '123', 'trn' => '',
            'email' => 'student@example.test',
        ];
        DB::table('users')->insert([
            'id' => 'other-user', 'email' => 'taken@example.test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->put('/students/'.self::ACCOUNT_STUDENT, $data)->assertRedirect(route('students.show', self::ACCOUNT_STUDENT));
        $this->putJson('/students/'.self::ACCOUNT_STUDENT, array_merge($data, ['email' => 'changed@example.test']))
            ->assertForbidden();
        $this->putJson('/students/'.self::ACCOUNT_STUDENT, array_merge($data, ['email' => 'taken@example.test']))
            ->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => 'account-user', 'email' => 'student@example.test']);

        $role->givePermissionTo('manage student accounts');
        $this->authenticate('student-profile-editor');
        foreach (['name', 'username'] as $field) {
            $this->putJson('/students/'.self::ACCOUNT_STUDENT, array_merge($data, [$field => 'Changed Username']))
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseHas('users', ['id' => 'account-user', 'name' => 'Original Username']);
        $this->get('/students/'.self::ACCOUNT_STUDENT.'/edit')->assertOk()
            ->assertSee('id="email"', false)->assertDontSee('readonly', false);
        $this->putJson('/students/'.self::ACCOUNT_STUDENT, array_merge($data, ['email' => 'not-an-email']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->putJson('/students/'.self::ACCOUNT_STUDENT, array_merge($data, ['email' => 'taken@example.test']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseHas('users', ['id' => 'account-user', 'email' => 'student@example.test']);
        $this->put('/students/'.self::ACCOUNT_STUDENT, array_merge($data, ['email' => 'changed@example.test']))
            ->assertRedirect(route('students.show', self::ACCOUNT_STUDENT));
        $this->assertDatabaseHas('users', [
            'id' => 'account-user', 'email' => 'changed@example.test', 'name' => 'Original Username',
        ]);
    }

    public function test_status_controls_use_the_specific_permission_and_supported_statuses(): void
    {
        $role = Role::create(['name' => 'status-editor', 'guard_name' => 'web']);
        $role->givePermissionTo('change student status');
        $this->authenticate('status-editor');

        $this->view('students.partials.changeStatusVue')
            ->assertSee('showStatusChangeModal', false)
            ->assertSee('value="Pending"', false)
            ->assertSee('value="In progress"', false)
            ->assertSee('value="Finished"', false)
            ->assertDontSee('value="Cancelled"', false);

        $student = (object) ['id' => 'car', 'status' => 'In progress'];
        $this->view('students.partials.changeStatus', ['student' => $student])
            ->assertSee('id="change-status"', false)
            ->assertSee('value="Pending"', false)
            ->assertSee('value="In progress"', false)
            ->assertSee('value="Finished"', false);
    }

    public function test_lesson_endpoints_enforce_student_self_access_and_instructor_assignments(): void
    {
        $this->authenticate('instructor', 'one');
        $this->getJson('/student-lessons/car')->assertOk()->assertExactJson([]);
        $this->getJson('/student-lessons/other')->assertNotFound();
        $this->getJson('/api/student-lesson-attendances-count?studentId=car&lessonID=lesson')->assertOk()->assertJson(['count' => 0]);
        $this->getJson('/api/student-lesson-attendances-count?studentId=other&lessonID=lesson')->assertNotFound();

        $this->authenticate('student');
        auth()->user()->student_id = 'car';
        $this->getJson('/api/student-lesson-attendances-count?studentId=car&lessonID=lesson')->assertOk()->assertJson(['count' => 0]);
        $this->getJson('/api/student-lesson-attendances-count?studentId=other&lessonID=lesson')->assertForbidden();
        $this->getJson('/api/student-lessons?studentId=other')->assertForbidden();
        $this->getJson('/api/student-lessons?studentId=car')->assertNotFound();
    }

    public function test_classroom_and_fleet_api_details_are_limited_to_assignments(): void
    {
        $this->authenticate('instructor', 'one');
        $this->getJson('/api/classroomDetails/class-one')->assertOk();
        $this->getJson('/api/fleetDetails/fleet-one')->assertOk();
        $this->getJson('/api/fleetDetails/fleet-two')->assertForbidden();

        $this->authenticate('student');
        auth()->user()->student_id = 'car';
        $this->getJson('/api/fleetDetails/fleet-one')->assertOk();
        $this->getJson('/api/fleetDetails/fleet-two')->assertForbidden();
        $this->getJson('/api/classroomDetails/class-one')->assertForbidden();
        auth()->user()->student_id = 'class';
        $this->getJson('/api/classroomDetails/class-one')->assertOk();
    }

    public function test_custom_manage_system_grants_are_preserved_on_migration(): void
    {
        $source = Permission::create(['name' => 'manage system', 'guard_name' => 'web']);
        $access = Permission::create(['name' => 'access operations', 'guard_name' => 'web']);
        $role = Role::create(['name' => 'system-manager', 'guard_name' => 'web']);
        $role->givePermissionTo([$source, $access]);
        $systemOnly = Role::create(['name' => 'system-only', 'guard_name' => 'web']);
        $systemOnly->givePermissionTo($source);
        $user = new User();
        $user->id = 'direct-user';
        DB::table(config('permission.table_names.model_has_permissions'))->insert([
            'permission_id' => $source->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);
        DB::table(config('permission.table_names.model_has_permissions'))->insert([
            'permission_id' => $access->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);

        (require base_path('database/migrations/2026_11_12_000200_seed_student_permissions.php'))->up();

        $this->assertTrue($role->fresh()->hasPermissionTo('delete students'));
        $this->assertFalse($systemOnly->fresh()->hasPermissionTo('delete students'));
        $this->assertDatabaseHas(config('permission.table_names.model_has_permissions'), [
            'permission_id' => Permission::findByName('view all students')->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);
    }

    public function test_report_permission_does_not_bypass_assignment_scope(): void
    {
        $role = Role::create(['name' => 'reporter', 'guard_name' => 'web']);
        $role->givePermissionTo(['view students', 'generate student reports', 'generate student letters']);
        $this->authenticate('reporter', 'one');

        $this->postJson('/lesson-report/other')->assertNotFound();
        $this->postJson('/trafic-card-reference-letter/other')->assertNotFound();
    }

    public function test_action_permission_does_not_bypass_assignment_scope(): void
    {
        $role = Role::create(['name' => 'student-editor', 'guard_name' => 'web']);
        $role->givePermissionTo(['view students', 'edit students', 'change student status', 'assign students']);
        $this->authenticate('student-editor', 'one');

        $this->getJson('/edit-student/other')->assertNotFound();
        $this->putJson('/students/other', [])->assertNotFound();
        $this->postJson('/updateStudentStatus/other', ['status' => 'Finished'])->assertNotFound();
        $this->postJson('/assignCar', ['student' => 'other'])->assertNotFound();
    }

    private function authenticate(string $role, ?string $instructorId = null): void
    {
        $user = new User(['name' => 'Student test']);
        $user->id = '00000000-0000-4000-8000-000000000001';
        $user->instructor_id = $instructorId;
        $user->setRelation('roles', collect([Role::findByName($role, 'web')]));
        $user->setRelation('notifications', collect());
        $user->setRelation('unreadNotifications', collect());
        $this->actingAs($user);
    }
}
