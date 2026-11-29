<?php

namespace App\Services;

use App\Models\PayrollGroup;
use App\Models\User;
use App\Notifications\PayrollPendingReview;
use Illuminate\Support\Facades\Log;
use Throwable;

class PayrollReviewNotificationService
{
    public function notify(PayrollGroup $group): void
    {
        try {
            $group->loadCount('payrolls');
            $reviewers = User::query()
                ->where(function ($query) {
                    $query->permission(['process payroll', 'review payroll'])
                        ->orWhereHas('roles', fn ($roles) => $roles->whereIn('name', ['superAdmin', 'Super-Admin', 'admin']));
                })
                ->get()
                ->unique('id');

            foreach ($reviewers as $reviewer) {
                $reviewer->notify(new PayrollPendingReview($group));
            }
        } catch (Throwable $exception) {
            Log::warning('Payroll review notification failed.', [
                'payroll_group_id' => $group->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
