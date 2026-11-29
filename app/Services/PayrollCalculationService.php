<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Setting;
use Carbon\Carbon;

class PayrollCalculationService
{
    public function bonusRate(): float
    {
        return (float) (Setting::query()->value('bonus') ?? 0);
    }

    public function instructorAttendanceCounts(string $month, ?array $instructorIds = null): array
    {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return Attendance::whereNotNull('instructor_id')
            ->when($instructorIds !== null, fn ($query) => $query->whereIn('instructor_id', $instructorIds))
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('instructor_id')
            ->selectRaw('instructor_id, COUNT(*) as aggregate')
            ->pluck('aggregate', 'instructor_id')
            ->all();
    }

    public function payrollAmounts(
        array $row,
        float $bonus,
        bool $isInstructor = false,
        bool $payeApplicable = false,
        ?array $payeConfig = null,
        bool $pensionApplicable = false,
        ?array $pensionConfig = null
    ): array {
        $gross = $this->grossSalary($row, $bonus, $isInstructor);
        $paye = $this->payeAmount($gross, $payeApplicable, $payeConfig);
        $pension = $this->pensionAmounts((float) ($row['basic_salary'] ?? 0), $pensionApplicable, $pensionConfig);
        $deductions = (float) ($row['deductions'] ?? 0);

        return [
            'gross' => round($gross, 2),
            'paye' => $paye,
            'employee_pension' => $pension['employee'],
            'employer_pension' => $pension['employer'],
            'net_pay' => round($gross - $deductions - $paye - $pension['employee'], 2),
        ];
    }

    private function grossSalary(array $row, float $bonus, bool $isInstructor): float
    {
        $basicSalary = (float) ($row['basic_salary'] ?? 0);
        $gross = $isInstructor
            ? max($basicSalary, $bonus)
            : $basicSalary + $bonus;

        return $gross + (float) ($row['allowances'] ?? 0);
    }

    private function payeAmount(float $taxableAmount, bool $payeApplicable, ?array $payeConfig): float
    {
        $payeConfig ??= Setting::payeConfig();

        if (!$payeApplicable || !($payeConfig['enabled'] ?? true) || $taxableAmount <= 0) {
            return 0.0;
        }

        $bands = $payeConfig['bands'] ?? [];
        if (is_array($bands) && $bands !== []) {
            $remaining = $taxableAmount;
            $previousLimit = 0.0;
            $tax = 0.0;
            foreach ($bands as $band) {
                $limit = $band['up_to'] ?? null;
                $rate = (float) ($band['rate'] ?? 0);
                if ($limit === null) {
                    $tax += max($remaining, 0) * $rate;
                    $remaining = 0;
                    break;
                }
                $bandAmount = max(min($taxableAmount, (float) $limit) - $previousLimit, 0);
                $tax += $bandAmount * $rate;
                $previousLimit = (float) $limit;
                $remaining = $taxableAmount - $previousLimit;
                if ($remaining <= 0) {
                    break;
                }
            }

            return round(max($tax, 0), 2);
        }

        $rate = (float) ($payeConfig['rate'] ?? 0);

        return round(max($taxableAmount * $rate, 0), 2);
    }

    private function pensionAmounts(float $basicSalary, bool $pensionApplicable, ?array $pensionConfig): array
    {
        $pensionConfig ??= Setting::pensionConfig();
        $basic = max($basicSalary, 0);

        if (!$pensionApplicable || !($pensionConfig['enabled'] ?? true) || $basic <= 0) {
            return ['employee' => 0.0, 'employer' => 0.0];
        }

        $employeeRate = (float) ($pensionConfig['employee_rate'] ?? 0);
        $employerRate = (float) ($pensionConfig['employer_rate'] ?? 0);

        return [
            'employee' => round(max($basic * $employeeRate, 0), 2),
            'employer' => round(max($basic * $employerRate, 0), 2),
        ];
    }
}
