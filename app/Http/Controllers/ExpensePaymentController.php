<?php

namespace App\Http\Controllers;

use App\Models\expensePayment;
use App\Http\Requests\StoreexpensePaymentRequest;
use App\Http\Requests\UpdateexpensePaymentRequest;
use App\Models\ExpenseTypeOption;
use App\Models\Student;
use App\Models\Expense;
use App\Notifications\ExpensePaymentMade;
use App\Jobs\SendExpensePaymentConfirmationCode;
use App\Services\ExpensePaymentConfirmationDelivery;
use Auth;
use DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Http\Request;
use Carbon\Carbon;
use PDF;
use RealRashid\SweetAlert\Facades\Alert;


class ExpensePaymentController extends Controller
{
    private const CONFIRMATION_CODE_MINUTES = 10;
    private const MAX_CONFIRMATION_ATTEMPTS = 5;

    public function __construct()
    {
        $this->middleware('permission:view expense payments')->only('index');
        $this->middleware('permission:record expense payments')->only([
            'store',
            'requestConfirmationCode',
            'verifyConfirmationCode',
        ]);
        $this->middleware('permission:delete expense payments')->only('destroy');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        // Capture the search keyword from the request if provided
        $search = $request->input('search.value');

        // Base query with eager loading
        $expensePayments = ExpensePayment::with([
            'paymentUser.administrator',
            'student',
            'expense.students',
            // 'expense' => fn ($q) => $q->with('ExpenseTypeOption')
        ])->orderBy('payment_date', 'DESC');

        // Load mapping of expense type option names
        $expenseTypeOptions = ExpenseTypeOption::with('expenseType')->get();
        $optionToTypeName = $expenseTypeOptions->mapWithKeys(fn ($option) => [
            $option->id => $option?->name ?? '-',
        ]);

        // Apply search filter if a search term is present
        if ($search) {
            $expensePayments->where(function($q) use ($search) {
                $q->whereHas('expense', function ($q2) use ($search) {
                    $q2->where('group', 'like', "%$search%");
                })
                ->orWhereHas('student', function ($q3) use ($search) {
                    $q3->where('fname', 'like', "%$search%")
                    ->orWhere('sname', 'like', "%$search%");
                })
                ->orWhere('payment_method', 'like', "%$search%")
                ->orWhere('amount', 'like', "%$search%");
            });
        }

        return DataTables::eloquent($expensePayments)
            ->filter(function () {
                // Search already applied above
            })
            ->addColumn('student', fn ($payment) =>
                $payment->student
                    ? trim(
                        $payment->student->fname . ' ' .
                        ($payment->student->mname ?? '') . ' ' .
                        $payment->student->sname
                    )
                    : '-'
            )
            ->addColumn('group', fn ($payment) =>
                $payment->expense ? $payment->expense->group : '-'
            )
            ->addColumn('expense_type', function ($payment) use ($optionToTypeName) {
                $student = $payment->student;
                $matchedPivot = $payment->expense?->students->firstWhere('id', $student?->id);
                return $matchedPivot && $matchedPivot->pivot->expense_type
                    ? ($optionToTypeName[$matchedPivot->pivot->expense_type] ?? '-')
                    : '-';
            })
            ->addColumn('amount', fn ($payment) =>
                '<div class="text-end"><strong>K' . number_format($payment->amount, 2) . '</strong></div>'
            )
            ->addColumn('payment_method', fn ($payment) =>
                $payment->payment_method ?? '-'
            )
            ->addColumn('date_paid', fn ($payment) =>
                $payment->payment_date
                    ? \Carbon\Carbon::parse($payment->payment_date)->format('j F, Y')
                    : '-'
            )
            ->addColumn('paid_by', function ($payment) {
                return optional($payment->paymentUser->administrator)
                    ? $payment->paymentUser->administrator->fname . ' ' . $payment->paymentUser->administrator->sname
                    : '-';
            })
            ->addColumn('actions', function ($payment) {
                $receipt = '';
                $delete = '';

                if (auth()->user()->can('download expense payment receipts')) {
                    $receipt = '<form method="GET" action="' . url('expense-payment-receipt', $payment->id) . '">
                        <button class="dropdown-item nav-main-link btn download-confirm" type="submit">
                            <i class="fa fa-download me-3"></i> Receipt
                        </button>
                    </form>';

                }

                if (auth()->user()->can('delete expense payments')) {
                    $delete = '<button type="button" class="dropdown-item nav-main-link btn"
                                    data-action="delete-payment" data-payment-id="' . e($payment->id) . '">
                                    <i class="fa fa-trash me-3"></i> Delete
                                </button>';
                }

                if ($receipt === '' && $delete === '') {
                    return '';
                }

                return '
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown"><i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions</button>
                        <div class="dropdown-menu dropdown-menu-end">
                            ' . $receipt . $delete . '
                        </div>
                    </div>
                ';
            })
            ->rawColumns(['amount', 'actions'])
            ->make(true);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StoreexpensePaymentRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function requestConfirmationCode(
        Request $request,
        string $studentId,
        string $expenseId,
        ExpensePaymentConfirmationDelivery $delivery
    ): JsonResponse {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'decimal:0,2'],
        ]);

        $student = Student::with('user')->findOrFail($studentId);
        $expense = $this->payableExpense($student, $expenseId);
        $this->ensureAmountWithinBalance($validated['amount'], $expense);

        try {
            $delivery->validateRecipients($student);
        } catch (RuntimeException) {
            return response()->json([
                'message' => 'The confirmation code could not be sent. Please try again.',
            ], 503);
        }

        $code = (string) random_int(100000, 999999);
        $challengeId = (string) Str::uuid();
        $activeKey = $this->activePaymentConfirmationKey($studentId, $expenseId);
        $previousChallengeId = Cache::get($activeKey);
        $previousChallenge = is_string($previousChallengeId)
            ? Cache::get($this->paymentConfirmationKey($previousChallengeId))
            : null;

        $expiresAt = now()->addMinutes(self::CONFIRMATION_CODE_MINUTES);
        Cache::put($this->paymentConfirmationKey($challengeId), [
            'code_hash' => Hash::make($code),
            'student_id' => $studentId,
            'expense_id' => $expenseId,
            'user_id' => (string) Auth::id(),
            'amount' => $this->normalizeAmount($validated['amount']),
            'attempts' => 0,
            'verified' => false,
            'expires_at' => $expiresAt->timestamp,
        ], $expiresAt);
        Cache::put($activeKey, $challengeId, $expiresAt);

        $queuedForRetry = false;

        try {
            $delivery->send($student, $code, self::CONFIRMATION_CODE_MINUTES);
        } catch (RuntimeException $exception) {
            Log::warning('Direct expense payment confirmation delivery failed; queuing a retry.', [
                'student_id' => $studentId,
                'expense_id' => $expenseId,
                'exception' => get_class($exception),
            ]);

            try {
                SendExpensePaymentConfirmationCode::dispatch(
                    $studentId,
                    $code,
                    self::CONFIRMATION_CODE_MINUTES
                )->onConnection('database');
                $queuedForRetry = true;
            } catch (Throwable $queueException) {
                Cache::forget($this->paymentConfirmationKey($challengeId));
                if (is_array($previousChallenge) && ($previousChallenge['expires_at'] ?? 0) > now()->timestamp) {
                    Cache::put(
                        $activeKey,
                        $previousChallengeId,
                        max(1, $previousChallenge['expires_at'] - now()->timestamp)
                    );
                } else {
                    Cache::forget($activeKey);
                }

                Log::error('Expense payment confirmation job could not be queued.', [
                    'student_id' => $studentId,
                    'expense_id' => $expenseId,
                    'exception' => get_class($queueException),
                ]);

                return response()->json([
                    'message' => 'The confirmation code could not be sent. Please try again.',
                ], 503);
            }
        }

        if (is_string($previousChallengeId)) {
            Cache::forget($this->paymentConfirmationKey($previousChallengeId));
        }

        return response()->json([
            'message' => $queuedForRetry
                ? 'Confirmation code queued for retry.'
                : 'Code has been sent.',
            'challenge_id' => $challengeId,
            'expires_in_minutes' => self::CONFIRMATION_CODE_MINUTES,
            'queued_for_retry' => $queuedForRetry,
        ], 202);
    }

    public function verifyConfirmationCode(Request $request, string $studentId, string $expenseId): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'decimal:0,2'],
            'confirmation_code' => ['required', 'digits:6'],
            'confirmation_challenge_id' => ['required', 'uuid'],
        ]);

        $student = Student::findOrFail($studentId);
        $expense = $this->payableExpense($student, $expenseId);
        $this->ensureAmountWithinBalance($validated['amount'], $expense);
        $this->verifyPaymentConfirmationCode($request, $studentId, $expenseId);

        return response()->json(['message' => 'Code verified.']);
    }

    public function store(StoreexpensePaymentRequest $request, $studentId, $expenseId)
    {
        $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'decimal:0,2'],
            'payment_method' => ['required', 'string', 'in:Cash,Bank Transfer,Mobile Money'],
            'confirmation_challenge_id' => ['required', 'uuid'],
        ]);

        $student = Student::findOrFail($studentId);
        $expense = $this->payableExpense($student, $expenseId);
        $this->ensureAmountWithinBalance($request->amount, $expense);
        $this->consumePaymentConfirmationCode(
            $request->input('confirmation_challenge_id'),
            $studentId,
            $expenseId,
            $request->input('amount')
        );

        Log::info("Processing payment for student ID: {$studentId}, expense ID: {$expenseId} by user ID: " . Auth::id());

        $updatedExpense = null;

        DB::transaction(function () use ($request, $student, $expenseId, &$updatedExpense) {

            $expense = $this->payableExpense($student, $expenseId, true);
            $this->ensureAmountWithinBalance($request->amount, $expense);

            $expensePayment = new ExpensePayment();
            $expensePayment->student_id = $student->id;
            $expensePayment->expense_id = $expenseId;
            $expensePayment->amount = $request->amount;
            $expensePayment->payment_method = $request->payment_method;
            $expensePayment->is_paid = 1;
            $expensePayment->payment_entered_by = auth()->id();
            $expensePayment->payment_date = now();
            $expensePayment->save();

            $expenseBalance = $expense->pivot->balance - $request->amount;
            $expenseStatus = $expenseBalance <= 0 ? 1 : 0;

            $student->expenses()->updateExistingPivot($expenseId, [
                'balance' => $expenseBalance,
                'paid' => $expense->pivot->paid + $request->amount,
                'status' => $expenseStatus,
            ]);

            Log::info("Payment of {$request->amount} recorded for student ID: {$student->id} | Expense ID: {$expenseId} | Balance: {$expenseBalance}");

            $updatedExpense = $student->expenses()->where('expenses.id', $expenseId)->firstOrFail();

            if ($student->user) {
                try {
                    $notification = (new ExpensePaymentMade($student, $updatedExpense, $expensePayment))
                        ->onConnection('database')
                        ->afterCommit();
                    $student->user->notify($notification);
                    Log::info("Payment receipt notification queued for student user ID: {$student->user->id}");
                } catch (\Exception $e) {
                    Log::error("Failed to send ExpensePaymentMade notification: " . $e->getMessage(), [
                        'student_id' => $student->id,
                        'expense_id' => $expenseId,
                    ]);
                }
            }
        });

        return response()->json([
            'message' => 'Payment recorded successfully.',
            'expense' => [
                'id' => $updatedExpense->id,
                'pivot' => [
                    'paid' => $updatedExpense->pivot->paid,
                    'balance' => $updatedExpense->pivot->balance,
                    'status' => (int) $updatedExpense->pivot->status,
                ],
            ],
        ]);
    }

    private function payableExpense(Student $student, string $expenseId, bool $lockForUpdate = false): Expense
    {
        $query = $student->expenses()->where('expenses.id', $expenseId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $expense = $query->firstOrFail();

        if (!$expense->approved) {
            Log::warning("Attempted payment on unapproved expense ID: {$expenseId}");
            abort(403, 'Expense is not approved yet.');
        }

        if ($expense->pivot->status == 1) {
            Log::info("Payment already completed for expense ID: {$expenseId} by student ID: {$student->id}");
            abort(422, 'Student has already paid for this expense.');
        }

        if ($expense->pivot->repeat == 1) {
            Log::info("Attempted payment on repeat-locked expense ID: {$expenseId} for student ID: {$student->id}");
            abort(422, 'Student is repeating and cannot not be paid.');
        }

        return $expense;
    }

    private function ensureAmountWithinBalance($amount, Expense $expense): void
    {
        if ((float) $amount > (float) $expense->pivot->balance) {
            Log::info('Expense payment amount exceeds remaining balance.', [
                'expense_id' => $expense->id,
                'requested_amount' => $amount,
            ]);
            abort(422, 'Amount must not exceed the remaining balance.');
        }
    }

    private function verifyPaymentConfirmationCode(Request $request, string $studentId, string $expenseId): void
    {
        $challengeId = $request->input('confirmation_challenge_id');
        $challengeKey = $this->paymentConfirmationKey($challengeId);
        $activeKey = $this->activePaymentConfirmationKey($studentId, $expenseId);

        Cache::lock($challengeKey . ':lock', 10)->block(5, function () use (
            $request,
            $studentId,
            $expenseId,
            $challengeId,
            $challengeKey,
            $activeKey
        ): void {
            $challenge = Cache::get($challengeKey);
            if (!$this->isValidPaymentChallenge(
                $challenge,
                $studentId,
                $expenseId,
                $challengeId,
                $request->input('amount'),
                $activeKey
            )) {
                abort(422, 'The confirmation code is invalid or expired. Request a new code.');
            }

            if (!Hash::check($request->input('confirmation_code'), $challenge['code_hash'])) {
                $this->recordInvalidConfirmationAttempt($challenge, $challengeKey, $activeKey);
            }

            $challenge['verified'] = true;
            Cache::put(
                $challengeKey,
                $challenge,
                max(1, $challenge['expires_at'] - now()->timestamp)
            );
        });
    }

    private function consumePaymentConfirmationCode(
        string $challengeId,
        string $studentId,
        string $expenseId,
        $amount
    ): void {
        $challengeKey = $this->paymentConfirmationKey($challengeId);
        $activeKey = $this->activePaymentConfirmationKey($studentId, $expenseId);

        Cache::lock($challengeKey . ':lock', 10)->block(5, function () use (
            $challengeId,
            $challengeKey,
            $activeKey,
            $studentId,
            $expenseId,
            $amount
        ): void {
            $challenge = Cache::get($challengeKey);
            if (!$this->isValidPaymentChallenge(
                $challenge,
                $studentId,
                $expenseId,
                $challengeId,
                $amount,
                $activeKey
            )) {
                abort(422, 'The confirmation code is invalid or expired. Request a new code.');
            }

            if (!($challenge['verified'] ?? false)) {
                abort(422, 'Verify the confirmation code before saving the payment.');
            }

            Cache::forget($challengeKey);
            Cache::forget($activeKey);
        });
    }

    private function isValidPaymentChallenge(
        $challenge,
        string $studentId,
        string $expenseId,
        string $challengeId,
        $amount,
        string $activeKey
    ): bool {
        return is_array($challenge)
            && ($challenge['student_id'] ?? null) === $studentId
            && ($challenge['expense_id'] ?? null) === $expenseId
            && ($challenge['user_id'] ?? null) === (string) Auth::id()
            && ($challenge['amount'] ?? null) === $this->normalizeAmount($amount)
            && Cache::get($activeKey) === $challengeId
            && ($challenge['expires_at'] ?? 0) > now()->timestamp;
    }

    private function recordInvalidConfirmationAttempt(array $challenge, string $challengeKey, string $activeKey): void
    {
        $challenge['attempts'] = ((int) $challenge['attempts']) + 1;

        if ($challenge['attempts'] >= self::MAX_CONFIRMATION_ATTEMPTS) {
            Cache::forget($challengeKey);
            Cache::forget($activeKey);
            abort(422, 'Too many incorrect confirmation codes. Request a new code.');
        }

        Cache::put(
            $challengeKey,
            $challenge,
            max(1, $challenge['expires_at'] - now()->timestamp)
        );
        abort(422, 'The confirmation code is incorrect.');
    }

    private function paymentConfirmationKey(string $challengeId): string
    {
        return 'expense-payment-confirmation:' . $challengeId;
    }

    private function activePaymentConfirmationKey(string $studentId, string $expenseId): string
    {
        return 'expense-payment-confirmation-active:' . Auth::id() . ':' . $studentId . ':' . $expenseId;
    }

    private function normalizeAmount($amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }


    /**
     * Display the specified resource.
     *
     * @param  \App\Models\expensePayment  $expensePayment
     * @return \Illuminate\Http\Response
     */
    public function show(expensePayment $expensePayment)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\expensePayment  $expensePayment
     * @return \Illuminate\Http\Response
     */
    public function edit(expensePayment $expensePayment)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdateexpensePaymentRequest  $request
     * @param  \App\Models\expensePayment  $expensePayment
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateexpensePaymentRequest $request, expensePayment $expensePayment)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\expensePayment  $expensePayment
     * @return \Illuminate\Http\Response
     */
    public function destroy($expensePayment)
    {
        try {
            DB::beginTransaction();

            // Find the payment
            $payment = ExpensePayment::findOrFail($expensePayment);

            // Backup values before deletion
            $amount = $payment->amount;
            $studentId = $payment->student_id;
            $expenseId = $payment->expense_id;

            // Delete the payment
            $payment->delete();

            // Find the matching expense_student record
            $expenseStudent = DB::table('expense_student')
                ->where('student_id', $studentId)
                ->where('expense_id', $expenseId)
                ->first();

            if ($expenseStudent) {
                // Update the values
                DB::table('expense_student')
                    ->where('id', $expenseStudent->id)
                    ->update([
                        'paid' => max(0, $expenseStudent->paid - $amount),
                        'balance' => $expenseStudent->balance + $amount,
                        'status' => $expenseStudent->balance + $amount > 0 ? 0 : 1,
                        'updated_at' => now(),
                    ]);
            }

            DB::commit();

            return response()->json(['message' => 'Payment deleted successfully.'], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Payment delete failed: ' . $e->getMessage());

            report($e);
            return response()->json(['error' => 'Something went wrong.'], 500);
        }
    }


    // public function deleteExpensePayment($id)
    // {
    //     if (!auth()->user()->can('access portal')) {
    //         abort(403, 'Unauthorized.');
    //     }

    //     try {
    //         DB::beginTransaction();

    //         // Find the payment
    //         $payment = ExpensePayment::findOrFail($id);

    //         // Check if it’s already deleted or approved if needed
    //         if (!$payment->status) {
    //             return response()->json(['error' => 'Payment is already deleted.'], 409);
    //         }

    //         // Update payment status
    //         $payment->status = false;
    //         $payment->save();

    //         // Optionally: adjust balances or related models
    //         if ($payment->amount) {
    //             $payment->amount -= $payment->amount;
    //             $payment->save();
    //         }

    //         DB::commit();

    //         return response()->json(['message' => 'Payment deleted successfully.'], 200);

    //     } catch (\Exception $e) {
    //         DB::rollBack();
    //         report($e);
    //         return response()->json(['error' => 'Something went wrong.'], 500);
    //     }
    // }

    public function expensePaymentReportSummary(Request $request)
    {
        $period = $request->input('period');
        $startDate = null;
        $endDate = null;
        $query = ExpensePayment::with(['student', 'expense']);

        switch ($period) {
            case 'today':
                $query->whereDate('created_at', Carbon::today());
                break;

            case 'yesterday':
                $query->whereDate('created_at', Carbon::yesterday());
                break;

            case 'thisweek':
                $query->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
                break;

            case 'lastweek':
                $query->whereBetween('created_at', [Carbon::now()->subWeek()->startOfWeek(), Carbon::now()->subWeek()->endOfWeek()]);
                break;

            case 'thismonth':
                $query->whereMonth('created_at', Carbon::now()->month)->whereYear('created_at', Carbon::now()->year);
                break;

            case 'lastmonth':
                $query->whereMonth('created_at', Carbon::now()->subMonth()->month)->whereYear('created_at', Carbon::now()->subMonth()->year);
                break;

            case 'thisyear':
                $query->whereYear('created_at', Carbon::now()->year);
                break;

            case 'lastyear':
                $query->whereYear('created_at', Carbon::now()->subYear()->year);
                break;

            case 'custom':
                $startDate = $request->input('start_date');
                $endDate = $request->input('end_date');

                if (!$startDate || !$endDate) {
                    Alert::error('Invalid Date', 'Please select both start and end dates.');
                    return back();
                }

                // Ensure dates are valid
                try {
                    $start = Carbon::parse($startDate)->startOfDay();
                    $end = Carbon::parse($endDate)->endOfDay();

                    if ($start->greaterThan($end)) {
                        Alert::error('Invalid Date Range', 'Start date cannot be after the end date.');
                        return back();
                    }

                    $query->whereBetween('created_at', [$start, $end]);
                } catch (\Exception $e) {
                    Alert::error('Invalid Date Format', 'Please enter valid dates.');
                    return back();
                }
                break;

            default:
                Alert::error('No selection made', 'Please make a valid selection.');
                return back();
        }

        $expensePayments = $query->get();

        if ($expensePayments->isEmpty()) {
            Alert::error('Empty', 'No expense payments found for the selected period.');
            return back();
        }

        $setting = $this->setting;
        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com');

        $pdf = PDF::loadView('pdf_templates.expensePaymentSummary', compact('setting', 'qrCode', 'expensePayments', 'period', 'startDate', 'endDate'));

        return $pdf->download('Daron Driving School-' . $period . ' Expense Payment Summary.pdf');
    }
}
