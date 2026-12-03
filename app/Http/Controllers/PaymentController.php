<?php

namespace App\Http\Controllers;

use App\Models\Administrator;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Auth;
use RealRashid\SweetAlert\Facades\Alert;
use PDF;
use App\Models\Invoice;
use App\Models\Course;
use App\Models\Student;
use App\Notifications\Expense;
use App\Notifications\PaymentCreatorStatusNotification;
use App\Services\PaymentWorkflowNotificationService;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;
use BD;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Services\WorkflowCreatorNotificationService;

class PaymentController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:access management')->except(['index', 'fetchPayments', 'store', 'destroy', 'review', 'approve', 'reject']);
        $this->middleware('permission:view fee payments|view own fee payments')->only(['index', 'fetchPayments']);
        $this->middleware('permission:record fee payments')->only('store');
        $this->middleware('permission:delete fee payments')->only('destroy');
        $this->middleware('permission:review fee payments')->only('review');
        $this->middleware('permission:approve fee payments')->only('approve');
        $this->middleware('permission:review fee payments|approve fee payments')->only('reject');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return view('payments.payments');
    }

    public function fetchPayments(Request $request): JsonResponse
    {
        // Capture the search keyword from the request if provided
        $search = $request->input('search.value'); // This is the global search input

        $payments = Payment::readableBy(Auth::user())->with(['student', 'paymentMethod', 'invoice'])
            ->orderBy('created_at', 'DESC');

        if ($search) {
            $payments->where(function($query) use ($search) {
                $query->where('transaction_id', 'like', "%$search%")
                    ->orWhereHas('student', function($q) use ($search) {
                         $q->where('fname', 'like', "%$search%")
                            ->orWhere('mname', 'like', "%$search%")
                            ->orWhere('sname', 'like', "%$search%");
                    });
            });
        }

        return DataTables::of($payments)
        ->filter(function () {
            // Search already applied above
        })
        ->addColumn('actions', function ($payment) {
            $viewAction = $this->paymentDetailsAction($payment, 'details');
            $workflowAction = '';
            $delete = '';

            if ($payment->invoice && $payment->invoice->status === 'approved') {
                if ($payment->status === 'reviewing' && auth()->user()->can('review fee payments')) {
                    $workflowAction = $this->paymentDetailsAction($payment, 'review');
                } elseif ($payment->status === 'reviewed' && auth()->user()->can('approve fee payments')) {
                    $workflowAction = $this->paymentDetailsAction($payment, 'approve');
                }
            }

            if (auth()->user()->can('delete fee payments')) {
                $delete = '<form method="POST" action="' . route('payments.destroy', $payment->id) . '" style="display:inline;">
                                    ' . csrf_field() . method_field('DELETE') . '
                                    <button type="submit" class="btn dropdown-item nav-main-link delete-confirm text-danger">
                                        <i class="fa fa-trash me-3"></i> Delete
                                    </button>
                               </form>';
            }

            return '
                <div class="dropdown d-inline-block">
                    <button class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown"><i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions</button>
                    <div class="dropdown-menu dropdown-menu-end">
                        ' . $viewAction . $workflowAction . $delete . '
                    </div>
                </div>
            ';
        })
        ->addColumn('transaction_id', function ($payment) {
            return $payment->transaction_id ?? '-';
        })
        ->addColumn('student', function ($payment) {
            // Check if student relationship exists
            if (!$payment->student) {
                return '-';
            }

            // Build name parts, handling empty middle names
            $nameParts = [
                $payment->student->fname ?? '',
                $payment->student->mname ?? '',
                $payment->student->sname ?? ''
            ];

            // Filter out empty parts and join with spaces
            $fullName = implode(' ', array_filter($nameParts));

            return '<span class="text-title">' . e($fullName ?: '-') . '</span>';
        })
        ->addColumn('payment_method', function ($payment) {
            return $payment->paymentMethod->name ?? '-';
        })
        ->addColumn('amount', function ($payment) {
            return '<div class="text-end">
                        <strong>K' . number_format($payment->amount_paid, 2) . '</strong>
                    </div>';
        })
        ->addColumn('entered_by', function ($payment) {
            return $payment->entered_by;
        })
        ->addColumn('date', function ($payment) {
            return $payment->created_at ? $payment->created_at->format('j F, Y') : '-';
        })
        ->addColumn('status', function ($payment) {
            $status = $payment->status ?? 'approved';
            $class = match ($status) {
                'reviewing' => 'bg-warning text-dark',
                'reviewed' => 'bg-info text-dark',
                'approved' => 'bg-success',
                'rejected' => 'bg-danger',
                default => 'bg-secondary',
            };

            return '<span class="badge rounded-pill ' . $class . '">' . e(ucfirst($status)) . '</span>';
        })
        ->addColumn('payment_proof', function ($payment) {
            if ($payment->payment_proof) {
                $imagePath = 'media/paymentProof/' . $payment->payment_proof;
                return '
                    <div class="text-center">
                        <a href="'.asset($imagePath).'"
                            target="_blank"
                            class="">
                            <img src="'.asset($imagePath).'"
                                width="100px"
                                alt="Proof of Payment"
                                onerror="this.onerror=null;this.src=\''.asset('media/default-image.png').'\'">
                        </a>
                    </div>
                ';
            }
            return 'No proof uploaded';
        })
        ->rawColumns(['actions', 'amount', 'payment_proof', 'student', 'status'])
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
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $cashId = DB::table('payment_methods')->where('name', 'Cash')->value('id');

        $validator = Validator::make($request->all(), [
            'invoice_id'     => 'required',
            'payment_method' => ['required', Rule::exists('payment_methods', 'id')],
            'paid_amount'    => 'required|numeric|min:1',
            'transaction_number' => [
                Rule::requiredIf(fn () => $request->payment_method != $cashId),
                'nullable',
                'string',
                'min:1',
                'max:255',
            ],
            'payment_proof'  => [
                Rule::requiredIf(fn () => $request->payment_method != $cashId),
                'nullable',
                'image',
                'mimes:jpeg,png,jpg,gif,pdf',
                'max:5120'
            ],
        ], [
            'invoice_id.required'         => 'No invoice is being paid for!',
            'paid_amount.numeric'         => 'Amount Paid must be a number',
            'paid_amount.min'             => 'Amount Paid must be at least one',
            'payment_method.exists'       => 'The selected payment method does not exist.',
            'payment_method.required'     => 'Please select a payment method.',
            'transaction_number.required' => 'Transaction number is required for non-cash payments.',
            'transaction_number.min'      => 'Transaction number must not be empty.',
            'payment_proof.required'      => 'Payment proof is required for non-cash payments.',
            'payment_proof.image'         => 'The payment proof must be an image.',
            'payment_proof.mimes'         => 'The payment proof must be a file of type: jpeg, png, jpg, gif, or pdf.',
            'payment_proof.max'           => 'The payment proof must not be greater than 5MB.',
        ]);


        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 422);
        }

        $isSuperAdmin = Auth::user()->hasRole('superAdmin');
        $uploadedPath = null;
        try {
            $payment = DB::transaction(function () use ($request, &$uploadedPath, $isSuperAdmin) {
                $invoice = Invoice::with('student')->whereKey($request->input('invoice_id'))->lockForUpdate()->firstOrFail();
                abort_if(!$invoice->student, 404, 'Student not found for this invoice.');
                abort_unless($invoice->status === 'approved', 422, 'Payments can only be recorded for an approved invoice.');
                $availableBalance = $invoice->payableBalance();
                abort_if((float) $request->input('paid_amount') > $availableBalance, 422, 'Payment amount cannot exceed the remaining balance after pending payments.');

                $payment = new Payment;
                if ($request->hasFile('payment_proof')) {
                    $directory = public_path('media/paymentProof');
                    if (!File::isDirectory($directory) && !File::makeDirectory($directory, 0755, true)) {
                        throw new \RuntimeException('Unable to create the payment proof directory.');
                    }
                    $filename = Str::uuid() . '.' . $request->file('payment_proof')->extension();
                    $request->file('payment_proof')->move($directory, $filename);
                    $uploadedPath = $directory . DIRECTORY_SEPARATOR . $filename;
                    $payment->payment_proof = $filename;
                }

                $payment->amount_paid = $request->input('paid_amount');
                $payment->payment_method_id = $request->input('payment_method');
                if ($request->filled('transaction_number')) {
                    $payment->transaction_id = $request->input('transaction_number');
                }
                $payment->invoice_id = $invoice->getKey();
                $payment->student_id = $invoice->student->id;
                $payment->entered_by = Auth::user()->name;
                $payment->recorded_by_user_id = Auth::id();
                $payment->status = $isSuperAdmin ? 'approved' : 'reviewing';
                $payment->save();

                if ($isSuperAdmin) {
                    $invoice->invoice_amount_paid += $payment->amount_paid;
                    $invoice->invoice_balance = $invoice->invoice_total - $invoice->invoice_amount_paid;
                    $invoice->save();
                }

                return $payment;
            });
        } catch (\Throwable $e) {
            if ($uploadedPath && File::exists($uploadedPath) && !File::delete($uploadedPath)) {
                Log::error('Failed to remove payment proof after payment rollback.', ['path' => $uploadedPath]);
            }
            throw $e;
        }

        if ($isSuperAdmin) {
            try {
                (new NotificationController())->balanceSMS($payment->student_id, 'Payment');
            } catch (\Throwable $exception) {
                Log::error("Payment notification error for student {$payment->student_id}: " . $exception->getMessage());
            }
        } else {
            app(PaymentWorkflowNotificationService::class)->notifyReviewers($payment);
        }

        return response()->json([
            'message' => $isSuperAdmin ? 'Payment approved.' : 'Payment submitted for review.',
            'transaction_id' => $payment->transaction_id,
        ]);
    }

    public function review(Payment $payment)
    {
        DB::transaction(function () use ($payment) {
            $invoiceId = Payment::whereKey($payment->getKey())->value('invoice_id');
            abort_unless($invoiceId, 422, 'This payment is not linked to an invoice.');
            $invoice = Invoice::whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            abort_unless($invoice->status === 'approved', 422, 'The invoice must be approved before its payments.');

            $lockedPayment = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedPayment->invoice_id === (int) $invoice->getKey(), 422, 'Payment invoice has changed.');
            abort_unless($lockedPayment->status === 'reviewing', 422, 'Only payments awaiting review can be reviewed.');
            $lockedPayment->status = 'reviewed';
            $lockedPayment->save();
        });

        $payment->refresh();
        app(PaymentWorkflowNotificationService::class)->notifyApprovers($payment);
        app(WorkflowCreatorNotificationService::class)->notifyPaymentCreator(
            $payment,
            PaymentCreatorStatusNotification::REVIEWED
        );

        Alert::toast('Payment reviewed and ready for approval.', 'success');

        return redirect()->route('invoices.show', $payment->invoice_id);
    }

    public function approve(Payment $payment)
    {
        $studentId = DB::transaction(function () use ($payment) {
            $invoiceId = Payment::whereKey($payment->getKey())->value('invoice_id');
            abort_unless($invoiceId, 422, 'This payment is not linked to an invoice.');
            $invoice = Invoice::whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            abort_unless($invoice->status === 'approved', 422, 'The invoice must be approved before its payments.');

            $lockedPayment = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedPayment->invoice_id === (int) $invoice->getKey(), 422, 'Payment invoice has changed.');
            abort_unless($lockedPayment->status === 'reviewed', 422, 'Only reviewed payments can be approved.');
            abort_if(
                (float) $lockedPayment->amount_paid > (float) $invoice->invoice_balance,
                422,
                'Payment amount exceeds the remaining invoice balance.'
            );

            $lockedPayment->status = 'approved';
            $lockedPayment->save();

            $invoice->invoice_amount_paid += $lockedPayment->amount_paid;
            $invoice->invoice_balance = $invoice->invoice_total - $invoice->invoice_amount_paid;
            $invoice->save();

            return $invoice->student_id;
        });

        $payment->refresh();
        app(WorkflowCreatorNotificationService::class)->notifyPaymentCreator(
            $payment,
            PaymentCreatorStatusNotification::APPROVED
        );

        try {
            (new NotificationController())->balanceSMS($studentId, 'Payment');
        } catch (\Throwable $exception) {
            Log::error("Payment notification error for student {$studentId}: " . $exception->getMessage());
        }

        Alert::toast('Payment approved and invoice balance updated.', 'success');

        return redirect()->route('invoices.show', $payment->invoice_id);
    }

    public function reject(Request $request, Payment $payment)
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);
        $reason = trim($validated['rejection_reason']);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'A rejection note is required.',
            ]);
        }

        DB::transaction(function () use ($payment, $reason) {
            $invoiceId = Payment::whereKey($payment->getKey())->value('invoice_id');
            abort_unless($invoiceId, 422, 'This payment is not linked to an invoice.');
            $invoice = Invoice::whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            abort_unless($invoice->status === 'approved', 422, 'The invoice must be approved before its payments.');

            $lockedPayment = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedPayment->invoice_id === (int) $invoice->getKey(), 422, 'Payment invoice has changed.');
            if ($lockedPayment->status === 'reviewing') {
                abort_unless(Auth::user()->can('review fee payments'), 403);
            } elseif ($lockedPayment->status === 'reviewed') {
                abort_unless(Auth::user()->can('approve fee payments'), 403);
            } else {
                abort(422, 'Only payments awaiting review or approval can be rejected.');
            }

            $lockedPayment->status = 'rejected';
            $lockedPayment->rejection_reason = $reason;
            $lockedPayment->rejected_by_user_id = Auth::id();
            $lockedPayment->rejected_at = now();
            $lockedPayment->save();
        });

        $payment->refresh();
        app(WorkflowCreatorNotificationService::class)->notifyPaymentCreator(
            $payment,
            PaymentCreatorStatusNotification::REJECTED,
            $reason
        );

        Alert::toast('Payment rejected and returned to the creator.', 'success');

        return redirect()->route('invoices.show', $payment->invoice_id);
    }

    private function paymentDetailsAction(Payment $payment, string $action): string
    {
        return view('payments.partials.workflow-action', compact('payment', 'action'))->render();
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Payment  $payment
     * @return \Illuminate\Http\Response
     */
    public function show(Payment $payment)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Payment  $payment
     * @return \Illuminate\Http\Response
     */
    public function edit(Payment $payment)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Payment  $payment
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Payment $payment)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Payment  $payment
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $payment = DB::transaction(function () use ($id) {
            $payment = Payment::readableBy(Auth::user())->whereKey($id)->lockForUpdate()->firstOrFail();
            $invoiceId = $payment->getAttribute('invoice_id');
            $invoiceQuery = $invoiceId
                ? Invoice::whereKey($invoiceId)
                : Invoice::where('student_id', $payment->student_id);
            if (($payment->status ?? 'approved') === 'approved'
                && ($invoice = $invoiceQuery->lockForUpdate()->first())) {
                $invoice->invoice_balance += $payment->amount_paid;
                $invoice->invoice_amount_paid -= $payment->amount_paid;
                $invoice->save();
            }
            $payment->delete();
            return $payment;
        });

        if ($payment->payment_proof) {
            $filePath = public_path('media/paymentProof/' . $payment->payment_proof);
            if (File::exists($filePath) && !File::delete($filePath)) {
                Log::error('Payment deleted but proof file could not be removed.', ['payment_id' => $payment->id, 'path' => $filePath]);
                Alert::toast('Payment deleted, but its proof file could not be removed.', 'warning');
                return back();
            }
        }

        Alert::toast('Payment deleted successfully.', 'success');
        return back();
    }

}
