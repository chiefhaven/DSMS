<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExpensePaymentConfirmationCode extends Notification
{
    use Queueable;

    public $code;

    private $expiresInMinutes;

    public function __construct(string $code, int $expiresInMinutes)
    {
        $this->code = $code;
        $this->expiresInMinutes = $expiresInMinutes;
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Expense payment confirmation code')
            ->greeting('Expense payment confirmation')
            ->line('Your confirmation code is:')
            ->line($this->code)
            ->line('This code expires in '.$this->expiresInMinutes.' minutes.')
            ->line('If you did not expect this code, you can ignore this message.');
    }
}
