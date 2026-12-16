<?php

namespace App\Jobs;

use App\Models\Student;
use App\Services\ExpensePaymentConfirmationDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendExpensePaymentConfirmationCode implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 30;
    public $backoff = 10;

    public function __construct(
        public string $studentId,
        public string $code,
        public int $expiresInMinutes
    ) {
    }

    public function handle(ExpensePaymentConfirmationDelivery $delivery): void
    {
        $student = Student::with('user')->findOrFail($this->studentId);
        $delivery->deliverNow($student, $this->code, $this->expiresInMinutes);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Queued expense payment confirmation delivery failed.', [
            'student_id' => $this->studentId,
            'exception' => get_class($exception),
        ]);
    }
}
