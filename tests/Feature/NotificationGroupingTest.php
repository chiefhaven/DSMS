<?php

namespace Tests\Feature;

use App\Models\User;
use App\Http\Controllers\NotificationController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class NotificationGroupingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);

        (require base_path('vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub'))->up();
        Permission::findOrCreate('manage system', 'web');

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_notifications_include_a_human_readable_category(): void
    {
        $user = new User();
        $user->id = 'notification-test-user';
        $permissions = [
            'view students',
            'view expenses',
            'view fee payments',
            'view student tickets',
            'create maltis lesson records',
        ];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $user->setRelation('permissions', Permission::whereIn('name', $permissions)->get());
        $this->actingAs($user);

        DB::table('notifications')->insert([
            [
                'id' => '00000000-0000-4000-8000-000000000001',
                'type' => 'App\\Notifications\\ExpensePaymentMade',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'RTD Payment Made']),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => '00000000-0000-4000-8000-000000000002',
                'type' => 'App\\Notifications\\PaymentWorkflowNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'Payment awaiting review', 'type' => 'fee_payment_review']),
                'read_at' => null,
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
            [
                'id' => '00000000-0000-4000-8000-000000000003',
                'type' => 'App\\Notifications\\PaymentWorkflowNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'Payment awaiting review', 'type' => 'fee_payment_review']),
                'read_at' => now(),
                'created_at' => now()->subMinutes(2),
                'updated_at' => now()->subMinutes(2),
            ],
            [
                'id' => '00000000-0000-4000-8000-000000000004',
                'type' => 'App\\Notifications\\StudentTicketNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'Ticket update']),
                'read_at' => null,
                'created_at' => now()->subMinutes(3),
                'updated_at' => now()->subMinutes(3),
            ],
            [
                'id' => '00000000-0000-4000-8000-000000000005',
                'type' => 'App\\Notifications\\MaltisLessonRecordNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'MaLTIS lesson awaiting review']),
                'read_at' => null,
                'created_at' => now()->subMinutes(4),
                'updated_at' => now()->subMinutes(4),
            ],
            [
                'id' => '00000000-0000-4000-8000-000000000006',
                'type' => 'App\\Notifications\\WorkflowNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'MaLTIS lesson approved', 'type' => 'maltis_lesson_approved']),
                'read_at' => now(),
                'created_at' => now()->subMinutes(5),
                'updated_at' => now()->subMinutes(5),
            ],
        ]);
        $newerStudentNotifications = [];
        for ($index = 0; $index < 10; $index++) {
            $timestamp = now()->addMinutes(1)->addSeconds($index);
            $newerStudentNotifications[] = [
                'id' => sprintf('00000000-0000-4000-8000-%012d', $index + 10),
                'type' => 'App\\Notifications\\StudentRegistered',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'Student registered']),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }
        DB::table('notifications')->insert($newerStudentNotifications);

        $response = $this->getJson('/load-notifications')->assertOk();
        $this->assertCount(10, $response->json());
        $this->assertSame(['Students'], collect($response->json())->pluck('category')->unique()->all());

        $expenseResponse = $this->getJson('/load-notifications?category=Expenses')->assertOk();
        $this->assertCount(1, $expenseResponse->json());
        $this->assertSame('Expenses', $expenseResponse->json('0.category'));

        $supportResponse = $this->getJson('/load-notifications?category=Support')->assertOk();
        $this->assertCount(1, $supportResponse->json());
        $this->assertSame('Support', $supportResponse->json('0.category'));

        $paymentResponse = $this->getJson('/load-notifications?category=Payments')->assertOk();
        $this->assertCount(2, $paymentResponse->json());
        $this->assertSame('Payments', $paymentResponse->json('0.category'));

        $unreadPaymentResponse = $this->getJson('/load-notifications?category=Payments&unread=1')->assertOk();
        $this->assertCount(1, $unreadPaymentResponse->json());

        $maltisResponse = $this->getJson('/load-notifications?category=MaLTIS%20Lesson')->assertOk();
        $this->assertCount(2, $maltisResponse->json());
        $this->assertSame(
            ['MaLTIS Lesson'],
            collect($maltisResponse->json())->pluck('category')->unique()->all()
        );
        $unreadMaltisResponse = $this->getJson('/load-notifications?category=MaLTIS%20Lesson&unread=1')
            ->assertOk();
        $this->assertCount(1, $unreadMaltisResponse->json());

        $view = app(NotificationController::class)->index();
        $counts = $view->getData()['notificationCounts'];
        $this->assertSame(
            ['Students', 'Expenses', 'Payments', 'MaLTIS Lesson', 'Support', 'Other'],
            $view->getData()['notificationCategories']
        );
        $this->assertSame(16, $counts['all']);
        $this->assertSame(14, $counts['unread']);
        $this->assertSame(10, $counts['Students']);
        $this->assertSame(1, $counts['Expenses']);
        $this->assertSame(1, $counts['Payments']);
        $this->assertSame(1, $counts['Support']);
        $this->assertSame(1, $counts['MaLTIS Lesson']);
    }

    public function test_notification_category_filters_are_restricted_by_permissions(): void
    {
        $user = new User();
        $user->id = 'limited-notification-test-user';
        $viewStudents = Permission::findOrCreate('view students', 'web');
        $user->setRelation('permissions', collect([$viewStudents]));
        $this->actingAs($user);

        $view = app(NotificationController::class)->index();
        $this->assertSame(['Students', 'Other'], $view->getData()['notificationCategories']);

        $this->getJson('/load-notifications?category=Expenses')->assertUnprocessable();
        $this->getJson('/load-notifications?category=Students')->assertOk();
    }
}
