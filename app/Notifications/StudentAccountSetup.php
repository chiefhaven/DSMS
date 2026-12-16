<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class StudentAccountSetup extends QueuedNotification
{
    public function __construct(private string $url, private int $expiresIn)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Set up your student portal account')
            ->line('Your student portal login is '.$notifiable->email.'.')
            ->line('Use the link below to set your password. The link expires in '.$this->expiresIn.' minutes.')
            ->action('Set password', $this->url)
            ->line('If the link expires, request another from the sign-in page.');
    }

    public function emailTemplateData($notifiable = null): array
    {
        return [
            'EMAIL' => $notifiable->email,
            'EXPIRES_IN_MINUTES' => $this->expiresIn,
        ];
    }
}
