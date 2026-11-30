<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\InvoiceWorkflowNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

class InvoiceWorkflowNotificationService
{
    public function notifyReviewers(Invoice $invoice): void
    {
        $this->notifyUsers($invoice, 'review invoices', InvoiceWorkflowNotification::REVIEW);
    }

    public function notifyApprovers(Invoice $invoice): void
    {
        $this->notifyUsers($invoice, 'approve invoices', InvoiceWorkflowNotification::APPROVAL);
    }

    private function notifyUsers(Invoice $invoice, string $permission, string $stage): void
    {
        $recipients = User::query()
            ->where(function ($query) use ($permission) {
                $query->permission($permission)
                    ->orWhereHas('roles', fn ($roles) => $roles->whereIn('name', ['superAdmin', 'Super-Admin']));
            })
            ->get()
            ->unique('id');

        $notification = new InvoiceWorkflowNotification($invoice, $stage);
        foreach ($recipients as $recipient) {
            try {
                $recipient->notifyNow($notification, ['database']);
            } catch (Throwable $exception) {
                Log::warning('Invoice workflow notification could not be delivered.', [
                    'invoice_id' => $invoice->getKey(),
                    'recipient_id' => $recipient->getKey(),
                    'stage' => $stage,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
