<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\InvoiceCreatorStatusNotification;
use App\Notifications\PaymentCreatorStatusNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

class WorkflowCreatorNotificationService
{
    public function notifyInvoiceCreator(Invoice $invoice, string $status, ?string $rejectionReason = null): void
    {
        $this->notify(
            $invoice->user_id,
            new InvoiceCreatorStatusNotification($invoice, $status, $rejectionReason),
            'invoice',
            $invoice->getKey()
        );
    }

    public function notifyPaymentCreator(Payment $payment, string $status, ?string $rejectionReason = null): void
    {
        $this->notify(
            $payment->recorded_by_user_id,
            new PaymentCreatorStatusNotification($payment, $status, $rejectionReason),
            'payment',
            $payment->getKey()
        );
    }

    private function notify($creatorId, Notification $notification, string $recordType, $recordId): void
    {
        $context = [
            'record_type' => $recordType,
            'record_id' => $recordId,
        ];

        if (!$creatorId) {
            Log::warning('Workflow status notification skipped because the record has no creator.', $context);
            return;
        }

        try {
            $creator = User::find($creatorId);
            if (!$creator) {
                Log::warning('Workflow status notification skipped because its creator no longer exists.', $context);
                return;
            }

            $creator->notifyNow($notification, ['database']);
        } catch (Throwable $exception) {
            Log::warning('Workflow status notification could not be delivered.', $context + [
                'creator_id' => $creatorId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
