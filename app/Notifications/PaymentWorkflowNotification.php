<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Notification;

class PaymentWorkflowNotification extends Notification
{
    public const REVIEW = 'review';
    public const APPROVAL = 'approval';

    public function __construct(
        private Payment $payment,
        private string $stage
    ) {
        $this->payment->loadMissing(['Student', 'Invoice']);
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        $student = $this->payment->Student;
        $studentName = trim(implode(' ', array_filter([
            $student->fname,
            $student->mname,
            $student->sname,
        ])));
        $stageLabel = $this->stage === self::REVIEW ? 'review' : 'approval';

        return [
            'title' => 'Payment awaiting ' . $stageLabel,
            'body' => "Payment of K" . number_format((float) $this->payment->amount_paid, 2)
                . " for {$studentName} is awaiting {$stageLabel}.",
            'type' => 'fee_payment_' . $this->stage,
            'student_id' => $student->getKey(),
            'invoice_id' => $this->payment->invoice_id,
            'payment_id' => $this->payment->getKey(),
            'url' => route('invoices.show', $this->payment->Invoice),
        ];
    }
}
