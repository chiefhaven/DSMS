<?php

namespace App\Notifications\Channels;

use App\Services\StudentNotificationTemplateCatalog;
use App\Services\StudentNotificationTemplateService;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TemplateMailChannel extends MailChannel
{
    public function __construct(
        MailFactory $mailer,
        Markdown $markdown,
        private StudentNotificationTemplateService $templates
    ) {
        parent::__construct($mailer, $markdown);
    }

    public function send($notifiable, Notification $notification)
    {
        $type = StudentNotificationTemplateCatalog::emailKeyFor($notification, $notifiable);
        if ($type === null) {
            return parent::send($notifiable, $notification);
        }

        $message = $notification->toMail($notifiable);
        if ($message instanceof Mailable) {
            return $message->send($this->mailer);
        }
        if (!$message instanceof MailMessage) {
            return parent::send($notifiable, $notification);
        }

        $templateData = method_exists($notification, 'emailTemplateData')
            ? $notification->emailTemplateData($notifiable)
            : [];
        $this->templates->applyEmailTemplate($type, $message, $templateData);

        if (!$notifiable->routeNotificationFor('mail', $notification)) {
            return null;
        }

        return $this->mailer->mailer($message->mailer ?? null)->send(
            $this->buildView($message),
            array_merge($message->data(), $this->additionalMessageData($notification)),
            $this->messageBuilder($notifiable, $notification, $message)
        );
    }
}
