<?php

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Notifications\Notification;

class InvoiceWorkflowNotification extends Notification
{
    public const REVIEW = 'review';
    public const APPROVAL = 'approval';

    public function __construct(
        private Invoice $invoice,
        private string $stage
    ) {
        $this->invoice->loadMissing('Student');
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
        $stageLabel = $this->stage === self::REVIEW ? 'review' : 'approval';

        return [
            'title' => 'Student enrollment awaiting ' . $stageLabel,
            'body' => "Enrollment for {$studentName} (invoice {$this->invoice->invoice_number}) is awaiting {$stageLabel}.",
            'type' => 'student_enrollment_' . $this->stage,
            'student_id' => $student->getKey(),
            'invoice_id' => $this->invoice->getKey(),
            'url' => route('invoices.show', $this->invoice),
        ];
    }
}
