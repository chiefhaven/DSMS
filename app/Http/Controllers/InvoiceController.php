<?php

namespace App\Http\Controllers;
use App\Http\Controllers\havenUtils;

use Illuminate\Http\Request;
use App\Models\Invoice;
use App\Models\Course;
use App\Models\Fleet;
use App\Models\Student;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Http\Requests\UpdateInvoiceRequest;
use App\Models\Administrator;
use App\Models\Classroom;
use App\Notifications\StudentEnrolled;
use App\Notifications\StudentEnrollment;
use App\Notifications\InvoiceCreatorStatusNotification;
use App\Notifications\PaymentCreatorStatusNotification;
use Illuminate\Support\Str;
use Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use RealRashid\SweetAlert\Facades\Alert;
use PDF;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use App\Services\StudentNumber;
use App\Services\StudentAccountSetupDelivery;
use App\Services\InvoiceWorkflowNotificationService;
use App\Services\WorkflowCreatorNotificationService;
use Throwable;


class InvoiceController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view invoices|review invoices|approve invoices')->only(['index', 'fetchInvoices', 'search']);
        $this->middleware('permission:view invoices|review invoices|approve invoices|review fee payments|approve fee payments')->only('show');
        $this->middleware('permission:Enroll students')->only(['create', 'store']);
        $this->middleware('permission:review invoices')->only('review');
        $this->middleware('permission:approve invoices')->only('approve');
        $this->middleware('permission:review invoices|approve invoices|review fee payments|approve fee payments')->only('paymentProof');
        $this->middleware('permission:edit invoices')->only(['edit', 'update']);
        $this->middleware('permission:delete invoices')->only('destroy');
        $this->middleware('permission:download invoices')->only('invoicePDF');
    }

/**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return view('invoices.invoices');
    }

    public function fetchInvoices(Request $request): JsonResponse
    {
        // Capture the search keyword from the request if provided
        $search = $request->input('search.value'); // This is the global search input

        //$status = $request->status;

        $invoices = Invoice::with('Student', 'User')->orderBy('created_at', 'DESC');

        if ($search) {
            $invoices->where(function ($query) use ($search) {
                $query->where('invoice_number', 'like', "%$search%")
                      ->orWhereHas('Student', function ($q) use ($search) {
                          $q->where('fname', 'like', "%$search%")
                            ->orWhere('mname', 'like', "%$search%")
                            ->orWhere('sname', 'like', "%$search%");
                      })->orWhereHas('Student.course', function ($q) use ($search) {
                          $q->where('name', 'like', "%$search%");
                      })->orWhereHas('User', function ($q) use ($search) {
                          $q->where('name', 'like', "%$search%");
                      });
            });
        }

        return DataTables::of($invoices)
            ->filter(function () {
                // Search already applied above
            })
            ->addColumn('invoice_number', function ($invoice) {
                return e($invoice->invoice_number);
            })
            ->addColumn('student_name', function ($invoice) {
                $middle = $invoice->student->mname ? $invoice->student->mname . ' ' : '';
                return '<span class="text-uppercase">' . e($invoice->student->fname) . ' ' . e($middle) . '<b>' . e($invoice->student->sname) . '</b></span>';
            })
            ->addColumn('created_by', function ($invoice) {
                return e($invoice->User->name ?? '-');
            })
            ->addColumn('course', function ($invoice) {
                return $invoice->course->name;
            })
            ->addColumn('course_price', function ($invoice) {
                return 'K' . number_format($invoice->invoice_total ?? 0);
            })
            ->addColumn('discount', function ($invoice) {
                return 'K' . number_format($invoice->invoice_discount ?? 0);
            })
            ->addColumn('total', function ($invoice) {
                $invoiceBalance = $invoice->invoice_total ?? 0;
                $balanceClass = $invoiceBalance > 0 ? 'text-danger' : 'text-success';

                return '<strong>
                            <span class="' . $balanceClass . '">
                                K' . number_format($invoiceBalance, 2) . '
                            </span>
                        </strong>';
            })
            ->addColumn('paid', function ($invoice) {
                $paid = $invoice->invoice_amount_paid ?? 0;

                return '<strong>
                            K' . number_format($paid, 2) . '
                        </strong>';
            })
            ->addColumn('balance', function ($invoice) {
                $invoiceBalance = $invoice->invoice_balance ?? 0;
                $balanceClass = $invoiceBalance > 0 ? 'text-danger' : 'text-success';

                return '<strong>
                            <span class="' . $balanceClass . '">
                                K' . number_format($invoiceBalance, 2) . '
                            </span>
                        </strong>';
            })
            ->addColumn('status', fn ($invoice) => str_replace('_', ' ', ucfirst($invoice->status ?? 'approved')))
            ->addColumn('due_date', function ($invoice) {
                return $invoice->invoice_payment_due_date
                    ? $invoice->invoice_payment_due_date->format('d M, Y')
                    : '-';
            })
            ->addColumn('updated_at', function ($invoice) {
                return $invoice->updated_at
                    ? $invoice->updated_at->format('d M, Y')
                    : '-';
            })
            ->addColumn('date_created', function ($invoice) {
                return $invoice->created_at
                    ? $invoice->created_at->format('d M, Y')
                    : '-';
            })
            ->addColumn('actions', function ($invoice) {
                $view = '<a class="dropdown-item" href="' . route('invoices.show', $invoice->id) . '">
                            <i class="fa fa-file-invoice"></i> View
                        </a>';

                $edit = '';
                $delete = '';
                $print = '';
                $review = '';
                $approve = '';

                if (auth()->user()->can('edit invoices') && $invoice->status === 'approved') {
                    $edit = '<a class="dropdown-item" href="' . route('invoices.edit', $invoice->id) . '">
                                <i class="fa fa-pencil"></i> Edit
                            </a>';
                }

                if (auth()->user()->can('review invoices') && $invoice->status === 'pending_review') {
                    $review = '<a class="dropdown-item" href="' . route('invoices.show', $invoice->id) . '">'
                        . '<i class="fa fa-check"></i> Review</a>';
                }

                if (auth()->user()->can('approve invoices') && $invoice->status === 'reviewed') {
                    $approve = '<a class="dropdown-item" href="' . route('invoices.show', $invoice->id) . '">'
                        . '<i class="fa fa-user-check"></i> Approve and enroll</a>';
                }

                if (auth()->user()->can('download invoices') && $invoice->status === 'approved') {
                    $print = '<a class="dropdown-item" href="' . url('/invoice-pdf', $invoice->id) . '">
                        <i class="si si-printer me-1"></i> Print Invoice
                    </a>';
                }

                if (auth()->user()->can('delete invoices')) {
                    $delete = '<form method="POST" action="' . route('invoices.destroy', $invoice->id) . '" style="display:inline;">
                                    ' . csrf_field() . method_field('DELETE') . '
                                    <button type="submit" class="dropdown-item delete-confirm">
                                        <i class="fa fa-trash"></i> Delete
                                    </button>
                                </form>';
                }

                return '
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown"><i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions</button>
                        <div class="dropdown-menu dropdown-menu-end">
                            ' . $view . $review . $approve . $edit . $delete . $print .'
                        </div>
                    </div>
                ';
            })
            ->rawColumns(['actions','total', 'paid', 'student_name', 'balance'])
            ->make(true);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request, $id = null)
    {
        if ($id === null) {
            $id = $request->validate(['student' => 'required|uuid|exists:students,id'])['student'];
        }

        $course = Course::all();
        $classrooms = Classroom::all();
        $fleets = Fleet::all();
        $paymentMethods = PaymentMethod::orderBy('name')->get();
        $defaultPaymentMethodId = optional(
            $paymentMethods->firstWhere('name', 'Cash') ?? $paymentMethods->first()
        )->getKey();
        $student = Student::findOrFail($id);

        return view('invoices.addinvoice', compact(
            'course',
            'student',
            'fleets',
            'classrooms',
            'paymentMethods',
            'defaultPaymentMethodId'
        ));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $cashPaymentMethodId = PaymentMethod::where('name', 'Cash')->value('id');
        $nonCashInitialPayment = (float) $request->input('paid_amount', 0) > 0
            && (string) $request->input('payment_method') !== (string) $cashPaymentMethodId;

        $validated = $request->validate([
            'student' => ['required', 'uuid', 'exists:students,id'],
            'course' => ['required', 'exists:courses,name'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['required', 'numeric', 'min:0'],
            'payment_method' => [
                Rule::requiredIf(fn () => (float) $request->input('paid_amount', 0) > 0),
                'nullable',
                Rule::exists('payment_methods', 'id'),
            ],
            'transaction_number' => [
                Rule::requiredIf($nonCashInitialPayment),
                'nullable',
                'string',
                'max:255',
            ],
            'payment_proof' => [
                Rule::requiredIf($nonCashInitialPayment),
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ], [
            'student.required' => 'Please choose a Student!',
            'course.required' => 'Please choose a Course',
            'transaction_number.required' => 'Transaction/reference number required for non-cash payments.',
            'payment_proof.required' => 'Payment proof required.',
        ]);

        $discount = (float) ($validated['discount'] ?? 0);
        $paymentMethod = isset($validated['payment_method'])
            ? PaymentMethod::findOrFail($validated['payment_method'])
            : null;
        $invoiceTotal = havenUtils::invoiceDiscountedPrice($validated['course'], $discount);
        if ((float) $validated['paid_amount'] > max(0, (float) $invoiceTotal)) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Amount paid cannot exceed course fees after discount.',
            ]);
        }

        $courseId = havenUtils::courseID($validated['course']);
        $coursePrice = havenUtils::coursePrice($validated['course']);
        $transactionNumber = $validated['transaction_number'] ?? null;
        $paymentProofFilename = null;
        $isSuperAdmin = Auth::user()->hasRole('superAdmin');
        $uploadedPaymentProofPath = null;
        if ($request->hasFile('payment_proof')) {
            $paymentProofFilename = Str::uuid() . '.' . $request->file('payment_proof')->extension();
            $paymentProofDirectory = public_path('media/paymentProof');
            if (!File::isDirectory($paymentProofDirectory)
                && !File::makeDirectory($paymentProofDirectory, 0755, true)) {
                throw new \RuntimeException('Unable to create the payment proof directory.');
            }

            $request->file('payment_proof')->move($paymentProofDirectory, $paymentProofFilename);
            $uploadedPaymentProofPath = $paymentProofDirectory . DIRECTORY_SEPARATOR . $paymentProofFilename;
        }

        try {
            $invoice = DB::transaction(function () use (
                $validated,
                $discount,
                $paymentMethod,
                $transactionNumber,
                $invoiceTotal,
                $courseId,
                $coursePrice,
                $paymentProofFilename,
                $isSuperAdmin
            ) {
                $student = Student::whereKey($validated['student'])->lockForUpdate()->firstOrFail();
                if (Invoice::where('student_id', $student->getKey())->exists()) {
                    throw ValidationException::withMessages([
                        'student' => 'Student already has an invoice and cannot be enrolled again.',
                    ]);
                }

                $invoice = new Invoice();
                $invoice->invoice_number = havenUtils::generateInvoiceNumber();
                $invoice->student_id = $student->getKey();
                $invoice->user_id = Auth::id();
                $invoice->course_id = $courseId;
                $invoice->course_price = $coursePrice;
                $invoice->invoice_total = $invoiceTotal;
                $invoice->invoice_discount = $discount;
                $invoice->invoice_amount_paid = 0;
                $invoice->invoice_balance = $invoiceTotal;
                $invoice->invoice_payment_due_date = $validated['invoice_due_date'] ?? date('Y-m-d', strtotime('+15 days'));
                $invoice->invoice_payment_method = $paymentMethod ? $paymentMethod->name : 'Cash';
                $invoice->invoice_terms = '';
                $invoice->date_created = $validated['date_created'] ?? date('Y/m/d');
                $invoice->status = $isSuperAdmin ? 'reviewed' : 'pending_review';
                if ($isSuperAdmin) {
                    $invoice->reviewed_by_user_id = Auth::id();
                    $invoice->reviewed_at = now();
                }
                $invoice->save();

                if ((float) $validated['paid_amount'] > 0) {
                    $payment = new Payment();
                    $payment->invoice_id = $invoice->getKey();
                    $payment->student_id = $student->getKey();
                    $payment->amount_paid = $validated['paid_amount'];
                    $payment->payment_method_id = $paymentMethod->getKey();
                    $payment->transaction_id = $transactionNumber;
                    $payment->payment_proof = $paymentProofFilename;
                    $payment->entered_by = Auth::user()->name;
                    $payment->recorded_by_user_id = Auth::id();
                    $payment->status = $isSuperAdmin ? 'reviewed' : 'reviewing';
                    $payment->save();
                }

                return $invoice;
            });
        } catch (Throwable $exception) {
            if ($uploadedPaymentProofPath && File::exists($uploadedPaymentProofPath)
                && !File::delete($uploadedPaymentProofPath)) {
                Log::error('Invoice creation rolled back but its payment proof could not be removed.', [
                    'path' => $uploadedPaymentProofPath,
                ]);
            }

            throw $exception;
        }

        if ($isSuperAdmin) {
            return $this->approve($request, $invoice);
        }

        app(InvoiceWorkflowNotificationService::class)->notifyReviewers($invoice);

        $submissionMessage = (float) $validated['paid_amount'] > 0
            ? 'Invoice and initial payment submitted for review. The student will be enrolled after approval.'
            : 'Invoice submitted for review. The student will be enrolled after approval.';
        Alert::toast($submissionMessage, 'success');

        return redirect()->route('invoices.show', $invoice);
    }

    public function review(Request $request, Invoice $invoice)
    {
        DB::transaction(function () use ($invoice) {
            $lockedInvoice = Invoice::whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($lockedInvoice->status === 'pending_review', 422, 'Only invoices awaiting review can be reviewed.');

            $lockedInvoice->status = 'reviewed';
            $lockedInvoice->reviewed_by_user_id = Auth::id();
            $lockedInvoice->reviewed_at = now();
            $lockedInvoice->save();

            Payment::where('invoice_id', $lockedInvoice->getKey())
                ->update(['status' => 'reviewed', 'updated_at' => now()]);
        });

        $invoice->refresh();
        app(InvoiceWorkflowNotificationService::class)->notifyApprovers($invoice);
        $creatorNotifications = app(WorkflowCreatorNotificationService::class);
        $creatorNotifications->notifyInvoiceCreator($invoice, InvoiceCreatorStatusNotification::REVIEWED);
        foreach (Payment::where('invoice_id', $invoice->getKey())->get() as $payment) {
            $creatorNotifications->notifyPaymentCreator($payment, PaymentCreatorStatusNotification::REVIEWED);
        }

        $hasInitialPayment = Payment::where('invoice_id', $invoice->getKey())
            ->where('amount_paid', '>', 0)
            ->exists();
        $reviewMessage = $hasInitialPayment
            ? 'Invoice and initial payment reviewed and ready for approval.'
            : 'Invoice reviewed and ready for approval.';

        Alert::toast($reviewMessage, 'success');

        return redirect()->route('invoices.show', $invoice);
    }

    public function approve(Request $request, Invoice $invoice)
    {
        $firstEnrollment = DB::transaction(function () use ($invoice) {
            $lockedInvoice = Invoice::whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($lockedInvoice->status === 'reviewed', 422, 'Only reviewed invoices can be approved.');

            $student = Student::whereKey($lockedInvoice->student_id)->lockForUpdate()->firstOrFail();
            $firstEnrollment = $student->student_number === null;
            $student->course_id = $lockedInvoice->course_id;
            $student->student_number = app(StudentNumber::class)->assign(
                $student->getKey(),
                $lockedInvoice->created_at
            );
            $student->save();

            $payments = Payment::where('invoice_id', $lockedInvoice->getKey())
                ->lockForUpdate()
                ->get();

            if ($payments->isEmpty() && (float) $lockedInvoice->invoice_amount_paid > 0) {
                $payment = new Payment();
                $payment->invoice_id = $lockedInvoice->getKey();
                $payment->amount_paid = $lockedInvoice->invoice_amount_paid;
                $payment->payment_method_id = 1;
                $payment->student_id = $student->getKey();
                $payment->entered_by = Auth::user()->name;
                $payment->recorded_by_user_id = Auth::id();
                $payment->status = 'approved';
                $payment->save();
            } else {
                foreach ($payments as $payment) {
                    if (in_array($payment->status, ['reviewing', 'reviewed'], true)) {
                        $payment->status = 'approved';
                        $payment->save();
                    }
                }
            }

            $lockedInvoice->invoice_amount_paid = Payment::where('invoice_id', $lockedInvoice->getKey())
                ->where('status', 'approved')
                ->sum('amount_paid');
            $lockedInvoice->invoice_balance = max(
                0,
                (float) $lockedInvoice->invoice_total - (float) $lockedInvoice->invoice_amount_paid
            );
            $lockedInvoice->status = 'approved';
            $lockedInvoice->approved_by_user_id = Auth::id();
            $lockedInvoice->approved_at = now();
            $lockedInvoice->save();

            return $firstEnrollment;
        });

        $invoice->refresh();
        $creatorNotifications = app(WorkflowCreatorNotificationService::class);
        $creatorNotifications->notifyInvoiceCreator($invoice, InvoiceCreatorStatusNotification::APPROVED);
        foreach (Payment::where('invoice_id', $invoice->getKey())->where('status', 'approved')->get() as $payment) {
            $creatorNotifications->notifyPaymentCreator($payment, PaymentCreatorStatusNotification::APPROVED);
        }

        $student = Student::with('User')->findOrFail($invoice->student_id);
        $setupFailures = $firstEnrollment ? app(StudentAccountSetupDelivery::class)->send($student) : [];
        $sms = new NotificationController();

        try {
            $admin = Administrator::with('user')->find($student->added_by);
            if ($admin && $admin->user) {
                $admin->user->notify(new StudentEnrolled($student, Auth::user()->name));
            }

            if ($student->user && method_exists($student->user, 'notify')) {
                $student->user->notify(new StudentEnrollment($student));
            }

            if ($invoice->invoice_amount_paid > 0) {
                $sms->balanceSMS($student->id, 'Payment');
            }
            $sms->balanceSMS($student->id, 'enrollment');
        } catch (Throwable $exception) {
            Log::error("Enrollment notification error for student {$student->id}: " . $exception->getMessage());
        }

        $approvalMessage = $invoice->invoice_amount_paid > 0
            ? $student->fname . ' successfully enrolled and the initial payment was approved.'
            : $student->fname . ' successfully enrolled.';
        Alert::toast($approvalMessage, 'success');
        if ($setupFailures) {
            Alert::toast(
                'Enrollment completed, but student login setup could not be sent by ' . implode(' and ', $setupFailures)
                    . '. Check delivery settings and confirm the student received a link.',
                'warning'
            );
        }

        return redirect()->route('invoices.show', $invoice);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $setting= Setting::with('District')->find(1);
        $invoice = Invoice::with('User', 'Course', 'Student')->findOrFail($id);
        $payments = Payment::with('PaymentMethod')
            ->where('student_id', $invoice->student_id)
            ->latest()
            ->get();

        return view('invoices.viewinvoice', compact('invoice', 'setting', 'payments'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $courses = Course::all();
        $classrooms = Classroom::all();
        $fleets = Fleet::all();
        $invoice = Invoice::with(['user', 'course', 'student'])->findOrFail($id);
        abort_unless($invoice->status === 'approved', 422, 'Only approved invoices can be edited.');

        return view('invoices.editinvoice', compact('invoice', 'courses', 'fleets', 'classrooms'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateInvoiceRequest $request, Invoice $invoice)
    {
        if (!$invoice->exists) {
            $id = $request->input('invoice_id', $request->input('id'));
            $invoice = $id
                ? Invoice::findOrFail($id)
                : Invoice::where('invoice_number', $request->input('invoice_number'))->firstOrFail();
        }
        abort_unless($invoice->status === 'approved', 422, 'Only approved invoices can be edited.');
        $request->merge(['invoice_id' => $invoice->id]);

        // Validation messages
        $messages = [
            'student.required' => 'Please choose a student!',
            'student.exists'   => 'The selected student does not exist.',
            'course.required'  => 'Please choose a course!',
            'discount.numeric' => 'The discount must be a numeric value.',
            'discount.min'     => 'The discount must be at least zero.',
            'classroom.exists' => 'The selected classroom does not exist.',
        ];

        // Validate the request
        $this->validate($request, [
            'student'   => 'required|exists:students,id',
            'course'    => 'required',
            'discount'  => 'numeric|min:0',
            'classroom' => 'nullable|exists:classrooms,id', // Optional but must exist in classrooms table
        ], $messages);

        // Get all request data
        $post = $request->all();

        // Handle discount with a default value of 0 if not set
        $discount = isset($post['discount']) ? (float)$post['discount'] : 0;

        // Set invoice creation date and due date
        $date_created = $post['date_created'] ?? date('Y/m/d');
        $invoice_due_date = $post['invoice_due_date'] ?? date('Y-m-d', strtotime('+10 days'));

        // Financial calculations
        $invoice_total = havenUtils::invoiceDiscountedPrice($post['course'], $discount);
        $courseId = havenUtils::courseID($post['course']);
        $coursePrice = havenUtils::coursePrice($post['course']);
        $invoice_balance = havenUtils::invoiceBalance($post['paid_amount'], $invoice_total);

        // Update the invoice
        $invoice->invoice_number = $post['invoice_number'];
        $invoice->student_id = $post['student'];
        $invoice->course_id = $courseId;
        $invoice->course_price = $coursePrice;
        $invoice->invoice_total = $invoice_total;
        $invoice->invoice_discount = $discount;
        $invoice->invoice_amount_paid = $post['paid_amount'];
        $invoice->invoice_balance = $invoice_balance;
        $invoice->invoice_payment_method = $post['payment_method'];
        $invoice->invoice_payment_due_date = $invoice_due_date;
        $invoice->invoice_terms = '';
        $invoice->date_created = $date_created;

        // Save the updated invoice
        $invoice->save();

        // Update the student's course
        $student = Student::findOrFail($post['student']);
        $student->classroom_id = $post['classroom'] ?? null; // Assign classroom
        $student->course_id = $courseId;
        $student->save();

        Alert::toast('Invoice updated successfully, including classroom!', 'success');
        // Return success response
        return redirect()->route('students.show', ['student' => $student->id]);

    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(Invoice $invoice)
    {
        DB::transaction(function () use ($invoice) {
            $student_id = $invoice->student_id;
            $student = Student::whereKey($student_id)->lockForUpdate()->firstOrFail();
            Payment::where('student_id', $student_id)->delete();
            $student->course_id = Null;
            $student->fleet_id = Null;
            $invoice->delete();
            $student->save();
        });
        Alert::toast('Invoice deleted, student unenrolled!', 'success');
        return back();
    }

    public function invoicePDF($id)
    {
        $invoice = Invoice::with('User', 'Course', 'Student')->findOrFail($id);
        abort_unless($invoice->status === 'approved', 422, 'Only approved invoices can be printed.');

        $setting= Setting::with('District')->find(1);
        $date = date('j F, Y');
        $setting = Setting::find(1);

        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143/'.$id);

        $pdf = PDF::loadView('pdf_templates.invoice_template', compact('setting', 'invoice', 'date', 'setting', 'qrCode'));
        return $pdf->download('Daron Driving School-'.$invoice->student->fname.' '.$invoice->student->sname.' Cash Receipt.pdf');
    }

    public function search(Request $request){

        $query = Invoice::with('Student')
            ->where('invoice_number', 'like', '%' . request('search') . '%')
            ->orWhere('date_created', 'like', '%' . request('search') . '%')
            ->orwhereHas('Student', function($q){
                $q->where('fname','like', '%' . request('search') . '%')
            ->orwhere('mname','like', '%' . request('search') . '%')
            ->orwhere('sname','like', '%' . request('search') . '%');});

        if ($request->has(['field', 'sortOrder']) && $request->field != null) {
            $query->orderBy(request('field'), request('sortOrder'));
        }

        $invoices = $query->paginate(10);

        return view('invoices.invoices', compact('invoices'));
    }

    public function unauthenticatedQrScan($id){
        $student = havenUtils::docsQrCode($id);
        return view('qrCodeGuest', compact('student'));
    }

    public function unauthenticatedInvoiceScan($id){
        $student = havenUtils::invoiceQrCode($id);
        return view('qrCodeGuest', compact('student'));
    }
}
