<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use App\Notifications\Channels\SmsChannel;
use App\Http\Controllers\havenUtils as ControllersHavenUtils;

class ExpensePaymentMade extends QueuedNotification
{

    protected $student;
    protected $expense;
    protected $expensePayment;
    protected $expenseTypeName;

    /**
     * Create a new notification instance.
     */
    public function __construct($student, $expense, $expensePayment = null)
    {
        $this->student = $student;
        $this->expense = $expense;
        $this->expensePayment = $expensePayment;
        $this->afterCommit();

        // Efficient: resolve once
        $this->expenseTypeName = ControllersHavenUtils::getExpenceTypeOption($expense->pivot->expense_type) ?? 'Unknown Expense Type';
    }

    /**
     * Get the notification's delivery channels.
     */
    public function via($notifiable)
    {
        return ['mail', 'database', SmsChannel::class];
    }

    /**
     * Format SMS message.
     */
    public function toSms($notifiable)
    {
        $message = sprintf(
            "Payment receipt: %s %s paid K%s for %s.",
            $this->student->fname,
            $this->student->sname,
            number_format($this->paymentAmount(), 2),
            $this->expenseTypeName
        );

        if ($receiptUrl = $this->receiptUrl()) {
            $message .= "\nView receipt: ".$receiptUrl;
        }

        return $message;
    }

    public function smsTemplateData(): array
    {
        $receiptUrl = $this->receiptUrl();

        return [
            'STUDENT_FIRST_NAME' => $this->student->fname ?? '',
            'STUDENT_SIR_NAME' => $this->student->sname ?? '',
            'AMOUNT' => number_format($this->paymentAmount(), 2),
            'EXPENSE_TYPE' => $this->expenseTypeName,
            'RECEIPT_URL' => $receiptUrl ?? '',
            'RECEIPT_LINE' => $receiptUrl ? "\nView receipt: ".$receiptUrl : '',
        ];
    }

    public function emailTemplateData($notifiable = null): array
    {
        return $this->smsTemplateData();
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail($notifiable)
    {
        $mail = (new MailMessage)
            ->subject('Payment receipt')
            ->greeting("Hello {$this->student->fname} {$this->student->sname},")
            ->line("Payment of K".number_format($this->paymentAmount(), 2)." received for {$this->expenseTypeName}.");

        if ($receiptUrl = $this->receiptUrl()) {
            $mail->action('View receipt', $receiptUrl);
        }

        return $mail->line('Thank you.');
    }

    /**
     * Store notification in the database.
     */
    public function toDatabase($notifiable)
    {
        return [
            'title' => 'Payment receipt',
            'body' => "Payment of K".number_format($this->paymentAmount(), 2)." received for {$this->expenseTypeName}.",
            'student_id' => $this->student->id,
            'url' => $this->receiptUrl(),
            'created_at' => now(),
        ];
    }

    /**
     * For broadcast or generic array usage.
     */
    public function toArray($notifiable)
    {
        return $this->toDatabase($notifiable);
    }

    private function receiptUrl(): ?string
    {
        if (!$this->expensePayment) {
            return null;
        }

        return url('/expense-payment-receipt/'.$this->expensePayment->getKey());
    }

    private function paymentAmount(): float
    {
        return (float) ($this->expensePayment->amount ?? optional(optional($this->expense)->pivot)->amount ?? 0);
    }
}
