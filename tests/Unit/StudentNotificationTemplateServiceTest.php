<?php

namespace Tests\Unit;

use App\Models\MaltisLessonRecord;
use App\Models\SmsReport;
use App\Models\Student;
use App\Models\User;
use App\Jobs\SendAnnouncementSMS;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Channels\TemplateMailChannel;
use App\Notifications\MaltisLessonApproved;
use App\Notifications\StudentTemplateEmailNotification;
use App\Services\StudentNotificationTemplateCatalog;
use App\Services\StudentNotificationTemplateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentNotificationTemplateServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'services.smsApi.url' => 'https://sms.example.test',
            'services.smsApi.token' => 'test-token',
            'services.smsApi.from' => 'DSMS',
        ]);
        DB::purge('sqlite');

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('type')->unique();
            $table->string('body');
            $table->text('available_tags')->nullable();
            $table->timestamps();
        });

        (require base_path('database/migrations/2026_12_11_000001_add_email_fields_to_notification_templates.php'))->up();
        (require base_path('database/migrations/2026_12_11_000002_add_email_body_to_notification_templates.php'))->up();
    }

    public function test_sms_template_renders_tokens_and_falls_back_when_empty(): void
    {
        DB::table('notification_templates')->insert([
            'type' => 'student_otp',
            'body' => 'Use {OTP} to sign in.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('notification_templates')->insert([
            'type' => 'student_account_setup',
            'body' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $templates = app(StudentNotificationTemplateService::class);

        $this->assertSame(
            'Use 123456 to sign in.',
            $templates->renderSms('student_otp', 'Fallback message', ['OTP' => '123456'])
        );
        $this->assertSame(
            'Student portal login: {EMAIL}. Set your password (expires in {EXPIRES_IN_MINUTES} minutes): {URL}',
            $templates->renderSms('student_account_setup', 'Fallback message')
        );
        $this->assertSame('Fallback message', $templates->renderSms('unknown_template', 'Fallback message'));
    }

    public function test_email_template_renders_existing_dynamic_message_parts(): void
    {
        DB::table('notification_templates')->insert([
            'type' => 'student_account_setup',
            'body' => '',
            'email_subject' => 'Welcome: {SUBJECT}',
            'email_greeting' => 'Dear {GREETING}',
            'email_intro' => 'Setup: {INTRO}',
            'email_outro' => 'Help: {OUTRO}',
            'email_action_text' => 'Continue: {ACTION_TEXT}',
            'email_salutation' => 'Regards, {SALUTATION}',
            'email_body' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $message = (new MailMessage)
            ->subject('Set up account')
            ->greeting('Student')
            ->line('Use your account email.')
            ->action('Set password', 'https://example.test/password')
            ->line('This link expires soon.')
            ->salutation('DSMS');

        app(StudentNotificationTemplateService::class)
            ->applyEmailTemplate('student_account_setup', $message);

        $this->assertSame('Welcome: Set up account', $message->subject);
        $this->assertSame('Dear Student', $message->greeting);
        $this->assertSame(['Setup: Use your account email.'], $message->introLines);
        $this->assertSame(['Help: This link expires soon.'], $message->outroLines);
        $this->assertSame('Continue: Set password', $message->actionText);
        $this->assertSame('Regards, DSMS', $message->salutation);
    }

    public function test_student_sms_channel_uses_the_saved_template(): void
    {
        DB::table('notification_templates')->insert([
            'type' => 'maltis_lesson_approved',
            'body' => '{STUDENT_NAME}: {LESSON_TYPE}. {MESSAGE}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(['*' => Http::response([], 200)]);

        $student = new Student();
        $student->id = 'student-1';
        $student->fname = 'Alex';
        $student->sname = 'Student';

        $record = new MaltisLessonRecord([
            'student_id' => $student->id,
            'lesson_type' => 'Practical',
        ]);
        $record->setRelation('student', $student);

        $notifiable = new User();
        $notifiable->setAttribute('id', 'user-1');
        $notifiable->setAttribute('phone', '0999 123 456');

        (new SmsChannel())->send($notifiable, new MaltisLessonApproved($record));

        Http::assertSent(fn (Request $request) => $request['message']
            === 'Alex Student: Practical. Your MaLTIS lessons for (Practical) have been entered.');
    }

    public function test_student_email_template_renders_the_notification_specific_values(): void
    {
        DB::table('notification_templates')->insert([
            'type' => 'maltis_lesson_approved',
            'body' => '',
            'email_subject' => 'MaLTIS lesson entered: {LESSON_TYPE}',
            'email_greeting' => 'Hello {STUDENT_NAME},',
            'email_intro' => 'Your MaLTIS lessons for ({LESSON_TYPE}) have been entered.',
            'email_outro' => '',
            'email_action_text' => '',
            'email_salutation' => 'Daron Driving School',
            'email_body' => "Hello {STUDENT_NAME},\nYour MaLTIS lessons for ({LESSON_TYPE}) have been entered.\nDaron Driving School",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $student = new Student();
        $student->id = 'student-1';
        $student->fname = 'Alex';
        $student->sname = 'Student';
        $record = new MaltisLessonRecord([
            'student_id' => $student->id,
            'lesson_type' => 'Practical',
        ]);
        $record->setRelation('student', $student);
        $notification = new MaltisLessonApproved($record);
        $message = $notification->toMail(new User());

        app(StudentNotificationTemplateService::class)->applyEmailTemplate(
            'maltis_lesson_approved',
            $message,
            $notification->emailTemplateData()
        );

        $this->assertSame('MaLTIS lesson entered: Practical', $message->subject);
        $this->assertNull($message->greeting);
        $this->assertSame(
            [
                'Hello Alex Student,',
                'Your MaLTIS lessons for (Practical) have been entered.',
                'Daron Driving School',
            ],
            $message->introLines
        );
        $this->assertSame([], $message->outroLines);
        $this->assertNull($message->salutation);
    }

    public function test_registration_and_balance_emails_use_their_saved_templates(): void
    {
        foreach (['New-registration', 'Balance'] as $type) {
            DB::table('notification_templates')->insert([
                'type' => $type,
                'body' => '',
                'email_subject' => 'Notice for {FIRST_NAME}',
                'email_body' => 'Hello {FIRST_NAME}. Your balance is K{BALANCE}.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $notification = new StudentTemplateEmailNotification(
                $type,
                'Default subject',
                'Default body',
                ['FIRST_NAME' => 'Alex', 'BALANCE' => '250.00']
            );
            $notifiable = new User();
            $this->assertSame($type, StudentNotificationTemplateCatalog::emailKeyFor($notification, $notifiable));

            $message = $notification->toMail($notifiable);
            app(StudentNotificationTemplateService::class)
                ->applyEmailTemplate($type, $message, $notification->emailTemplateData());

            $this->assertSame('Notice for Alex', $message->subject);
            $this->assertSame(['Hello Alex. Your balance is K250.00.'], $message->introLines);
        }
    }

    public function test_student_sign_in_code_email_uses_the_otp_template(): void
    {
        DB::table('notification_templates')->insert([
            'type' => 'student_otp',
            'body' => 'Your OTP is: {OTP}',
            'email_subject' => 'Sign-in code {OTP}',
            'email_body' => 'Use {OTP} to sign in.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $notification = new StudentTemplateEmailNotification(
            'student_otp',
            'Default sign-in code',
            'Your student sign-in code is 123456.',
            ['OTP' => '123456']
        );
        $notifiable = new User();
        $this->assertSame('student_otp', StudentNotificationTemplateCatalog::emailKeyFor($notification, $notifiable));

        $message = $notification->toMail($notifiable);
        app(StudentNotificationTemplateService::class)
            ->applyEmailTemplate('student_otp', $message, $notification->emailTemplateData());

        $this->assertSame('Sign-in code 123456', $message->subject);
        $this->assertSame(['Use 123456 to sign in.'], $message->introLines);
    }

    public function test_email_without_a_saved_row_uses_catalog_template_defaults(): void
    {
        $notification = new StudentTemplateEmailNotification(
            'student_otp',
            'Legacy subject',
            'Legacy body',
            ['OTP' => '654321']
        );
        $message = $notification->toMail(new User());

        app(StudentNotificationTemplateService::class)
            ->applyEmailTemplate('student_otp', $message, $notification->emailTemplateData());

        $this->assertSame('Your student sign-in code', $message->subject);
        $this->assertSame(['Your student sign-in code is 654321.'], $message->introLines);
    }

    public function test_student_announcement_sms_uses_its_saved_template(): void
    {
        Schema::create('sms_reports', function (Blueprint $table) {
            $table->id();
            $table->text('message')->nullable();
            $table->string('status')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
        });
        DB::table('notification_templates')->insert([
            'type' => 'student_announcement',
            'body' => 'Announcement: {MESSAGE}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('sms_reports')->insert([
            'id' => 1,
            'message' => 'Original',
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(['*' => Http::response([], 200)]);

        $student = new Student();
        $student->id = 'student-1';
        $student->fname = 'Alex';
        $student->sname = 'Student';
        $student->phone = '0999 123 456';
        $student->setRelation('invoice', (object) ['invoice_balance' => 250]);

        (new SendAnnouncementSMS($student, 'Balance: K{BALANCE}', 1))->handle();

        Http::assertSent(fn (Request $request) => $request['message'] === 'Announcement: Balance: K250');
        $this->assertDatabaseHas('sms_reports', [
            'id' => 1,
            'message' => 'Announcement: Balance: K250',
            'status' => 'sent',
        ]);
    }

    public function test_mail_channel_is_decorated_for_student_templates(): void
    {
        $this->assertInstanceOf(TemplateMailChannel::class, app(MailChannel::class));
    }
}
