<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class StudentTemplateEmailNotification extends QueuedNotification
{
    public function __construct(
        private string $templateType,
        private string $subject,
        private string $body,
        private array $templateData
    ) {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function templateType(): string
    {
        return $this->templateType;
    }

    public function emailTemplateData($notifiable = null): array
    {
        return $this->templateData;
    }

    public function toMail($notifiable): MailMessage
    {
        $message = (new MailMessage)->subject($this->subject);
        foreach (preg_split('/\r\n|\r|\n/', $this->body) as $line) {
            $message->line($line);
        }

        return $message;
    }
}
