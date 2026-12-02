<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;

class PaymentCreatorStatusNotification extends Notification
{
    public const REVIEWED = 'reviewed';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public function __construct(
        private Payment $payment,
        private string $status,
        private ?string $rejectionReason = null
    ) {
        $this->payment->loadMissing(['Student', 'Invoice']);
        if (!in_array($this->status, [self::REVIEWED, self::APPROVED, self::REJECTED], true)) {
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
        $rejected = $this->status === self::REJECTED;
        $statusLabel = $approved ? 'approved' : ($rejected ? 'rejected' : 'reviewed');

        return [
            'title' => 'Payment ' . $statusLabel,
            'body' => "Your payment of K" . number_format((float) $this->payment->amount_paid, 2)
                . " for {$studentName} has been {$statusLabel}"
                . ($approved ? '.' : ($rejected
                    ? '. Reason: ' . $this->rejectionReason
                    : ' and is awaiting approval.')),
            'type' => 'payment_status_' . $this->status,
            'student_id' => $student->getKey(),
            'invoice_id' => $this->payment->invoice_id,
            'payment_id' => $this->payment->getKey(),
            'rejection_reason' => $this->rejectionReason,
            'url' => route('invoices.show', $this->payment->Invoice),
        ];
    }
}
