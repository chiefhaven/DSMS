<?php

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;

class InvoiceCreatorStatusNotification extends Notification
{
    public const REVIEWED = 'reviewed';
    public const APPROVED = 'approved';

    public function __construct(
        private Invoice $invoice,
        private string $status
    ) {
        $this->invoice->loadMissing('Student');
        if (!in_array($this->status, [self::REVIEWED, self::APPROVED], true)) {
            throw new InvalidArgumentException('Unsupported invoice status notification.');
        }
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        $student = $this->invoice->Student;
        $studentName = trim(implode(' ', array_filter([
            $student->fname,
            $student->mname,
            $student->sname,
        ])));
        $approved = $this->status === self::APPROVED;

        return [
            'title' => $approved ? 'Enrollment invoice approved' : 'Enrollment invoice reviewed',
            'body' => $approved
                ? "The enrollment invoice for {$studentName} has been approved."
                : "The enrollment invoice for {$studentName} has been reviewed and is awaiting approval.",
            'type' => 'invoice_status_' . $this->status,
            'student_id' => $student->getKey(),
            'invoice_id' => $this->invoice->getKey(),
            'url' => route('invoices.show', $this->invoice),
        ];
    }
}
