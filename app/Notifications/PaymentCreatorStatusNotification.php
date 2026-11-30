<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;

class PaymentCreatorStatusNotification extends Notification
{
    public const REVIEWED = 'reviewed';
    public const APPROVED = 'approved';

    public function __construct(
        private Payment $payment,
        private string $status
    ) {
        $this->payment->loadMissing(['Student', 'Invoice']);
        if (!in_array($this->status, [self::REVIEWED, self::APPROVED], true)) {
            throw new InvalidArgumentException('Unsupported payment status notification.');
        }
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
        $approved = $this->status === self::APPROVED;
        $statusLabel = $approved ? 'approved' : 'reviewed';

        return [
            'title' => 'Payment ' . $statusLabel,
            'body' => "Your payment of K" . number_format((float) $this->payment->amount_paid, 2)
                . " for {$studentName} has been {$statusLabel}"
                . ($approved ? '.' : ' and is awaiting approval.'),
            'type' => 'payment_status_' . $this->status,
            'student_id' => $student->getKey(),
            'invoice_id' => $this->payment->invoice_id,
            'payment_id' => $this->payment->getKey(),
            'url' => route('invoices.show', $this->payment->Invoice),
        ];
    }
}
