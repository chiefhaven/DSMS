<?php

namespace App\Console\Commands;

use App\Models\Administrator;
use App\Models\Instructor;
use App\Models\Payroll;
use App\Models\PayrollGroup;
use App\Models\Setting;
use App\Services\PayrollCalculationService;
use App\Services\PayrollReviewNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GeneratePayrollDrafts extends Command
{
    protected $signature = 'hrm:generate-payroll-drafts {--month= : Payroll month to generate (YYYY-MM), defaults to current month}';

    protected $description = 'Generate a pending payroll draft for active staff';

    public function handle(
        PayrollCalculationService $calculations,
        PayrollReviewNotificationService $reviewNotifications
    ): int {
        $month = $this->option('month') ?: Carbon::now('Africa/Harare')->format('Y-m');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $this->error('Invalid --month value. Expected YYYY-MM.');

            return self::FAILURE;
        }

        $employees = collect();
        foreach (Instructor::with('salaryGrade')->whereRaw("LOWER(status) = 'active'")->get() as $instructor) {
            $employees->push([
                'type' => 'instructor',
                'id' => (string) $instructor->getKey(),
                'employee' => $instructor,
            ]);
        }
        foreach (Administrator::with('salaryGrade')->whereRaw("LOWER(status) = 'active'")->get() as $administrator) {
            $employees->push([
                'type' => 'administrator',
                'id' => (string) $administrator->getKey(),
                'employee' => $administrator,
            ]);
        }

        $existing = Payroll::withTrashed()
            ->where('payment_month', $month)
            ->get();
        $existingInstructorIds = $existing->pluck('instructor_id')->filter()->map(fn ($id) => (string) $id)->all();
        $existingAdministratorIds = $existing->pluck('administrator_id')->filter()->map(fn ($id) => (string) $id)->all();
        $missingSalary = [];
        $eligible = $employees->filter(function ($row) use ($existingInstructorIds, $existingAdministratorIds, &$missingSalary) {
            $existingIds = $row['type'] === 'instructor' ? $existingInstructorIds : $existingAdministratorIds;
            if (in_array($row['id'], $existingIds, true)) {
                return false;
            }

            if ($row['employee']->effective_basic_salary === null) {
                $missingSalary[] = trim($row['employee']->fname . ' ' . $row['employee']->sname);

                return false;
            }

            return true;
        })->values();

        if ($missingSalary !== []) {
            $this->warn('Skipped active staff without a configured basic salary: ' . implode(', ', $missingSalary));
        }

        if ($eligible->isEmpty()) {
            $this->info("No new payroll records to generate for {$month}.");

            return self::SUCCESS;
        }

        $monthLabel = Carbon::createFromFormat('Y-m', $month)->format('F Y');
        $rate = $calculations->bonusRate();
        $attendanceCounts = $calculations->instructorAttendanceCounts($month);
        $payeConfig = Setting::payeConfig();
        $pensionConfig = Setting::pensionConfig();

        $group = DB::transaction(function () use (
            $eligible,
            $month,
            $monthLabel,
            $rate,
            $attendanceCounts,
            $payeConfig,
            $pensionConfig,
            $calculations
        ) {
            $group = PayrollGroup::create([
                'name' => 'Automated Payroll ' . $monthLabel,
                'payment_month' => $month,
                'created_by' => null,
            ]);

            foreach ($eligible as $row) {
                $employee = $row['employee'];
                $isInstructor = $row['type'] === 'instructor';
                $attendances = $isInstructor
                    ? (int) ($attendanceCounts[$row['id']] ?? 0)
                    : 0;
                $bonus = round($attendances * $rate, 2);
                $amounts = $calculations->payrollAmounts(
                    [
                        'basic_salary' => $employee->effective_basic_salary,
                        'allowances' => 0,
                        'deductions' => 0,
                    ],
                    $bonus,
                    $isInstructor,
                    (bool) ($employee->paye ?? false),
                    $payeConfig,
                    (bool) ($employee->pension_applicable ?? false),
                    $pensionConfig
                );

                Payroll::create([
                    'instructor_id' => $isInstructor ? $row['id'] : null,
                    'administrator_id' => $isInstructor ? null : $row['id'],
                    'payroll_group_id' => $group->id,
                    'payment_month' => $month,
                    'basic_salary' => $employee->effective_basic_salary,
                    'allowances' => 0,
                    'bonus' => $bonus,
                    'bonus_attendances' => $attendances,
                    'deductions' => 0,
                    'paye' => $amounts['paye'],
                    'employee_pension' => $amounts['employee_pension'],
                    'employer_pension' => $amounts['employer_pension'],
                    'net_pay' => $amounts['net_pay'],
                    'payment_date' => null,
                    'status' => 'Pending',
                    'created_by' => null,
                ]);
            }

            return $group;
        });

        $reviewNotifications->notify($group);
        $this->info("Generated pending payroll group {$group->name} with {$eligible->count()} employee records.");

        return self::SUCCESS;
    }
}
