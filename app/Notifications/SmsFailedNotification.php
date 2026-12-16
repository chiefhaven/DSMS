<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class SmsFailedNotification extends QueuedNotification
{

    public function __construct(public int $reportId) {}

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject('🚨 SMS Delivery Failed')
            ->line('An SMS failed to send.')
            ->line('Report ID: ' . $this->reportId)
            ->action('View Reports', url('/admin/sms-reports'));
    }
}

