<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Payment;
use App\Notifications\PaymentCreatorStatusNotification;
use App\Notifications\PaymentWorkflowNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FeePaymentPermissionsTest extends TestCase
{
    private const USER_ID = '00000000-0000-4000-8000-000000000001';
    private const OTHER_ID = '00000000-0000-4000-8000-000000000002';
    private const STUDENT_ID = '00000000-0000-4000-8000-000000000011';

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
        (require base_path('database/migrations/2026_11_12_000200_seed_student_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_001300_seed_fee_payment_permissions.php'))->up();
        (require base_path('database/migrations/2026_12_01_000100_add_fee_payment_review_and_approval_permissions.php'))->up();
        (require base_path('database/migrations/2026_12_02_000100_add_own_invoice_and_payment_view_permissions.php'))->up();
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('student_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('students', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('fname');
            $table->string('mname')->nullable();
            $table->string('sname');
            $table->string('phone')->nullable();
            $table->string('course_id')->nullable();
            $table->string('classroom_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
            $table->decimal('invoice_total');
            $table->decimal('invoice_amount_paid');
            $table->decimal('invoice_balance');
            $table->string('status')->default('approved');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
            $table->string('transaction_id');
            $table->decimal('amount_paid');
            $table->unsignedBigInteger('payment_method_id');
            $table->string('payment_proof')->nullable();
            $table->string('entered_by');
            $table->timestamps();
            $table->softDeletes();
        });
        (require base_path('database/migrations/2026_11_12_001200_add_payment_recorder.php'))->up();
        (require base_path('database/migrations/2026_11_12_001200_add_payment_recorder.php'))->up();
        (require base_path('database/migrations/2026_11_30_000200_add_invoice_payment_workflow.php'))->up();
        (require base_path('database/migrations/2026_12_02_000200_add_payment_rejection_details.php'))->up();
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
        });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
            $table->string('lesson_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('lessons', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('department_id')->nullable();
        });
        Schema::create('departments', fn (Blueprint $table) => $table->string('id')->primary());
        DB::table('students')->insert([
            'id' => self::STUDENT_ID, 'fname' => '<Test>', 'sname' => 'Student',
        ]);
        DB::table('invoices')->insert([
            'id' => 1, 'student_id' => self::STUDENT_ID,
            'invoice_total' => 100, 'invoice_amount_paid' => 40, 'invoice_balance' => 60,
        ]);
        DB::table('payment_methods')->insert(['id' => 1, 'name' => 'Cash']);
        DB::table('payments')->insert([
            ['id' => 1, 'student_id' => self::STUDENT_ID, 'transaction_id' => 'OWN', 'amount_paid' => 10, 'payment_method_id' => 1, 'entered_by' => 'Same name', 'recorded_by_user_id' => self::USER_ID],
            ['id' => 2, 'student_id' => self::STUDENT_ID, 'transaction_id' => 'OTHER', 'amount_paid' => 10, 'payment_method_id' => 1, 'entered_by' => 'Same name', 'recorded_by_user_id' => self::OTHER_ID],
            ['id' => 3, 'student_id' => self::STUDENT_ID, 'transaction_id' => 'LEGACY', 'amount_paid' => 20, 'payment_method_id' => 1, 'entered_by' => 'Same name', 'recorded_by_user_id' => null],
        ]);
    }

    public function test_own_scope_covers_list_search_and_student_profile(): void
    {
        $role = Role::create(['name' => 'payment-owner', 'guard_name' => 'web']);
        $role->givePermissionTo(['view fee payments', 'view students', 'view all students']);
        $this->authenticate($role);

        $this->get('/payments')
            ->assertOk()
            ->assertSee('paymentDetailsModal')
            ->assertDontSee('Payment Proof');
        $rows = $this->getJson('/api/payments?search[value]=Student')->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame('OWN', $rows[0]['transaction_id']);
        $this->assertStringContainsString('&lt;Test&gt;', $rows[0]['student']);
        $this->assertStringContainsString('data-payment-action="details"', $rows[0]['actions']);
        $this->assertStringContainsString('fa-eye', $rows[0]['actions']);
        $this->assertStringContainsString('View', $rows[0]['actions']);
        $this->getJson('/students/'.self::STUDENT_ID)->assertOk()
            ->assertJsonCount(1, 'student.payment')
            ->assertJsonPath('student.payment.0.transaction_id', 'OWN');
        $this->assertStringContainsString('Fees Payments', view('layouts.partials.main_nav')->render());
        $this->deleteJson('/delete-payment/1')->assertForbidden();

        $role->givePermissionTo('view all fee payments');
        $this->authenticate($role);
        $this->getJson('/api/payments')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/students/'.self::STUDENT_ID)->assertOk()->assertJsonCount(3, 'student.payment');
    }

    public function test_own_payment_permission_limits_payments_to_the_linked_student(): void
    {
        DB::table('payments')->insert([
            'id' => 4,
            'student_id' => 'another-student',
            'transaction_id' => 'NOT-OWN',
            'amount_paid' => 10,
            'payment_method_id' => 1,
            'entered_by' => 'Someone else',
            'recorded_by_user_id' => self::OTHER_ID,
        ]);
        $role = Role::create(['name' => 'own-payment-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('view own fee payments');
        $this->authenticate($role);
        $user = auth()->user();
        $user->student_id = self::STUDENT_ID;
        $this->actingAs($user);

        $rows = $this->getJson('/api/payments')->assertOk()->json('data');

        $this->assertEqualsCanonicalizing(['OWN', 'OTHER', 'LEGACY'], collect($rows)->pluck('transaction_id')->all());
        $this->assertTrue(Role::findByName('student', 'web')->hasPermissionTo('view own fee payments'));
    }

    public function test_payment_method_lookup_requires_permission_to_record_fees(): void
    {
        $role = Role::create(['name' => 'payment-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('view fee payments');
        $this->authenticate($role);
        $this->getJson('/api/getPaymentMethods')->assertForbidden();

        $this->authenticate(Role::findByName('financeAdmin', 'web'));
        $this->getJson('/api/getPaymentMethods')
            ->assertOk()
            ->assertJsonPath('0.name', 'Cash');
    }

    public function test_review_and_approval_permissions_are_separately_assignable_in_student_payments(): void
    {
        $role = Role::create(['name' => 'payment-role-editor', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::findOrCreate('edit roles', 'web'));
        Permission::findOrCreate('view students', 'web');
        Permission::findOrCreate('Enroll students', 'web');
        $this->authenticate($role);

        $this->get(route('roles.edit', $role))
            ->assertOk()
            ->assertSee('Student payments')
            ->assertSee('Review Payments')
            ->assertSee('Approve Payments')
            ->assertSee('View Students')
            ->assertSee('Enroll Students')
            ->assertSee('value="view students"', false)
            ->assertSee('value="Enroll students"', false);

        $this->put(route('roles.update', $role), [
            'name' => $role->name,
            'permissions' => ['review fee payments'],
        ])->assertRedirect(route('roles.index'));

        $this->assertTrue($role->fresh()->hasPermissionTo('review fee payments'));
        $this->assertFalse($role->fresh()->hasPermissionTo('approve fee payments'));
    }

    public function test_payments_table_shows_review_and_approval_actions_by_status(): void
    {
        DB::table('payments')->where('id', 1)->update([
            'invoice_id' => 1,
            'status' => 'reviewing',
        ]);

        $reviewer = Role::create(['name' => 'payments-table-reviewer', 'guard_name' => 'web']);
        $reviewer->givePermissionTo(['view fee payments', 'view all fee payments', 'review fee payments']);
        $this->authenticate($reviewer);

        $reviewRows = collect($this->getJson('/api/payments')->assertOk()->json('data'))->keyBy('transaction_id');
        $this->assertStringContainsString('data-payment-action="review"', $reviewRows['OWN']['actions']);
        $this->assertStringContainsString('Review payment', $reviewRows['OWN']['actions']);
        $this->assertStringContainsString(route('payments.review', 1), $reviewRows['OWN']['actions']);
        $this->assertStringContainsString('Reviewing', $reviewRows['OWN']['status']);

        DB::table('payments')->where('id', 1)->update(['status' => 'reviewed']);
        $approver = Role::create(['name' => 'payments-table-approver', 'guard_name' => 'web']);
        $approver->givePermissionTo(['view fee payments', 'view all fee payments', 'approve fee payments']);
        $this->authenticate($approver);

        $approveRows = collect($this->getJson('/api/payments')->assertOk()->json('data'))->keyBy('transaction_id');
        $this->assertStringContainsString('data-payment-action="details"', $approveRows['OWN']['actions']);
        $this->assertStringContainsString('fa-eye', $approveRows['OWN']['actions']);
        $this->assertStringContainsString('View', $approveRows['OWN']['actions']);
        $this->assertStringContainsString('data-payment-action="approve"', $approveRows['OWN']['actions']);
        $this->assertStringContainsString('Approve payment', $approveRows['OWN']['actions']);
        $this->assertStringContainsString(route('payments.approve', 1), $approveRows['OWN']['actions']);
        $this->assertStringContainsString('Reviewed', $approveRows['OWN']['status']);
    }

    public function test_view_payment_action_opens_details_modal_for_view_only_role(): void
    {
        $viewer = Role::create(['name' => 'payments-viewer', 'guard_name' => 'web']);
        $viewer->givePermissionTo(['view fee payments', 'view all fee payments']);
        $this->authenticate($viewer);

        $this->get('/payments')->assertOk()->assertSee('paymentDetailsModal');
        $rows = collect($this->getJson('/api/payments')->assertOk()->json('data'))->keyBy('transaction_id');

        $this->assertStringContainsString('data-payment-action="details"', $rows['OWN']['actions']);
        $this->assertStringContainsString('fa-eye', $rows['OWN']['actions']);
        $this->assertStringNotContainsString('data-payment-action="review"', $rows['OWN']['actions']);
        $this->assertStringNotContainsString('data-payment-action="approve"', $rows['OWN']['actions']);
    }

    public function test_payment_rejection_requires_a_reason_and_notifies_the_creator(): void
    {
        Notification::fake();
        DB::table('users')->insert(['id' => self::OTHER_ID]);
        DB::table('payments')->where('id', 1)->update([
            'recorded_by_user_id' => self::OTHER_ID,
            'invoice_id' => 1,
            'status' => 'reviewing',
        ]);
        $payment = Payment::findOrFail(1);
        $role = Role::create(['name' => 'payment-rejector', 'guard_name' => 'web']);
        $role->givePermissionTo('review fee payments');
        $this->authenticate($role);

        $this->patch(route('payments.reject', $payment), ['rejection_reason' => '   '])
            ->assertSessionHasErrors('rejection_reason');
        $this->assertSame('reviewing', $payment->fresh()->status);

        $this->patch(route('payments.reject', $payment), [
            'rejection_reason' => 'Proof is unclear.',
        ])->assertRedirect(route('invoices.show', $payment->invoice_id));

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'rejected',
            'rejection_reason' => 'Proof is unclear.',
            'rejected_by_user_id' => self::USER_ID,
        ]);
        Notification::assertSentTo(User::findOrFail(self::OTHER_ID), PaymentCreatorStatusNotification::class, function ($notification) use ($payment) {
            return $notification->toDatabase(User::findOrFail(self::OTHER_ID))['type'] === 'payment_status_rejected'
                && $notification->toDatabase(User::findOrFail(self::OTHER_ID))['rejection_reason'] === 'Proof is unclear.';
        });
    }

    public function test_payment_review_permissions_allow_reviewer_roles_to_read_student_payments(): void
    {
        $role = Role::create(['name' => 'payment-reviewer', 'guard_name' => 'web']);
        $role->givePermissionTo(['review fee payments', 'view students', 'view all students']);
        $this->authenticate($role);

        $this->getJson('/students/'.self::STUDENT_ID)
            ->assertOk()
            ->assertJsonCount(3, 'student.payment');
    }

    public function test_new_payment_permissions_inherit_existing_invoice_action_grants(): void
    {
        $role = Role::create(['name' => 'legacy-payment-reviewer', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::findOrCreate('review invoices', 'web'));
        $role->givePermissionTo(Permission::findOrCreate('approve invoices', 'web'));

        (require base_path('database/migrations/2026_12_01_000100_add_fee_payment_review_and_approval_permissions.php'))->up();
        (require base_path('database/migrations/2026_12_01_000200_copy_legacy_fee_payment_role_grants.php'))->up();

        $this->assertTrue($role->fresh()->hasPermissionTo('review fee payments'));
        $this->assertTrue($role->fresh()->hasPermissionTo('approve fee payments'));
    }

    public function test_payment_deletion_respects_owner_scope(): void
    {
        $role = Role::create(['name' => 'payment-deleter', 'guard_name' => 'web']);
        $role->givePermissionTo('delete fee payments');
        $this->authenticate($role);
        $this->deleteJson('/payments/2')->assertNotFound();
        $this->deleteJson('/delete-payment/3')->assertNotFound();
        $this->delete('/payments/1')->assertRedirect();
        $this->assertSoftDeleted('payments', ['id' => 1]);
        $this->assertDatabaseHas('payments', ['id' => 2, 'deleted_at' => null]);
        $this->assertDatabaseHas('invoices', ['id' => 1, 'invoice_amount_paid' => 30, 'invoice_balance' => 70]);
    }

    public function test_default_administrator_and_finance_roles_use_the_expected_scope(): void
    {
        $this->authenticate(Role::findByName('admin', 'web'));
        $rows = $this->getJson('/api/payments')->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame('OWN', $rows[0]['transaction_id']);

        $this->authenticate(Role::findByName('financeAdmin', 'web'));
        $this->getJson('/api/payments')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_student_profile_does_not_expose_payments_without_permission(): void
    {
        $role = Role::create(['name' => 'student-only-reader', 'guard_name' => 'web']);
        $role->givePermissionTo(['view students', 'view all students']);
        $this->authenticate($role);
        $response = $this->getJson('/students/'.self::STUDENT_ID)->assertOk();
        $this->assertArrayNotHasKey('payment', $response->json('student'));
    }

    public function test_recording_is_atomic_and_tracks_the_user(): void
    {
        $role = Role::create(['name' => 'payment-recorder', 'guard_name' => 'web']);
        $role->givePermissionTo('record fee payments');
        $this->authenticate($role);
        $this->postJson('/add-payment', ['invoice_id' => 1, 'payment_method' => 1, 'paid_amount' => 61])->assertStatus(422);
        $this->postJson('/payments', [
            'invoice_id' => 1,
            'payment_method' => 1,
            'paid_amount' => 20,
            'transaction_number' => '',
        ])->assertOk();
        $this->assertDatabaseHas('payments', [
            'student_id' => self::STUDENT_ID,
            'amount_paid' => 20,
            'recorded_by_user_id' => self::USER_ID,
            'status' => 'reviewing',
            'invoice_id' => 1,
        ]);
        $this->assertDatabaseHas('invoices', ['id' => 1, 'invoice_amount_paid' => 40, 'invoice_balance' => 60]);

        DB::statement("CREATE TRIGGER fail_payment_insert BEFORE INSERT ON payments BEGIN SELECT RAISE(FAIL, 'test failure'); END");
        $this->postJson('/add-payment', ['invoice_id' => 1, 'payment_method' => 1, 'paid_amount' => 10])->assertStatus(500);
        $this->assertSame(4, DB::table('payments')->count());
        $this->assertDatabaseHas('invoices', ['id' => 1, 'invoice_amount_paid' => 40, 'invoice_balance' => 60]);
    }

    public function test_non_cash_payment_requires_proof_before_it_can_be_recorded(): void
    {
        DB::table('payment_methods')->insert(['id' => 2, 'name' => 'Bank transfer']);
        $role = Role::create(['name' => 'non-cash-payment-recorder', 'guard_name' => 'web']);
        $role->givePermissionTo('record fee payments');
        $this->authenticate($role);

        $this->postJson('/payments', [
            'invoice_id' => 1,
            'payment_method' => 2,
            'paid_amount' => 20,
            'transaction_number' => 'BANK-REF-001',
        ])->assertUnprocessable()->assertJsonValidationErrors(['payment_proof']);

        $this->assertDatabaseCount('payments', 3);
        $this->assertDatabaseHas('invoices', ['id' => 1, 'invoice_amount_paid' => 40, 'invoice_balance' => 60]);
    }

    public function test_payment_creator_is_notified_when_payment_is_reviewed_and_approved(): void
    {
        Notification::fake();
        DB::table('users')->insert(['id' => self::OTHER_ID]);
        $creator = User::findOrFail(self::OTHER_ID);
        DB::table('payments')->where('id', 1)->update([
            'recorded_by_user_id' => self::OTHER_ID,
            'invoice_id' => 1,
            'status' => 'reviewing',
        ]);
        $payment = Payment::findOrFail(1);

        $reviewerRole = Role::create(['name' => 'payment-status-reviewer', 'guard_name' => 'web']);
        $reviewerRole->givePermissionTo('review fee payments');
        $this->authenticate($reviewerRole);
        $this->patch(route('payments.review', $payment))
            ->assertRedirect(route('invoices.show', $payment->invoice_id));

        Notification::assertSentTo($creator, PaymentCreatorStatusNotification::class, function ($notification) use ($creator) {
            return $notification->toDatabase($creator)['type'] === 'payment_status_reviewed';
        });

        $approverRole = Role::create(['name' => 'payment-status-approver', 'guard_name' => 'web']);
        $approverRole->givePermissionTo('approve fee payments');
        $this->authenticate($approverRole);
        $this->patch(route('payments.approve', $payment))
            ->assertRedirect(route('invoices.show', $payment->invoice_id));

        Notification::assertSentTo($creator, PaymentCreatorStatusNotification::class, function ($notification) use ($creator) {
            return $notification->toDatabase($creator)['type'] === 'payment_status_approved';
        });
    }

    public function test_payment_review_and_approval_notifications_reach_permission_holders_and_superadmins(): void
    {
        Notification::fake();
        $reviewer = $this->createNotificationRecipient('payment-workflow-reviewer', 'review fee payments');
        $approver = $this->createNotificationRecipient('payment-workflow-approver', 'approve fee payments');
        $superAdmin = $this->createNotificationRecipient('superAdmin');
        $recorderRole = Role::create(['name' => 'payment-workflow-recorder', 'guard_name' => 'web']);
        $recorderRole->givePermissionTo('record fee payments');
        $this->authenticate($recorderRole);

        $this->postJson('/payments', [
            'invoice_id' => 1,
            'payment_method' => 1,
            'paid_amount' => 5,
        ])->assertOk();
        $payment = Payment::where('status', 'reviewing')->orderByDesc('id')->firstOrFail();

        $isReviewNotification = function ($notification) use ($reviewer) {
            return $notification->toDatabase($reviewer)['type'] === 'fee_payment_review';
        };
        Notification::assertSentTo($reviewer, PaymentWorkflowNotification::class, $isReviewNotification);
        Notification::assertSentTo($superAdmin, PaymentWorkflowNotification::class, function ($notification) use ($superAdmin) {
            return $notification->toDatabase($superAdmin)['type'] === 'fee_payment_review';
        });
        Notification::assertNotSentTo($approver, PaymentWorkflowNotification::class);

        $this->authenticate(Role::findByName('payment-workflow-reviewer', 'web'));
        $this->patch(route('payments.review', $payment))->assertRedirect(route('invoices.show', $payment->invoice_id));

        Notification::assertSentTo($approver, PaymentWorkflowNotification::class, function ($notification) use ($approver) {
            return $notification->toDatabase($approver)['type'] === 'fee_payment_approval';
        });
        Notification::assertSentTo($superAdmin, PaymentWorkflowNotification::class, function ($notification) use ($superAdmin) {
            return $notification->toDatabase($superAdmin)['type'] === 'fee_payment_approval';
        });
    }

    public function test_legacy_grants_are_migrated_without_expanding_admin_scope(): void
    {
        $role = Role::create(['name' => 'legacy-finance', 'guard_name' => 'web']);
        $role->givePermissionTo(['access management', 'manage finance']);
        $partial = Role::create(['name' => 'legacy-partial', 'guard_name' => 'web']);
        $partial->givePermissionTo('manage finance');
        $user = new User();
        $user->id = self::USER_ID;
        foreach (['access management', 'manage finance'] as $name) {
            DB::table(config('permission.table_names.model_has_permissions'))->insert([
                'permission_id' => Permission::findByName($name)->id,
                'model_type' => $user->getMorphClass(),
                'model_id' => $user->id,
            ]);
        }
        (require base_path('database/migrations/2026_11_12_001300_seed_fee_payment_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_001300_seed_fee_payment_permissions.php'))->up();
        $this->assertTrue($role->fresh()->hasPermissionTo('view all fee payments'));
        $this->assertFalse($partial->fresh()->hasPermissionTo('record fee payments'));
        $this->assertFalse(Role::findByName('admin')->hasPermissionTo('view all fee payments'));
        $this->assertDatabaseHas(config('permission.table_names.model_has_permissions'), [
            'permission_id' => Permission::findByName('record fee payments')->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);
    }

    private function authenticate(Role $role): void
    {
        $user = new User(['name' => 'Same name']);
        $user->id = self::USER_ID;
        $user->setRelation('roles', collect([$role]));
        $user->setRelation('notifications', collect());
        $user->setRelation('unreadNotifications', collect());
        $this->actingAs($user);
    }

    private function createNotificationRecipient(string $roleName, ?string $permission = null): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        if ($permission) {
            $role->givePermissionTo($permission);
        }

        $user = new User();
        $user->timestamps = false;
        $user->id = (string) \Illuminate\Support\Str::uuid();
        $user->save();
        $user->assignRole($role);

        return $user;
    }
}
