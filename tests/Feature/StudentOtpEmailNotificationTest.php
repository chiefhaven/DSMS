<?php

namespace Tests\Feature;

use App\Jobs\SendSmsMessage;
use App\Models\User;
use App\Notifications\StudentTemplateEmailNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentOtpEmailNotificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'one-time-passwords.origin_enforcer' => \Spatie\OneTimePasswords\Support\OriginInspector\DoNotEnforceOrigin::class,
        ]);
        \DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->uuid('student_id')->nullable();
            $table->boolean('is_active')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('students', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('phone')->unique();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('one_time_passwords', function (Blueprint $table) {
            $table->id();
            $table->string('password');
            $table->text('origin_properties')->nullable();
            $table->dateTime('expires_at');
            $table->uuidMorphs('authenticatable');
            $table->timestamps();
        });
        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('type')->unique();
            $table->text('body');
            $table->timestamps();
        });

        \DB::table('students')->insert([
            'id' => '00000000-0000-4000-8000-000000000022',
            'phone' => '265991234567',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->user = User::withoutEvents(function () {
            $user = new User();
            $user->id = '00000000-0000-4000-8000-000000000032';
            $user->name = 'Student';
            $user->email = 'student@example.test';
            $user->password = Hash::make('InitialPassword123!');
            $user->student_id = '00000000-0000-4000-8000-000000000022';
            $user->save();

            return $user;
        });
    }

    private User $user;

    public function test_api_otp_is_queued_by_sms_and_email(): void
    {
        Notification::fake();
        Bus::fake();

        $this->postJson('/api/otp', ['phonenumber' => '265991234567'])
            ->assertOk()
            ->assertJson([
                'status' => 'success',
                'email_queued' => true,
            ]);

        Bus::assertDispatched(SendSmsMessage::class);
        Notification::assertSentTo(
            $this->user,
            StudentTemplateEmailNotification::class,
            fn (StudentTemplateEmailNotification $notification, array $channels): bool =>
                $channels === ['mail']
                && $notification->templateType() === 'student_otp'
                && $notification->emailTemplateData()['OTP'] !== ''
        );
    }
}
