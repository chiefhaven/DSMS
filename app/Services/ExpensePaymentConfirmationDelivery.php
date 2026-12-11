<?php

namespace App\Services;

use App\Jobs\SendExpensePaymentConfirmationCode;
use App\Models\Student;
use App\Notifications\ExpensePaymentConfirmationCode;
use App\Services\StudentNotificationTemplateService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ExpensePaymentConfirmationDelivery
{
    public function validateRecipients(Student $student): void
    {
        $user = $student->user;
        if (!$user || !filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'student' => 'The student must have a valid email address before a payment can be confirmed.',
            ]);
        }

        $this->phoneFor($student);

        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        if (in_array($transport, ['log', 'array', 'failover'], true)) {
            throw new RuntimeException('A delivery mail transport must be configured.');
        }

        if (!config('services.smsApi.url') || !config('services.smsApi.token') || !config('services.smsApi.from')) {
            throw new RuntimeException('SMS delivery is not configured.');
        }
    }

    public function queue(Student $student, string $code, int $expiresInMinutes): void
    {
        $this->validateRecipients($student);

        SendExpensePaymentConfirmationCode::dispatch(
            (string) $student->getKey(),
            $code,
            $expiresInMinutes
        )->onConnection('database')->afterCommit();
    }

    public function deliverNow(Student $student, string $code, int $expiresInMinutes): void
    {
        $this->validateRecipients($student);
        $user = $student->user;
        $phone = $this->phoneFor($student);

        $failures = [];

        try {
            Notification::sendNow($user, new ExpensePaymentConfirmationCode($code, $expiresInMinutes), ['mail']);
        } catch (Throwable $exception) {
            Log::error('Expense payment confirmation email failed.', [
                'student_id' => $student->id,
                'exception' => get_class($exception),
            ]);
            $failures[] = 'email';
        }

        try {
            $message = app(StudentNotificationTemplateService::class)->renderSms(
                'expense_payment_confirmation',
                'Your expense payment confirmation code is '.$code.'. It expires in '.$expiresInMinutes.' minutes.',
                [
                    'CODE' => $code,
                    'EXPIRES_IN_MINUTES' => $expiresInMinutes,
                ]
            );
            $response = Http::withoutRedirecting()->withHeaders([
                'Authorization' => config('services.smsApi.token'),
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])->post(rtrim(config('services.smsApi.url'), '/').'/sms/send', [
                'message' => $message,
                'type' => 'plain',
                'sender_id' => config('services.smsApi.from'),
                'recipient' => $phone,
            ]);

            if (!$response->successful()) {
                throw new RuntimeException('SMS delivery was not accepted.');
            }
        } catch (Throwable $exception) {
            Log::error('Expense payment confirmation text failed.', [
                'student_id' => $student->id,
                'exception' => get_class($exception),
            ]);
            $failures[] = 'text';
        }

        if ($failures !== []) {
            throw new RuntimeException('Expense payment confirmation code could not be delivered to all contacts.');
        }
    }

    private function phoneFor(Student $student): string
    {
        $phone = preg_replace('/\D/', '', $student->phone ?? '');
        if ($phone === '') {
            throw ValidationException::withMessages([
                'student' => 'The student must have a valid phone number before a payment can be confirmed.',
            ]);
        }

        return str_starts_with($phone, '265') ? $phone : '265'.ltrim($phone, '0');
    }
}
