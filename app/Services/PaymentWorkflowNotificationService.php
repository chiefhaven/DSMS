<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentWorkflowNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentWorkflowNotificationService
{
    public function notifyReviewers(Payment $payment): void
    {
        $this->notifyUsers($payment, 'review fee payments', PaymentWorkflowNotification::REVIEW);
    }

    public function notifyApprovers(Payment $payment): void
    {
        $this->notifyUsers($payment, 'approve fee payments', PaymentWorkflowNotification::APPROVAL);
    }

    private function notifyUsers(Payment $payment, string $permission, string $stage): void
    {
        $recipients = User::query()
            ->where(function ($query) use ($permission) {
                $query->permission($permission)
                    ->orWhereHas('roles', fn ($roles) => $roles->whereIn('name', ['superAdmin', 'Super-Admin']));
            })
            ->get()
            ->unique('id');

        $notification = new PaymentWorkflowNotification($payment, $stage);
        foreach ($recipients as $recipient) {
            try {
                $recipient->notifyNow($notification, ['database']);
            } catch (Throwable $exception) {
                Log::warning('Payment workflow notification could not be delivered.', [
                    'payment_id' => $payment->getKey(),
                    'recipient_id' => $recipient->getKey(),
                    'stage' => $stage,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
