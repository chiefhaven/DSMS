<?php

namespace Tests\Feature;

use App\Jobs\SendSmsMessage;
use App\Models\User;
use App\Notifications\StudentTicketNotification;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QueuedNotificationsTest extends TestCase
{
    public function test_notifications_are_queued_and_their_payloads_are_encrypted(): void
    {
        Queue::fake();

        $user = new User();
        $user->id = 'queued-notification-test-user';
        $user->email = 'student@example.test';
        $user->notify(new StudentTicketNotification(
            'Ticket updated',
            'Your ticket was updated.',
            '/tickets/example',
            'ticket-example'
        ));

        Queue::assertPushed(SendQueuedNotifications::class, function ($job): bool {
            return $job->shouldBeEncrypted;
        });
    }

    public function test_sms_delivery_is_queued_on_the_database_connection(): void
    {
        Queue::fake();

        SendSmsMessage::dispatch('Queued message', '265991234567')
            ->onConnection('database')
            ->afterCommit();

        Queue::assertPushed(SendSmsMessage::class, function (SendSmsMessage $job): bool {
            return $job->connection === 'database'
                && $job instanceof ShouldBeEncrypted;
        });
    }
}
