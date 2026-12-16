<?php

namespace App\Services;

use App\Models\Fleet;
use App\Models\User;
use App\Notifications\FleetDueNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class FleetDueNotificationService
{
    public function notify(
        Fleet $fleet,
        User $recipient,
        string $dueType,
        string $dueItem,
        string $notificationDate
    ): bool {
        $vehicleLabel = trim($fleet->car_brand_model . ' (' . $fleet->car_registration_number . ')');
        $url = $recipient->can('view fleet')
            ? route('fleet.show', $fleet)
            : route('notifications.index');
        $notification = new FleetDueNotification(
            (int) $fleet->getKey(),
            $vehicleLabel,
            $dueType,
            $dueItem,
            $url
        );

        try {
            $inserted = DB::transaction(function () use ($fleet, $recipient, $dueType, $notificationDate) {
                return DB::table('fleet_due_notification_logs')->insertOrIgnore([
                    'fleet_id' => $fleet->getKey(),
                    'user_id' => $recipient->getKey(),
                    'due_type' => $dueType,
                    'notification_date' => $notificationDate,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            Log::error('Fleet due notification deduplication could not be recorded.', [
                'fleet_id' => $fleet->getKey(),
                'recipient_id' => $recipient->getKey(),
                'exception' => $exception,
            ]);

            return false;
        }

        if ($inserted === 0) {
            return false;
        }

        try {
            $recipient->notify($notification);
        } catch (Throwable $exception) {
            DB::table('fleet_due_notification_logs')
                ->where('fleet_id', $fleet->getKey())
                ->where('user_id', $recipient->getKey())
                ->where('due_type', $dueType)
                ->where('notification_date', $notificationDate)
                ->delete();

            Log::error('Fleet due notification could not be queued.', [
                'fleet_id' => $fleet->getKey(),
                'recipient_id' => $recipient->getKey(),
                'exception' => $exception,
            ]);

            return false;
        }

        return true;
    }
}
