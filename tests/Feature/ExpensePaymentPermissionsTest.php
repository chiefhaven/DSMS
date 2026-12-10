<?php

namespace Tests\Feature;

use App\Http\Controllers\ExpenseController;
use App\Jobs\SendExpensePaymentConfirmationCode as SendPaymentConfirmationCode;
use App\Notifications\ExpensePaymentMade;
use App\Notifications\ExpensePaymentConfirmationCode;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpensePaymentPermissionsTest extends TestCase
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
        foreach (['superAdmin', 'Super-Admin', 'admin', 'financeAdmin', 'instructor', 'student'] as $name) {
            Role::create(['name' => $name, 'guard_name' => 'web']);
        }
        (require base_path('database/migrations/2026_11_11_120000_seed_access_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_000600_seed_expense_type_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_000900_seed_expense_payment_permissions.php'))->up();
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('expense_types', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
        });
        Schema::create('expense_type_options', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('expense_type_id');
        });
        Schema::create('expense_payments', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('student_id');
            $table->string('expense_id');
            $table->decimal('amount');
            $table->timestamps();
        });
        Schema::create('expense_student', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
            $table->string('expense_id');
            $table->decimal('paid');
            $table->decimal('balance');
            $table->boolean('status');
            $table->timestamps();
        });
    }

    public function test_reader_cannot_record_delete_or_download_reports(): void
    {
        $role = Role::create(['name' => 'payment-reader', 'guard_name' => 'web']);
        $role->givePermissionTo('view expense payments');
        $this->authenticate($role);

        $this->get('/expense-payments')->assertOk()->assertDontSee('id="customDateModal"', false);
        $this->get('/scan-to-pay')->assertForbidden();
        $this->postJson('/api/studentExpensePayment/student/expense', [])->assertForbidden();
        $this->postJson('/api/delete-payment/missing')->assertForbidden();
        $this->get('/expense-payment-receipt/missing')->assertForbidden();
        $this->get('/expensePaymentReportSummary?period=today')->assertForbidden();
        $this->assertStringContainsString('Expense payments', view('layouts.partials.main_nav')->render());
    }

    public function test_modal_markup_is_omitted_when_disabled(): void
    {
        $html = view('expenses.partials.reportModal', ['renderModal' => false])->render();

        $this->assertStringNotContainsString('id="customDateModal"', $html);
        $this->assertStringNotContainsString('class="modal-body"', $html);
    }

    public function test_expense_payment_page_renders_accessible_table_skeleton(): void
    {
        $role = Role::create(['name' => 'payment-skeleton-reader', 'guard_name' => 'web']);
        $role->givePermissionTo('view expense payments');
        $this->authenticate($role);

        $this->get('/expense-payments')
            ->assertOk()
            ->assertSee('expense-payment-skeleton')
            ->assertSee('aria-label="Loading expense payments"', false);
    }

    public function test_recording_and_deletion_are_independent(): void
    {
        $role = Role::create(['name' => 'payment-clerk', 'guard_name' => 'web']);
        $role->givePermissionTo('record expense payments');
        $this->authenticate($role);

        $this->get('/scan-to-pay')->assertOk();
        $this->getJson('/api/fetch-expense-types')->assertOk()->assertExactJson([]);
        $this->postJson('/api/studentExpensePayment/student/expense', [])->assertUnprocessable();
        $this->postJson('/api/delete-payment/payment')->assertForbidden();

        DB::table('expense_payments')->insert(['id' => 'payment', 'student_id' => 'student', 'expense_id' => 'expense', 'amount' => 25]);
        DB::table('expense_student')->insert(['student_id' => 'student', 'expense_id' => 'expense', 'paid' => 25, 'balance' => 0, 'status' => 1]);
        $role->givePermissionTo('delete expense payments');
        $this->authenticate($role);
        $this->postJson('/api/delete-payment/payment')->assertOk();
        $this->assertDatabaseMissing('expense_payments', ['id' => 'payment']);
        $this->assertDatabaseHas('expense_student', ['student_id' => 'student', 'paid' => 0, 'balance' => 25, 'status' => 0]);
    }

    public function test_payment_requires_the_delivered_confirmation_code_and_consumes_it_once(): void
    {
        $role = Role::create(['name' => 'payment-confirmation-clerk', 'guard_name' => 'web']);
        $role->givePermissionTo('record expense payments');
        $this->authenticate($role);
        $this->createPaymentFixture();
        Notification::fake();
        Http::fake();
        Queue::fake();
        $this->configurePaymentCodeDelivery();

        $response = $this->postJson('/api/studentExpensePayment/payment-student/payment-expense/request-code', [
            'amount' => 25,
        ])->assertAccepted()
            ->assertJsonMissingPath('code')
            ->assertJsonPath('message', 'Code has been sent.')
            ->assertJsonPath('queued_for_retry', false);

        $challengeId = $response->json('challenge_id');
        $this->assertSame(10, $response->json('expires_in_minutes'));
        Queue::assertNothingPushed();

        $code = null;
        Notification::assertSentTo(
            User::where('email', 'student@example.test')->first(),
            ExpensePaymentConfirmationCode::class,
            function ($notification, $channels) use (&$code) {
                $code = $notification->code;

                return $channels === ['mail'];
            }
        );
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertStringNotContainsString($code, $response->getContent());
        Http::assertSent(function ($request) use ($code) {
            return $request['recipient'] === '265991234567'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && str_contains($request['message'], $code);
        });

        $verificationPayload = [
            'amount' => 25,
            'confirmation_code' => str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT),
            'confirmation_challenge_id' => $challengeId,
        ];
        $this->postJson('/api/studentExpensePayment/payment-student/payment-expense/verify-code', $verificationPayload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The confirmation code is incorrect.');

        $paymentPayload = [
            'amount' => 25,
            'payment_method' => 'Cash',
            'confirmation_challenge_id' => $challengeId,
        ];
        $this->postJson('/api/studentExpensePayment/payment-student/payment-expense', $paymentPayload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Verify the confirmation code before saving the payment.');
        $this->assertDatabaseCount('expense_payments', 0);

        $verificationPayload['confirmation_code'] = $code;
        $this->postJson('/api/studentExpensePayment/payment-student/payment-expense/verify-code', $verificationPayload)
            ->assertOk()
            ->assertJsonPath('message', 'Code verified.');
        $paymentResponse = $this->postJson('/api/studentExpensePayment/payment-student/payment-expense', $paymentPayload)
            ->assertOk()
            ->assertJsonPath('message', 'Payment recorded successfully.');
        $this->assertEquals(25, (float) $paymentResponse->json('expense.pivot.paid'));
        $this->assertEquals(25, (float) $paymentResponse->json('expense.pivot.balance'));
        $this->assertSame(0, $paymentResponse->json('expense.pivot.status'));
        $this->assertDatabaseCount('expense_payments', 1);
        $this->assertDatabaseHas('expense_student', [
            'student_id' => 'payment-student',
            'expense_id' => 'payment-expense',
            'paid' => 25,
            'balance' => 25,
        ]);

        $this->postJson('/api/studentExpensePayment/payment-student/payment-expense', $paymentPayload)
            ->assertUnprocessable();
        $this->assertDatabaseCount('expense_payments', 1);

        $paymentId = DB::table('expense_payments')->value('id');
        $studentUser = User::where('email', 'student@example.test')->first();
        $receiptNotification = null;
        Notification::assertSentTo(
            $studentUser,
            ExpensePaymentMade::class,
            function ($notification, $channels) use ($studentUser, $paymentId, &$receiptNotification) {
                $receiptNotification = $notification;

                return $notification->connection === 'database'
                    && $notification->afterCommit
                    && in_array('mail', $channels, true)
                    && $notification->toDatabase($studentUser)['url'] === url('/expense-payment-receipt/'.$paymentId);
            }
        );

        $receiptUrl = $receiptNotification->toDatabase($studentUser)['url'];
        $this->assertSame($receiptUrl, $receiptNotification->toMail($studentUser)->actionUrl);
        $this->assertStringContainsString($receiptUrl, $receiptNotification->toSms($studentUser));
        $receiptPdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $receiptPdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $receiptPdf->shouldReceive('download')->once()->andReturn(response('receipt PDF'));
        Pdf::shouldReceive('loadView')
            ->once()
            ->with('pdf_templates.paymentReceipt', \Mockery::on(function ($data) use ($paymentId) {
                return $data['payment']->id === $paymentId;
            }))
            ->andReturn($receiptPdf);

        $this->actingAs(User::where('email', 'student@example.test')->first())
            ->get($receiptUrl)
            ->assertOk();
    }

    public function test_payment_confirmation_queues_a_retry_after_direct_delivery_fails(): void
    {
        $role = Role::create(['name' => 'payment-retry-clerk', 'guard_name' => 'web']);
        $role->givePermissionTo('record expense payments');
        $this->authenticate($role);
        $this->createPaymentFixture();
        Notification::fake();
        Http::fake(['*' => Http::response([], 503)]);
        Queue::fake();
        $this->configurePaymentCodeDelivery();

        $this->postJson('/api/studentExpensePayment/payment-student/payment-expense/request-code', [
            'amount' => 25,
        ])->assertAccepted()
            ->assertJsonPath('message', 'Confirmation code queued for retry.')
            ->assertJsonPath('queued_for_retry', true)
            ->assertJsonMissingPath('code');

        Queue::assertPushed(SendPaymentConfirmationCode::class, function ($job) {
            return $job->connection === 'database';
        });
        Http::assertSentCount(1);
    }

    public function test_other_users_cannot_download_a_students_expense_receipt(): void
    {
        $this->createPaymentFixture();
        $role = Role::create(['name' => 'receipt-unrelated-user', 'guard_name' => 'web']);
        $role->givePermissionTo('record expense payments');
        $this->authenticate($role);

        DB::table('expense_payments')->insert([
            'id' => 'receipt-payment',
            'student_id' => 'payment-student',
            'expense_id' => 'payment-expense',
            'amount' => 25,
        ]);

        $this->get('/expense-payment-receipt/receipt-payment')->assertForbidden();
    }

    public function test_payment_confirmation_code_expires_after_ten_minutes(): void
    {
        $role = Role::create(['name' => 'payment-expiry-clerk', 'guard_name' => 'web']);
        $role->givePermissionTo('record expense payments');
        $this->authenticate($role);
        $this->createPaymentFixture();
        Notification::fake();
        Http::fake();
        Queue::fake();
        $this->configurePaymentCodeDelivery();

        Carbon::setTestNow(now());
        try {
            $challengeId = $this->postJson('/api/studentExpensePayment/payment-student/payment-expense/request-code', [
                'amount' => 25,
            ])->assertAccepted()->json('challenge_id');

            Carbon::setTestNow(now()->addMinutes(11));
            $this->postJson('/api/studentExpensePayment/payment-student/payment-expense', [
                'amount' => 25,
                'payment_method' => 'Cash',
                'confirmation_code' => '123456',
                'confirmation_challenge_id' => $challengeId,
            ])->assertUnprocessable()
                ->assertJsonPath('message', 'The confirmation code is invalid or expired. Request a new code.');

            $this->assertDatabaseCount('expense_payments', 0);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_queued_payment_code_delivery_failure_is_reported_by_the_job(): void
    {
        $role = Role::create(['name' => 'payment-delivery-clerk', 'guard_name' => 'web']);
        $role->givePermissionTo('record expense payments');
        $this->authenticate($role);
        $this->createPaymentFixture();
        Notification::fake();
        Http::fake(['*' => Http::response([], 503)]);
        Queue::fake();
        $this->configurePaymentCodeDelivery();

        $this->postJson('/api/studentExpensePayment/payment-student/payment-expense/request-code', [
            'amount' => 25,
        ])->assertAccepted();

        $queuedJob = null;
        Queue::assertPushed(SendPaymentConfirmationCode::class, function ($job) use (&$queuedJob) {
            $queuedJob = $job;

            return $job->connection === 'database';
        });

        try {
            $queuedJob->handle(app(\App\Services\ExpensePaymentConfirmationDelivery::class));
            $this->fail('The failed SMS delivery should cause the queued job to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Expense payment confirmation code could not be delivered to all contacts.',
                $exception->getMessage()
            );
        }
    }

    public function test_student_expense_page_requires_a_signed_scanner_url(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->string('id')->primary();
        });
        DB::table('students')->insert(['id' => 'scan-student']);

        $role = Role::create(['name' => 'expense-qr-scanner', 'guard_name' => 'web']);
        $role->givePermissionTo('record expense payments');
        $this->authenticate($role);

        $this->get('/scan-to-pay')
            ->assertOk()
            ->assertSee("axios.post('/scan-to-pay/authorize'", false);
        $directUrl = '/e8704ed2-d90e-41ca-9143-ceb2bb517cc7/scan-student';
        $this->get($directUrl)->assertNotFound();
        $this->app['env'] = 'production';
        $this->get($directUrl)->assertNotFound();
        $this->app['env'] = 'testing';

        $signedUrl = $this->postJson('/scan-to-pay/authorize', ['student_id' => 'scan-student'])
            ->assertOk()
            ->json('url');
        $this->assertIsString($signedUrl);

        $controller = \Mockery::mock(ExpenseController::class)->makePartial();
        $controller->shouldReceive('studentExpenses')->once()->andReturn(response('QR allowed'));
        app()->instance(ExpenseController::class, $controller);

        $this->get($signedUrl)->assertOk()->assertSee('QR allowed');
    }

    public function test_report_and_receipt_permissions_work_without_broad_management_access(): void
    {
        $role = Role::create(['name' => 'payment-auditor', 'guard_name' => 'web']);
        $role->givePermissionTo(['view expense payments', 'report expense payments', 'download expense payment receipts']);
        $this->authenticate($role);

        $this->get('/expense-payments')->assertOk()->assertSee('id="customDateModal"', false);
        $this->get('/expensePaymentReportSummary')->assertRedirect();
        $this->get('/expense-payment-receipt/missing')->assertNotFound();
        $this->postJson('/api/delete-payment/missing')->assertForbidden();
    }

    public function test_migration_preserves_only_qualified_legacy_grants(): void
    {
        $role = Role::create(['name' => 'legacy-finance', 'guard_name' => 'web']);
        $role->givePermissionTo(['access management', 'manage finance']);
        $partial = Role::create(['name' => 'partial-finance', 'guard_name' => 'web']);
        $partial->givePermissionTo('manage finance');
        $user = new User();
        $user->id = 'legacy-direct';
        foreach (['access management', 'manage finance'] as $name) {
            DB::table(config('permission.table_names.model_has_permissions'))->insert([
                'permission_id' => Permission::findByName($name)->id,
                'model_type' => $user->getMorphClass(),
                'model_id' => $user->id,
            ]);
        }
        (require base_path('database/migrations/2026_11_12_000900_seed_expense_payment_permissions.php'))->up();
        (require base_path('database/migrations/2026_11_12_000900_seed_expense_payment_permissions.php'))->up();

        $this->assertTrue($role->fresh()->hasPermissionTo('record expense payments'));
        $this->assertFalse($partial->fresh()->hasPermissionTo('record expense payments'));
        $this->assertDatabaseHas(config('permission.table_names.model_has_permissions'), [
            'permission_id' => Permission::findByName('record expense payments')->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
        ]);
        $this->assertFalse(Role::findByName('financeAdmin')->hasPermissionTo('delete expense payments'));
    }

    private function authenticate(Role $role): void
    {
        $user = new User(['name' => 'Payment test']);
        $user->id = '00000000-0000-4000-8000-000000000001';
        $user->setRelation('roles', collect([$role]));
        $user->setRelation('notifications', collect());
        $user->setRelation('unreadNotifications', collect());
        $this->actingAs($user);
    }

    private function createPaymentFixture(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('phone');
            $table->softDeletes();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('student_id');
            $table->string('email');
            $table->softDeletes();
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('group');
            $table->boolean('approved');
        });

        Schema::table('expense_student', function (Blueprint $table) {
            $table->string('expense_type')->nullable();
            $table->decimal('amount')->default(50);
            $table->boolean('repeat')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_entered_by')->nullable();
            $table->string('payment_method')->nullable();
        });
        Schema::table('expense_payments', function (Blueprint $table) {
            $table->string('payment_method')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->string('payment_entered_by')->nullable();
            $table->timestamp('payment_date')->nullable();
        });

        DB::table('students')->insert([
            'id' => 'payment-student',
            'phone' => '0991234567',
        ]);
        DB::table('users')->insert([
            'id' => 'payment-student-user',
            'student_id' => 'payment-student',
            'email' => 'student@example.test',
        ]);
        DB::table('expenses')->insert([
            'id' => 'payment-expense',
            'group' => 'Test expense',
            'approved' => true,
        ]);
        DB::table('expense_student')->insert([
            'student_id' => 'payment-student',
            'expense_id' => 'payment-expense',
            'expense_type' => 'TRN',
            'amount' => 50,
            'paid' => 0,
            'balance' => 50,
            'status' => false,
            'repeat' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function configurePaymentCodeDelivery(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'services.smsApi.url' => 'https://sms.example.test',
            'services.smsApi.token' => 'test-token',
            'services.smsApi.from' => 'DSMS',
        ]);
    }
}
