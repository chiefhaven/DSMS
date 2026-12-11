<?php

namespace App\Jobs;

use App\Http\Controllers\NotificationController;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class SendSmsMessage implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(
        public string $message,
        public string $destination
    ) {
    }

    public function handle(NotificationController $notifications): void
    {
        $response = $notifications->sendSMS($this->message, $this->destination);
        $status = (int) ($response['statusCode'] ?? 0);

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('SMS delivery was not accepted.');
        }
    }
}
