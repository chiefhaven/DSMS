<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Administrator;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Jobs\SendSmsMessage;
use App\Notifications\StudentAccountSetup;
use App\Notifications\InvoiceWorkflowNotification;
use App\Notifications\InvoiceCreatorStatusNotification;
use App\Notifications\PaymentCreatorStatusNotification;
use App\Services\StudentAccountSetupDelivery;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InvoicePermissionsTest extends TestCase
{
    private const STUDENT = '00000000-0000-4000-8000-000000000011';
    private array $createdProofFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->createdProofFiles as $proofFile) {
            if (File::exists($proofFile)) {
                File::delete($proofFile);
            }
        }

        parent::tearDown();
    }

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
        (require base_path('database/migrations/2026_11_12_001100_seed_invoice_permissions.php'))->up();
        (require base_path('database/migrations/2026_12_01_000300_rename_create_invoices_permission_to_enroll_students.php'))->up();
        (require base_path('database/migrations/2026_12_01_000100_add_fee_payment_review_and_approval_permissions.php'))->up();
        (require base_path('database/migrations/2026_12_02_000100_add_own_invoice_and_payment_view_permissions.php'))->up();
        Permission::findOrCreate('record fee payments', 'web');
        Schema::create('settings', fn (Blueprint $table) => $table->id());
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('student_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('courses', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->softDeletes();
        });
        foreach (['classrooms', 'fleets'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->string('id')->primary();
                $table->softDeletes();
            });
        }
        Schema::create('students', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('fname');
            $table->string('mname')->nullable();
            $table->string('sname');
            $table->string('course_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number');
            $table->string('student_id');
            $table->string('course_id');
            $table->uuid('user_id')->nullable();
            $table->decimal('invoice_total');
            $table->decimal('invoice_discount')->default(0);
            $table->decimal('invoice_amount_paid')->default(0);
            $table->decimal('invoice_balance');
            $table->date('invoice_payment_due_date')->nullable();
            $table->date('date_created')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        (require base_path('database/migrations/2026_11_30_000100_add_invoice_review_and_approval_workflow.php'))->up();
        (require base_path('database/migrations/2026_12_01_000500_add_invoice_rejection_details.php'))->up();
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
            $table->string('amount_paid')->nullable();
            $table->string('payment_method_id')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('entered_by')->nullable();
            $table->string('payment_proof');
            $table->string('recorded_by_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        (require base_path('database/migrations/2026_11_30_000200_add_invoice_payment_workflow.php'))->up();
        (require base_path('database/migrations/2026_12_01_000400_make_payment_proof_nullable.php'))->up();
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        DB::table('payment_methods')->insert(['id' => 1, 'name' => 'Cash']);
        DB::table('courses')->insert(['id' => 'course-1', 'name' => 'Driving']);
        DB::table('students')->insert([
            'id' => self::STUDENT, 'fname' => 'Test', 'sname' => 'Student', 'course_id' => 'course-1',
        ]);
        DB::table('invoices')->insert([
            'id' => 1, 'invoice_number' => 'INV-1', 'student_id' => self::STUDENT,
            'course_id' => 'course-1', 'invoice_total' => 100, 'invoice_amount_paid' => 40,
            'invoice_balance' => 60, 'date_created' => '2026-01-01',
        ]);
        DB::table('payments')->insert(['id' => 1, 'student_id' => self::STUDENT]);
    }

    public function test_invoice_reader_can_use_web_and_api_without_other_actions(): void
    {
        $role = Role::create(['name' => 'invoice-reader', 'guard_name' => 'web']);
        $role->givePermissionTo('view invoices');
        $this->authenticate($role);

        $this->get('/invoices')->assertOk();
        $rows = $this->getJson('/api/fetchInvoices?draw=1&start=0&length=10&search%5Bvalue%5D=&search%5Bregex%5D=false')
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('K60.00', $rows[0]['balance']);
        $this->assertSame('-', $rows[0]['created_by']);
        $this->assertStringContainsString('View', $rows[0]['actions']);
        $this->assertStringNotContainsString('Edit', $rows[0]['actions']);
        $this->assertStringNotContainsString('Print Invoice', $rows[0]['actions']);
        $this->assertStringNotContainsString('Delete', $rows[0]['actions']);
        $this->getJson('/api/invoices')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/invoicesHome')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/invoice-view/INV-1')->assertOk()->assertJsonPath('invoice_number', 'INV-1');
        $this->get('/view-invoice/999')->assertNotFound();
        $this->get('/invoice-pdf/1')->assertNotFound();
        $this->get('/addinvoice/'.self::STUDENT)->assertNotFound();
        $this->postJson('/store-invoice', [])->assertNotFound();
        $this->putJson('/invoices/1', [])->assertNotFound();
        $this->postJson('/invoice-update', [])->assertNotFound();
        $this->deleteJson('/invoice-delete/1')->assertNotFound();
        $html = view('layouts.partials.main_nav')->render();
        $this->assertStringContainsString('Invoice', $html);
        $this->assertStringNotContainsString('All students', $html);
    }

    public function test_instructor_invoice_access_is_limited_to_assigned_students(): void
    {
        Schema::create('instructors', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->softDeletes();
        });
        Schema::create('classroom_instructor', function (Blueprint $table) {
            $table->string('classroom_id');
            $table->string('instructor_id');
        });
        Schema::table('users', fn (Blueprint $table) => $table->string('instructor_id')->nullable());
        Schema::table('fleets', fn (Blueprint $table) => $table->string('instructor_id')->nullable());
        Schema::table('students', function (Blueprint $table) {
            $table->string('fleet_id')->nullable();
            $table->string('classroom_id')->nullable();
        });

        DB::table('instructors')->insert(['id' => 'instructor-1']);
        DB::table('fleets')->insert(['id' => 'fleet-1', 'instructor_id' => 'instructor-1']);
        DB::table('students')->where('id', self::STUDENT)->update(['fleet_id' => 'fleet-1']);
        DB::table('students')->insert([
            'id' => '00000000-0000-4000-8000-000000000012',
            'fname' => 'Unassigned',
            'sname' => 'Student',
            'course_id' => 'course-1',
        ]);
        $unassignedInvoice = (array) DB::table('invoices')->where('id', 1)->first();
        $unassignedInvoice['id'] = 2;
        $unassignedInvoice['invoice_number'] = 'INV-2';
        $unassignedInvoice['student_id'] = '00000000-0000-4000-8000-000000000012';
        DB::table('invoices')->insert($unassignedInvoice);

        $role = Role::findByName('instructor', 'web');
        $role->givePermissionTo(['view invoices', 'download invoices']);
        $user = new User();
        $user->id = '00000000-0000-4000-8000-000000000099';
        $user->instructor_id = 'instructor-1';
        $user->setRelation('roles', collect([$role]));
        $this->actingAs($user);

        $rows = $this->getJson('/api/fetchInvoices?draw=1&start=0&length=10&search%5Bvalue%5D=&search%5Bregex%5D=false')
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame('INV-1', $rows[0]['invoice_number']);
        $search = $this->get('/search-invoice?search=INV')->assertOk();
        $this->assertSame(1, $search->viewData('invoices')->total());
        $this->get('/view-invoice/2')->assertNotFound();
        $this->getJson('/api/invoice-view/INV-2')->assertNotFound();
        $this->get('/invoice-pdf/2')->assertNotFound();
        $this->get('/e8704ed2-d90e-41ca-9143/2')->assertNotFound();

        $userWithoutInstructorProfile = new User();
        $userWithoutInstructorProfile->id = '00000000-0000-4000-8000-000000000098';
        $userWithoutInstructorProfile->setRelation('roles', collect([$role]));
        $this->actingAs($userWithoutInstructorProfile);
        $this->getJson('/api/fetchInvoices')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_invoice_list_handles_a_missing_course_relation(): void
    {
        $role = Role::create(['name' => 'invoice-reader', 'guard_name' => 'web']);
        $role->givePermissionTo('view invoices');
        $this->authenticate($role);
        DB::table('courses')->where('id', 'course-1')->update(['deleted_at' => now()]);

        $response = $this->getJson('/api/fetchInvoices?draw=1&start=0&length=10&search%5Bvalue%5D=&search%5Bregex%5D=false')
            ->assertOk();

        $this->assertSame('-', $response->json('data.0.course'));
    }

    public function test_own_invoice_permission_limits_invoice_lists_and_details_to_linked_student(): void
    {
        DB::table('students')->insert([
            'id' => '00000000-0000-4000-8000-000000000022',
            'fname' => 'Other',
            'sname' => 'Student',
            'course_id' => 'course-1',
        ]);
        DB::table('invoices')->insert([
            'id' => 2,
            'invoice_number' => 'INV-2',
            'student_id' => '00000000-0000-4000-8000-000000000022',
            'course_id' => 'course-1',
            'invoice_total' => 100,
            'invoice_amount_paid' => 0,
            'invoice_balance' => 100,
            'date_created' => '2026-01-02',
        ]);
        $role = Role::create(['name' => 'own-invoice-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('view own invoices');
        $user = new User();
        $user->id = '00000000-0000-4000-8000-000000000022';
        $user->student_id = self::STUDENT;
        $user->setRelation('roles', collect([$role]));
        $this->actingAs($user);

        $this->get('/invoices')->assertOk();
        $rows = $this->getJson('/api/fetchInvoices')->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame('INV-1', $rows[0]['invoice_number']);
        $this->getJson('/api/invoices')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/invoicesHome')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/invoice-view/INV-1')->assertOk();
        $this->getJson('/api/invoice-view/INV-2')->assertNotFound();
        $this->assertTrue(Role::findByName('student', 'web')->hasPermissionTo('view own invoices'));
    }

    public function test_create_and_download_permissions_are_independent(): void
    {
        $role = Role::create(['name' => 'invoice-clerk', 'guard_name' => 'web']);
        $role->givePermissionTo(['Enroll students', 'download invoices']);
        $this->authenticate($role);

        $this->get('/invoices/create?student='.self::STUDENT)->assertOk();
        DB::table('payment_methods')->insert(['id' => 2, 'name' => 'Bank transfer']);
        $this->get('/addinvoice/'.self::STUDENT)
            ->assertOk()
            ->assertSee('value="2"', false)
            ->assertSee('Bank transfer');
        $this->postJson('/store-invoice', [])->assertUnprocessable();
        $this->get('/invoice-pdf/999')->assertNotFound();
        $this->getJson('/api/invoices')->assertNotFound();
        $this->get('/edit-invoice/1')->assertNotFound();
        $this->deleteJson('/invoices/1')->assertNotFound();
    }

    public function test_invoice_print_is_only_available_after_approval(): void
    {
        $role = Role::create(['name' => 'invoice-printer', 'guard_name' => 'web']);
        $role->givePermissionTo(['view invoices', 'download invoices']);
        $this->authenticate($role);

        $invoice = Invoice::findOrFail(1);
        $invoice->status = 'pending_review';
        $invoice->save();

        $actions = $this->getJson('/api/fetchInvoices')->assertOk()->json('data.0.actions');
        $this->assertStringNotContainsString('Print Invoice', $actions);
        $this->get('/invoice-pdf/1')->assertUnprocessable();

        $invoice->status = 'approved';
        $invoice->save();
        $actions = $this->getJson('/api/fetchInvoices')->assertOk()->json('data.0.actions');
        $this->assertStringContainsString('Print Invoice', $actions);
    }

    public function test_invoice_review_and_approval_actions_open_invoice_details(): void
    {
        $invoice = Invoice::findOrFail(1);

        foreach ([
            ['pending_review', 'review invoices', 'invoice-reviewer-link'],
            ['reviewed', 'approve invoices', 'invoice-approver-link'],
        ] as [$status, $permission, $roleName]) {
            $invoice->status = $status;
            $invoice->save();
            $role = Role::create(['name' => $roleName, 'guard_name' => 'web']);
            $role->givePermissionTo($permission);
            $this->authenticate($role);

            $this->get('/invoices')->assertOk();
            $actions = $this->getJson('/api/fetchInvoices')->assertOk()->json('data.0.actions');
            $this->assertStringContainsString(route('invoices.show', $invoice), $actions);
            $this->assertStringNotContainsString('<form', $actions);
        }
    }

    public function test_rejected_invoice_returns_to_creator_and_can_be_resubmitted(): void
    {
        $this->prepareEnrollment();
        DB::table('courses')->where('id', 'course-1')->update(['price' => 100]);

        $creatorRole = Role::create(['name' => 'invoice-correction-creator', 'guard_name' => 'web']);
        $creatorRole->givePermissionTo(['Enroll students', 'view invoices']);
        $creator = $this->createNotificationRecipient(5, 'invoice-correction-creator');
        $creator->assignRole($creatorRole);
        $this->actingAs($creator);
        DB::table('payment_methods')->insert(['id' => 2, 'name' => 'Bank transfer']);

        $this->post('/store-invoice', [
            'student' => self::STUDENT,
            'course' => 'Driving',
            'discount' => 0,
            'paid_amount' => 20,
            'payment_method' => 2,
            'transaction_number' => 'BANK-REF-001',
            'payment_proof' => UploadedFile::fake()->image('payment-proof.jpg'),
        ])->assertRedirect();
        $invoice = Invoice::firstOrFail();
        $payment = Payment::where('invoice_id', $invoice->getKey())->firstOrFail();
        $originalProof = $payment->payment_proof;
        $this->createdProofFiles[] = public_path('media/paymentProof/' . $originalProof);

        $reviewer = $this->createNotificationRecipient(6, 'invoice-rejecting-reviewer', 'review invoices');
        $this->actingAs($reviewer);
        $reviewPage = $this->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Review and send for approval')
            ->assertSee('Reject')
            ->assertSee('invoiceRejectModal');
        $this->assertGreaterThan(
            strpos($reviewPage->getContent(), 'Payments and proofs'),
            strpos($reviewPage->getContent(), 'Review and send for approval')
        );
        $this->assertSame(1, substr_count($reviewPage->getContent(), route('invoices.review', $invoice)));

        $this->patchJson(route('invoices.reject', $invoice), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rejection_reason');
        $this->patch(route('invoices.reject', $invoice), [
            'rejection_reason' => 'Please correct the course selection.',
        ])->assertRedirect(route('invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame('rejected', $invoice->status);
        $this->assertSame('Please correct the course selection.', $invoice->rejection_reason);
        $this->assertSame('reviewing', $payment->fresh()->status);
        Notification::assertSentTo($creator, InvoiceCreatorStatusNotification::class, function ($notification) use ($creator) {
            $data = $notification->toDatabase($creator);
            return $data['type'] === 'invoice_status_rejected'
                && $data['rejection_reason'] === 'Please correct the course selection.';
        });

        $this->actingAs($creator);
        $this->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Please correct the course selection.')
            ->assertSee('Correct and resubmit');
        $this->get(route('invoices.edit', $invoice))
            ->assertOk()
            ->assertSee('Please correct the course selection.');
        $this->put(route('invoices.update', $invoice), [
            'invoice_number' => $invoice->invoice_number,
            'student' => self::STUDENT,
            'date_created' => '2026-01-01',
            'invoice_due_date' => '2026-12-15 00:00:00',
            'course' => 'Driving',
            'discount' => 0,
            'paid_amount' => 20,
            'payment_method' => 2,
            'transaction_number' => 'BANK-REF-002',
            'payment_proof' => UploadedFile::fake()->image('replacement-proof.jpg'),
        ])->assertRedirect(route('invoices.show', $invoice));

        $invoice->refresh();
        $payment->refresh();
        $this->createdProofFiles[] = public_path('media/paymentProof/' . $payment->payment_proof);
        $this->assertSame('pending_review', $invoice->status);
        $this->assertNull($invoice->rejection_reason);
        $this->assertSame(0.0, (float) $invoice->invoice_amount_paid);
        $this->assertSame(100.0, (float) $invoice->invoice_balance);
        $this->assertSame('reviewing', $payment->status);
        $this->assertSame('BANK-REF-002', $payment->transaction_id);
        $this->assertNotSame($originalProof, $payment->payment_proof);
        $this->assertFileExists(end($this->createdProofFiles));
        $this->assertFileDoesNotExist(public_path('media/paymentProof/' . $originalProof));
        $this->assertNull(Student::findOrFail(self::STUDENT)->course_id);

        $this->actingAs($reviewer);
        $this->patch(route('invoices.review', $invoice))->assertRedirect(route('invoices.show', $invoice));
        $approver = $this->createNotificationRecipient(7, 'invoice-rejecting-approver', 'approve invoices');
        $this->actingAs($approver);
        $approvalPage = $this->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Approve invoice and enroll student')
            ->assertSee('Reject');
        $this->assertGreaterThan(
            strpos($approvalPage->getContent(), 'Payments and proofs'),
            strpos($approvalPage->getContent(), 'Approve invoice and enroll student')
        );
        $this->assertSame(1, substr_count($approvalPage->getContent(), route('invoices.approve', $invoice)));
        $this->patch(route('invoices.reject', $invoice), [
            'rejection_reason' => 'Please replace the payment proof.',
        ])->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame('rejected', $invoice->fresh()->status);
        $this->assertSame('Please replace the payment proof.', $invoice->fresh()->rejection_reason);
        $this->assertSame('reviewing', $payment->fresh()->status);
    }

    public function test_enrollment_review_and_approval_notifications_reach_permission_holders_and_superadmins(): void
    {
        $this->prepareEnrollment();
        $reviewer = $this->createNotificationRecipient(2, 'invoice-review-notifier', 'review invoices');
        $approver = $this->createNotificationRecipient(3, 'invoice-approval-notifier', 'approve invoices');
        $superAdmin = $this->createNotificationRecipient(4, 'superAdmin');
        $creator = $this->createNotificationRecipient(5, 'invoice-enrollment-creator', 'Enroll students');
        DB::table('courses')->where('id', 'course-1')->update(['price' => 100]);
        $this->actingAs($creator);

        $this->post('/store-invoice', [
            'student' => self::STUDENT,
            'course' => 'Driving',
            'discount' => 0,
            'paid_amount' => 40,
            'payment_method' => 1,
        ])->assertRedirect();
        $invoice = Invoice::firstOrFail();

        Notification::assertSentTo($reviewer, InvoiceWorkflowNotification::class, function ($notification) use ($reviewer) {
            return $notification->toDatabase($reviewer)['type'] === 'student_enrollment_review';
        });
        Notification::assertSentTo($superAdmin, InvoiceWorkflowNotification::class, function ($notification) use ($superAdmin) {
            return $notification->toDatabase($superAdmin)['type'] === 'student_enrollment_review';
        });
        Notification::assertNotSentTo($approver, InvoiceWorkflowNotification::class);

        $this->actingAs($reviewer);
        $this->patch(route('invoices.review', $invoice))->assertRedirect(route('invoices.show', $invoice));

        Notification::assertSentTo($approver, InvoiceWorkflowNotification::class, function ($notification) use ($approver) {
            return $notification->toDatabase($approver)['type'] === 'student_enrollment_approval';
        });
        Notification::assertSentTo($superAdmin, InvoiceWorkflowNotification::class, function ($notification) use ($superAdmin) {
            return $notification->toDatabase($superAdmin)['type'] === 'student_enrollment_approval';
        });

        Notification::assertSentTo($creator, InvoiceCreatorStatusNotification::class, function ($notification) use ($creator) {
            return $notification->toDatabase($creator)['type'] === 'invoice_status_reviewed';
        });
        Notification::assertSentTo($creator, PaymentCreatorStatusNotification::class, function ($notification) use ($creator) {
            return $notification->toDatabase($creator)['type'] === 'payment_status_reviewed';
        });

        $this->actingAs($approver);
        $this->patch(route('invoices.approve', $invoice))->assertRedirect(route('invoices.show', $invoice));

        Notification::assertSentTo($creator, InvoiceCreatorStatusNotification::class, function ($notification) use ($creator) {
            return $notification->toDatabase($creator)['type'] === 'invoice_status_approved';
        });
        Notification::assertSentTo($creator, PaymentCreatorStatusNotification::class, function ($notification) use ($creator) {
            return $notification->toDatabase($creator)['type'] === 'payment_status_approved';
        });
    }

    public function test_first_enrollment_queues_a_working_setup_link_without_resetting_existing_password(): void
    {
        $this->prepareEnrollment();
        $data = ['student' => self::STUDENT, 'course' => 'Driving', 'discount' => 0, 'paid_amount' => 0];
        $this->post('/store-invoice', $data)->assertRedirect();
        $invoice = Invoice::firstOrFail();
        $this->assertSame('pending_review', $invoice->status);
        $this->assertSame((string) auth()->id(), (string) $invoice->user_id);
        $this->assertNull(Student::findOrFail(self::STUDENT)->student_number);
        $this->assertNull(Student::findOrFail(self::STUDENT)->course_id);
        $this->assertDatabaseCount('payments', 0);

        $deniedReview = $this->patch(route('invoices.review', $invoice));
        $deniedReview->assertNotFound();
        $reviewerRole = Role::create(['name' => 'invoice-reviewer', 'guard_name' => 'web']);
        $reviewerRole->givePermissionTo('review invoices');
        $this->authenticate($reviewerRole);
        $this->patch(route('invoices.review', $invoice))->assertRedirect(route('invoices.show', $invoice));
        $this->patch(route('invoices.approve', $invoice))->assertNotFound();

        $approverRole = Role::create(['name' => 'invoice-approver', 'guard_name' => 'web']);
        $approverRole->givePermissionTo('approve invoices');
        $this->authenticate($approverRole);
        $this->patch(route('invoices.approve', $invoice))->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame('approved', $invoice->fresh()->status);
        $this->assertNotNull(Student::findOrFail(self::STUDENT)->student_number);
        $this->assertSame('course-1', Student::findOrFail(self::STUDENT)->course_id);

        $user = User::where('student_id', self::STUDENT)->firstOrFail();
        $this->assertTrue(Hash::check('existing-password', $user->password));
        $this->assertNotNull(Student::findOrFail(self::STUDENT)->student_number);
        $url = null;
        Notification::assertSentTo($user, StudentAccountSetup::class, function ($notification) use ($user, &$url) {
            $mail = $notification->toMail($user);
            $url = $mail->actionUrl;
            return str_contains(implode(' ', $mail->introLines), $user->email);
        });
        $this->assertStringStartsWith('https://school.example/reset-password/', $url);
        Queue::assertPushed(SendSmsMessage::class, function (SendSmsMessage $job) use ($url, $user): bool {
            return $job->destination === '265991234567'
                && str_contains($job->message, $user->email)
                && str_contains($job->message, $url);
        });
        Http::assertNothingSent();
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertTrue(Password::broker()->tokenExists($user, $token));

        DB::table('invoices')->where('student_id', self::STUDENT)->delete();
        $this->authenticate(Role::findByName('enrollment-clerk', 'web'));
        $this->post('/store-invoice', $data)->assertRedirect();
        Notification::assertSentToTimes($user, StudentAccountSetup::class, 1);
        Http::assertNothingSent();
        $this->assertTrue(Password::broker()->tokenExists($user, $token));

        auth()->logout();
        $this->get($url)->assertOk()->assertSee('student@example.test');
        $this->post('/password/reset', [
            'token' => $token, 'email' => $user->email,
            'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertFalse(Password::broker()->tokenExists($user, $token));

        auth()->logout();
        $this->get(route('password.request'))->assertOk();
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $this->get($notification->toMail($user)->actionUrl)->assertOk();
            return true;
        });
    }

    public function test_enrollment_queues_text_without_waiting_for_provider_delivery(): void
    {
        $this->prepareEnrollment(500);
        $this->post('/store-invoice', [
            'student' => self::STUDENT, 'course' => 'Driving', 'discount' => 0, 'paid_amount' => 0,
        ])->assertRedirect();
        $invoice = Invoice::firstOrFail();
        $reviewerRole = Role::create(['name' => 'invoice-reviewer', 'guard_name' => 'web']);
        $reviewerRole->givePermissionTo('review invoices');
        $this->authenticate($reviewerRole);
        $this->patch(route('invoices.review', $invoice))->assertRedirect();
        $approverRole = Role::create(['name' => 'invoice-approver', 'guard_name' => 'web']);
        $approverRole->givePermissionTo('approve invoices');
        $this->authenticate($approverRole);
        $response = $this->patch(route('invoices.approve', $invoice))->assertRedirect();
        $alert = json_decode($response->getSession()->get('alert.config'), true);
        $this->assertSame('success', $alert['icon']);
        $this->assertStringNotContainsString('could not be sent by text', $alert['title']);
        $student = Student::findOrFail(self::STUDENT);
        Notification::assertSentTo($student->user, StudentAccountSetup::class);
        Queue::assertPushed(SendSmsMessage::class);
        Http::assertNothingSent();
        $this->assertTrue(Hash::check('existing-password', $student->user->password));
    }

    public function test_initial_payment_is_not_applied_to_invoice_until_approved(): void
    {
        $this->prepareEnrollment();
        DB::table('courses')->where('id', 'course-1')->update(['price' => 100]);
        DB::table('payment_methods')->insert(['id' => 2, 'name' => 'Bank transfer']);
        $data = [
            'student' => self::STUDENT,
            'course' => 'Driving',
            'discount' => 0,
            'paid_amount' => 40,
            'payment_method' => 2,
        ];

        $this->from('/addinvoice/' . self::STUDENT)
            ->post('/store-invoice', $data)
            ->assertRedirect('/addinvoice/' . self::STUDENT)
            ->assertSessionHasErrors(['transaction_number', 'payment_proof']);

        $missingMethodData = $data;
        unset($missingMethodData['payment_method']);
        $this->from('/addinvoice/' . self::STUDENT)
            ->post('/store-invoice', $missingMethodData)
            ->assertRedirect('/addinvoice/' . self::STUDENT)
            ->assertSessionHasErrors(['payment_method', 'transaction_number', 'payment_proof']);
        $this->assertDatabaseCount('invoices', 0);

        $this->post('/store-invoice', $data + [
            'transaction_number' => 'BANK-REF-001',
            'payment_proof' => UploadedFile::fake()->image('receipt.png'),
        ])->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $this->assertSame('pending_review', $invoice->status);
        $this->assertSame(0.0, (float) $invoice->invoice_amount_paid);
        $this->assertSame(100.0, (float) $invoice->invoice_balance);
        $this->assertSame('Bank transfer', $invoice->invoice_payment_method);
        $this->assertNull($invoice->payment_proof_path);
        $this->assertDatabaseCount('payments', 1);
        $payment = Payment::where('invoice_id', $invoice->getKey())->firstOrFail();
        $this->assertSame('reviewing', $payment->status);
        $this->assertSame('2', (string) $payment->payment_method_id);
        $this->assertSame('BANK-REF-001', $payment->transaction_id);
        $this->assertNotNull($payment->payment_proof);
        $this->createdProofFiles[] = public_path('media/paymentProof/' . $payment->payment_proof);
        $this->assertFileExists(end($this->createdProofFiles));
        $paymentRecorderId = $payment->recorded_by_user_id;
        $this->assertNull(Student::findOrFail(self::STUDENT)->student_number);

        $reviewerRole = Role::create(['name' => 'proof-reviewer', 'guard_name' => 'web']);
        $reviewerRole->givePermissionTo('review invoices');
        $this->authenticate($reviewerRole);
        $this->patch(route('invoices.review', $invoice))->assertRedirect();
        $this->assertSame('reviewed', $payment->fresh()->status);

        $approverRole = Role::create(['name' => 'proof-approver', 'guard_name' => 'web']);
        $approverRole->givePermissionTo('approve invoices');
        $this->authenticate($approverRole);
        $this->patch(route('invoices.approve', $invoice))->assertRedirect();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->getKey(),
            'student_id' => self::STUDENT,
            'amount_paid' => 40,
            'recorded_by_user_id' => $paymentRecorderId,
            'status' => 'approved',
        ]);
        $this->assertSame('approved', $invoice->fresh()->status);
        $this->assertSame(40.0, (float) $invoice->fresh()->invoice_amount_paid);
        $this->assertSame(60.0, (float) $invoice->fresh()->invoice_balance);
    }

    public function test_initial_cash_payment_does_not_require_reference_or_proof(): void
    {
        $this->prepareEnrollment();
        DB::table('courses')->where('id', 'course-1')->update(['price' => 100]);

        $this->post('/store-invoice', [
            'student' => self::STUDENT,
            'course' => 'Driving',
            'discount' => 0,
            'paid_amount' => 40,
            'payment_method' => 1,
        ])->assertRedirect();

        $payment = Payment::where('invoice_id', Invoice::firstOrFail()->getKey())->firstOrFail();
        $this->assertSame('1', (string) $payment->payment_method_id);
        $this->assertNotEmpty($payment->transaction_id);
        $this->assertNull($payment->payment_proof);
    }

    public function test_super_admin_enrollment_and_initial_payment_are_approved_immediately(): void
    {
        $this->prepareEnrollment();
        DB::table('courses')->where('id', 'course-1')->update(['price' => 100]);
        $this->authenticate(Role::findByName('superAdmin', 'web'));

        $this->post('/store-invoice', [
            'student' => self::STUDENT,
            'course' => 'Driving',
            'discount' => 0,
            'paid_amount' => 40,
            'payment_method' => 1,
        ])->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $payment = Payment::where('invoice_id', $invoice->getKey())->firstOrFail();
        $student = Student::findOrFail(self::STUDENT);

        $this->assertSame('approved', $invoice->status);
        $this->assertSame('approved', $payment->status);
        $this->assertSame((string) auth()->id(), (string) $invoice->reviewed_by_user_id);
        $this->assertSame((string) auth()->id(), (string) $invoice->approved_by_user_id);
        $this->assertSame('course-1', $student->course_id);
        $this->assertNotNull($student->student_number);
        $this->assertSame(60.0, (float) $invoice->invoice_balance);
    }

    public function test_super_admin_subsequent_payment_is_approved_and_updates_invoice_balance(): void
    {
        $this->prepareEnrollment();
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-SUPER-ADMIN',
            'student_id' => self::STUDENT,
            'course_id' => 'course-1',
            'invoice_total' => 100,
            'invoice_amount_paid' => 0,
            'invoice_balance' => 100,
            'status' => 'approved',
            'date_created' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->authenticate(Role::findByName('superAdmin', 'web'));

        $this->postJson('/payments', [
            'invoice_id' => $invoiceId,
            'payment_method' => 1,
            'paid_amount' => 25,
        ])->assertOk()->assertJson(['message' => 'Payment approved.']);

        $payment = Payment::where('invoice_id', $invoiceId)->firstOrFail();
        $invoice = Invoice::findOrFail($invoiceId);
        $this->assertSame('approved', $payment->status);
        $this->assertSame(25.0, (float) $invoice->invoice_amount_paid);
        $this->assertSame(75.0, (float) $invoice->invoice_balance);
    }

    public function test_initial_payment_cannot_exceed_course_fee_after_discount(): void
    {
        $this->prepareEnrollment();
        DB::table('courses')->where('id', 'course-1')->update(['price' => 100]);

        $this->from('/addinvoice/' . self::STUDENT)
            ->post('/store-invoice', [
                'student' => self::STUDENT,
                'course' => 'Driving',
                'discount' => 20,
                'paid_amount' => 81,
                'payment_method' => 1,
            ])
            ->assertRedirect('/addinvoice/' . self::STUDENT)
            ->assertSessionHasErrors('paid_amount');

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_payable_balance_reserves_payments_awaiting_review_or_approval(): void
    {
        DB::table('payments')->insert([
            [
                'student_id' => self::STUDENT,
                'invoice_id' => 1,
                'amount_paid' => 20,
                'status' => 'reviewing',
            ],
            [
                'student_id' => self::STUDENT,
                'invoice_id' => 1,
                'amount_paid' => 15,
                'status' => 'reviewed',
            ],
            [
                'student_id' => self::STUDENT,
                'invoice_id' => 1,
                'amount_paid' => 10,
                'status' => 'approved',
            ],
        ]);

        $this->assertSame(25.0, Invoice::findOrFail(1)->payableBalance());
    }

    public function test_subsequent_invoice_payment_is_reviewed_and_approved_before_balance_updates(): void
    {
        $this->prepareEnrollment();
        DB::table('courses')->where('id', 'course-1')->update(['price' => 100]);
        $this->post('/store-invoice', [
            'student' => self::STUDENT,
            'course' => 'Driving',
            'discount' => 0,
            'paid_amount' => 0,
        ])->assertRedirect();
        $invoice = Invoice::firstOrFail();

        $reviewerRole = Role::create(['name' => 'subsequent-payment-reviewer', 'guard_name' => 'web']);
        $reviewerRole->givePermissionTo('review invoices');
        $this->authenticate($reviewerRole);
        $this->patch(route('invoices.review', $invoice))->assertRedirect();

        $approverRole = Role::create(['name' => 'subsequent-payment-approver', 'guard_name' => 'web']);
        $approverRole->givePermissionTo('approve invoices');
        $this->authenticate($approverRole);
        $this->patch(route('invoices.approve', $invoice))->assertRedirect();
        $this->assertSame(100.0, (float) $invoice->fresh()->invoice_balance);

        $paymentReviewerRole = Role::create(['name' => 'fee-payment-reviewer', 'guard_name' => 'web']);
        $paymentReviewerRole->givePermissionTo('review fee payments');
        $paymentApproverRole = Role::create(['name' => 'fee-payment-approver', 'guard_name' => 'web']);
        $paymentApproverRole->givePermissionTo('approve fee payments');

        $recorderRole = Role::create(['name' => 'subsequent-payment-recorder', 'guard_name' => 'web']);
        $recorderRole->givePermissionTo('record fee payments');
        $this->authenticate($recorderRole);
        $this->postJson('/add-payment', [
            'invoice_id' => $invoice->getKey(),
            'payment_method' => 1,
            'paid_amount' => 25,
        ])->assertOk()->assertJson(['message' => 'Payment submitted for review.']);

        $payment = Payment::where('invoice_id', $invoice->getKey())->firstOrFail();
        $this->assertSame('reviewing', $payment->status);
        $this->assertSame(0.0, (float) $invoice->fresh()->invoice_amount_paid);
        $this->assertSame(100.0, (float) $invoice->fresh()->invoice_balance);
        $this->postJson('/add-payment', [
            'invoice_id' => $invoice->getKey(),
            'payment_method' => 1,
            'paid_amount' => 80,
        ])->assertStatus(422);
        $this->assertDatabaseCount('payments', 1);

        $this->authenticate($reviewerRole);
        $this->patch(route('payments.review', $payment))->assertNotFound();

        $this->authenticate($paymentReviewerRole);
        $reviewResponse = $this->patch(route('payments.review', $payment))->assertRedirect(route('invoices.show', $invoice));
        $reviewToast = json_decode($reviewResponse->getSession()->get('alert.config'), true);
        $this->assertSame('success', $reviewToast['icon']);
        $this->assertSame('reviewed', $payment->fresh()->status);
        $this->assertSame(100.0, (float) $invoice->fresh()->invoice_balance);

        $this->authenticate($approverRole);
        $this->patch(route('payments.approve', $payment))->assertNotFound();

        $this->authenticate($paymentApproverRole);
        $approveResponse = $this->patch(route('payments.approve', $payment))->assertRedirect(route('invoices.show', $invoice));
        $approveToast = json_decode($approveResponse->getSession()->get('alert.config'), true);
        $this->assertSame('success', $approveToast['icon']);
        $this->assertSame('approved', $payment->fresh()->status);
        $this->assertSame(25.0, (float) $invoice->fresh()->invoice_amount_paid);
        $this->assertSame(75.0, (float) $invoice->fresh()->invoice_balance);
    }

    public function test_setup_delivery_does_not_log_setup_links_when_mail_uses_log_transport(): void
    {
        $this->prepareEnrollment();
        config(['mail.default' => 'log']);
        $student = Student::findOrFail(self::STUDENT);
        $this->assertSame(['email'], app(StudentAccountSetupDelivery::class)->send($student));
        Notification::assertNotSentTo($student->user, StudentAccountSetup::class);
        Queue::assertPushed(SendSmsMessage::class);
        Http::assertNothingSent();
    }

    private function prepareEnrollment(int $smsStatus = 200): void
    {
        config([
            'app.url' => 'https://school.example',
            'services.smsApi.url' => 'https://sms.example',
            'services.smsApi.token' => 'test-token',
            'services.smsApi.from' => 'school',
            'mail.default' => 'smtp',
        ]);
        Notification::fake();
        Queue::fake();
        Http::fake(['*' => Http::response([], $smsStatus)]);
        Schema::table('courses', fn (Blueprint $table) => $table->decimal('price')->default(0));
        Schema::table('students', function (Blueprint $table) {
            $table->string('student_number')->nullable();
            $table->string('phone')->nullable();
            $table->unsignedBigInteger('added_by')->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('course_price')->default(0);
            $table->string('invoice_payment_method')->nullable();
            $table->string('invoice_terms')->nullable();
        });
        Schema::create('invoice_settings', fn (Blueprint $table) => $table->id());
        Schema::create('student_number_sequences', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->unsignedInteger('last_number');
        });
        Schema::create('administrators', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
        });
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
        });
        (require base_path('database/migrations/2014_10_12_100000_create_password_reset_tokens_table.php'))->up();
        DB::table('invoices')->delete();
        DB::table('payments')->delete();
        DB::table('students')->where('id', self::STUDENT)->update(['phone' => '0991234567', 'course_id' => null]);
        DB::table('users')->insert([
            'id' => 1, 'student_id' => self::STUDENT, 'name' => 'Test Student',
            'email' => 'student@example.test', 'password' => Hash::make('existing-password'),
        ]);
        $role = Role::create(['name' => 'enrollment-clerk', 'guard_name' => 'web']);
        $role->givePermissionTo('Enroll students');
        $this->authenticate($role);
        $administrator = new Administrator;
        $administrator->fname = 'Test';
        $administrator->sname = 'Admin';
        auth()->user()->setRelation('Administrator', $administrator);
    }

    public function test_dashboard_hides_invoice_details_without_view_access(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('schedule_lessons', function (Blueprint $table) {
            $table->id();
            $table->timestamp('start_time')->nullable();
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->decimal('approved_amount')->nullable();
            $table->timestamp('date_approved')->nullable();
        });
        Schema::create('expense_payments', function (Blueprint $table) {
            $table->id();
            $table->decimal('amount')->nullable();
            $table->timestamps();
        });
        $role = Role::create(['name' => 'dashboard-reader', 'guard_name' => 'web']);
        $role->givePermissionTo('access management');
        $this->authenticate($role);

        $this->getJson('/api/dashboardSummary?filter=alltime')->assertOk()->assertJsonCount(0, 'recentInvoices');
        $html = view('dashboard_partials.admin', ['students' => collect()])->render();
        $this->assertStringNotContainsString('id="invoicesBlock"', $html);
        $this->assertStringNotContainsString("axios.get('/api/invoices')", $html);

        $role->givePermissionTo('view invoices');
        $this->authenticate($role);
        $this->getJson('/api/dashboardSummary?filter=alltime')->assertOk()->assertJsonCount(1, 'recentInvoices');
        $this->assertStringContainsString('id="invoicesBlock"', view('dashboard_partials.admin', ['students' => collect()])->render());
    }

    public function test_deletion_rolls_back_payments_if_unenrollment_fails(): void
    {
        $role = Role::create(['name' => 'invoice-deleter', 'guard_name' => 'web']);
        $role->givePermissionTo('delete invoices');
        $this->authenticate($role);

        $this->deleteJson('/invoices/1')->assertStatus(500);
        $this->assertDatabaseHas('payments', ['id' => 1, 'deleted_at' => null]);
        $this->assertDatabaseHas('invoices', ['id' => 1, 'deleted_at' => null]);
        $this->assertDatabaseHas('students', ['id' => self::STUDENT, 'course_id' => 'course-1']);

        Schema::table('students', fn (Blueprint $table) => $table->string('fleet_id')->nullable());
        $this->delete('/invoice-delete/1')->assertRedirect();
        $this->assertSoftDeleted('payments', ['id' => 1]);
        $this->assertSoftDeleted('invoices', ['id' => 1]);
        $this->assertDatabaseHas('students', ['id' => self::STUDENT, 'course_id' => null, 'fleet_id' => null]);
    }

    public function test_migration_preserves_legacy_role_and_direct_grants_idempotently(): void
    {
        $role = Role::create(['name' => 'legacy-finance', 'guard_name' => 'web']);
        $role->givePermissionTo('manage finance');
        $user = new User();
        $user->id = 'legacy-direct';
        DB::table(config('permission.table_names.model_has_permissions'))->insert([
            'permission_id' => Permission::findByName('manage system')->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);
        (require base_path('database/migrations/2026_11_12_001100_seed_invoice_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_001100_seed_invoice_permissions.php'))->up();
        $this->assertTrue($role->fresh()->hasPermissionTo('Enroll students'));
        $this->assertFalse($role->fresh()->hasPermissionTo('delete invoices'));
        $this->assertDatabaseHas(config('permission.table_names.model_has_permissions'), [
            'permission_id' => Permission::findByName('delete invoices')->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);
    }

    public function test_legacy_create_invoice_permission_is_renamed_without_losing_grants(): void
    {
        $legacy = Permission::findOrCreate('create invoices', 'web');
        $role = Role::create(['name' => 'legacy-enrollment', 'guard_name' => 'web']);
        $role->givePermissionTo($legacy);
        $user = new User();
        $user->id = 'legacy-enrollment-user';
        DB::table(config('permission.table_names.model_has_permissions'))->insert([
            'permission_id' => $legacy->getKey(),
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);

        (require base_path('database/migrations/2026_12_01_000300_rename_create_invoices_permission_to_enroll_students.php'))->up();
        (require base_path('database/migrations/2026_12_01_000300_rename_create_invoices_permission_to_enroll_students.php'))->up();

        $renamed = Permission::findByName('Enroll students', 'web');
        $this->assertTrue($role->fresh()->hasPermissionTo($renamed));
        $this->assertDatabaseMissing(config('permission.table_names.permissions'), ['name' => 'create invoices']);
        $this->assertDatabaseHas(config('permission.table_names.model_has_permissions'), [
            'permission_id' => $renamed->getKey(),
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);
    }

    private function createNotificationRecipient(int $id, string $roleName, ?string $permission = null): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        if ($permission) {
            $role->givePermissionTo($permission);
        }

        $user = new User();
        $user->id = $id;
        $user->name = $roleName;
        $user->email = $roleName . '@example.test';
        $user->save();
        $user->assignRole($role);

        return $user;
    }

    private function authenticate(Role $role): void
    {
        $user = new User(['name' => 'Invoice test']);
        $user->id = '00000000-0000-4000-8000-000000000001';
        $user->setRelation('roles', collect([$role]));
        $user->setRelation('notifications', collect());
        $user->setRelation('unreadNotifications', collect());
        $this->actingAs($user);
    }
}
