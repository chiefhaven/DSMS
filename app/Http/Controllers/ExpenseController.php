<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Http\Requests\StoreexpenseRequest;
use App\Http\Requests\UpdateexpenseRequest;
use App\Models\Administrator;
use App\Models\expensePayment;
use App\Models\ExpenseType;
use App\Models\ExpenseTypeOption;
use App\Models\MaltisLessonRecord;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Notifications\ExpenseApproved;
use App\Notifications\ExpenseCreated;
use App\Notifications\ExpensePaymentMade;
use App\Notifications\StudentAddedToExamList;
use Auth;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;
use PDF;
use DB;
use Illuminate\Support\Facades\Log;
use RealRashid\SweetAlert\Facades\Alert;
use Illuminate\Database\Eloquent\ModelNotFoundException;


class ExpenseController extends Controller
{
    protected $setting;

    public function __construct()
    {
        $this->middleware(['permission:access management'])->except([
            'index', 'fetchExpenses', 'show', 'showPage', 'create', 'store', 'edit', 'update',
            'destroy', 'reviewExpense', 'reviewExpenseData', 'removeStudent', 'checkStudent',
            'approveList', 'download', 'expensePaymentReport', 'autocompletestudentSearch',
            'downloadExpensePaymentReceipt', 'expensePaymentReportSummary',
        ]);
        $this->middleware('permission:view expenses')->only(['index', 'fetchExpenses', 'show', 'showPage']);
        $this->middleware('permission:create expenses')->only(['create', 'store']);
        $this->middleware('permission:edit expenses')->only(['edit', 'update']);
        $this->middleware('permission:delete expenses')->only('destroy');
        $this->middleware('permission:review expenses')->only('reviewExpense');
        $this->middleware('permission:view expenses|edit expenses|review expenses')->only('reviewExpenseData');
        $this->middleware('permission:edit expenses|review expenses')->only('removeStudent');
        $this->middleware('permission:create expenses|edit expenses')->only('checkStudent');
        $this->middleware('permission:approve expenses')->only('approveList');
        $this->middleware('permission:download expense letters')->only('download');
        $this->middleware('permission:report expenses')->only('expensePaymentReport');
        $this->middleware('permission:report expense payments')->only('expensePaymentReportSummary');
        $this->setting = Setting::find(1);
    }/**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return view('expenses.expenses');
    }

    public function fetchExpenses(Request $request): JsonResponse
    {
        // Capture the search keyword from the request if provided
        $search = $request->input('search.value'); // This is the global search input

        $expenses = Expense::readableBy(Auth::user())
            ->with('Students')
            ->orderBy('created_at', 'DESC');

        if ($search) {
            $expenses = Expense::readableBy(Auth::user())
            ->with('students')
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('group', 'like', "%$search%")
                    ->orWhereHas('students', function ($s) use ($search) {
                        $s->where('fname', 'like', "%$search%")
                            ->orWhere('mname', 'like', "%$search%")
                            ->orWhere('sname', 'like', "%$search%");
                    });
                });
            })
            ->orderByDesc('created_at');

        }

        return DataTables::of($expenses)
            ->filter(function () {
                // Search already applied above
            })
            ->addColumn('group', function ($expense) {
                return Carbon::createFromFormat('d/m/Y', $expense->group)->format('j F, Y');
            })
            ->addColumn('students', function ($expense) {
                return '<div class="text-center">'.
                            $expense->students->count().
                        '</div>';
            })
            ->addColumn('status', function ($expense) {
                if ($expense->approved == '1') {
                    return '<div class="text-center p-1 text-success">
                                <i class="fa fa-check" aria-hidden="true"></i> Approved
                            </div>';
                } else {
                    return '<div class="text-center p-1 text-danger">
                                <i class="fa fa-times" aria-hidden="true"></i> Unapproved
                            </div>';
                }
            })
            ->addColumn('type', function ($expense) {
                return $expense->group_type ? ExpenseType::find($expense->group_type)?->name : '-';
            })
            ->addColumn('description', function ($expense) {
                return $expense->description;
            })
            ->addColumn('posted_by', function ($expense) {
                return $expense->administrator->fname .' '. $expense->administrator->sname;
            })
            ->addColumn('amount', function ($expense) {
                return '<div class="text-end">
                            <strong>K' . number_format($expense->amount, 2) . '</strong>
                        </div>';
            })
            ->addColumn('approved_by', function ($expense) {
                return Administrator::find($expense->approved_by)?->fname .' '. Administrator::find($expense->approved_by)?->sname ?? '-';
            })
            ->addColumn('date_approved', function ($expense) {
                return $expense->date_approved ? $expense->date_approved->format('j F, Y') : '-';
            })
            ->addColumn('last_edited', function ($expense) {
                if ($expense->edited_by && $expense->edited_by == Auth::user()->administrator_id) {
                    $editedBy = 'You';
                } else {
                    $admin = Administrator::find($expense->edited_by);
                    $editedBy = $admin ? $admin->fname . ' ' . $admin->sname : 'Unknown';
                }

                $date = $expense->updated_at ? $expense->updated_at->format('j F, Y H:i:s') : '-';

                return <<<HTML
                    By: {$editedBy}
                    <div class="sm-text" style="font-size: 12px">
                        {$date}
                    </div>
                HTML;
            })
            ->addColumn('payment_method', function ($expense) {
                return $expense->payment_method ? $expense->payment_method : '-';
            })
            ->addColumn('actions', function ($expense) {
                $download = '';
                $paymentReport = '';
                $edit = '';
                $delete = '';
                $review = '';
                $view = '';

                if (auth()->user()->can('download expense letters')) {
                    if ($expense->group_type !== '39d3f058-4f04-11f0-aa86-52540066f921') {
                        if ($expense->approved == true) {
                            $download = '<form method="GET" action="' . url('expensedownload', $expense->id) . '">
                                            ' . csrf_field() . '
                                            <button class="dropdown-item nav-main-link btn download-confirm" type="submit">
                                                <i class="fa fa-download me-3"></i> RTD Letter
                                            </button>
                                         </form>';
                        } else {
                            $download = '<p class="dropdown-item text-danger">Download not available</p>';
                        }
                    } else {
                        $download = '<p class="dropdown-item text-success">Go to student profile for TRN reference</p>';
                    }
                }

                if ($expense->approved == true && auth()->user()->can('report expenses')) {
                    $paymentReport = '<form method="GET" action="' . url('expense-payment-report', $expense->id) . '">
                                        ' . csrf_field() . '
                                        <button class="dropdown-item nav-main-link btn download-confirm" type="submit">
                                            <i class="fa fa-download me-3"></i> Payment report
                                        </button>
                                     </form>';
                }

                if (auth()->user()->can('view expenses')) {
                    $view = '<a class="dropdown-item nav-main-link btn" href="' . route('expenses.show', $expense->id) . '">
                                    <i class="fa fa-eye me-3"></i> View
                                </a>';
                }

                if ($expense->approved != true && auth()->user()->can('edit expenses')) {
                    $edit = '<a class="dropdown-item nav-main-link btn" href="' . route('expenses.edit', $expense->id) . '">
                                    <i class="fa fa-pencil me-3"></i> Edit
                                </a>';
                }

                if (auth()->user()->can('review expenses')) {
                    $review = '<a class="dropdown-item nav-main-link btn" href="' . url('/review-expense', $expense->id) . '">
                                        <i class="fa fa-magnifying-glass me-3"></i> Review
                                    </a>';
                }

                if (auth()->user()->can('delete expenses') && $expense->approved == false) {
                    $delete = '<form method="POST" action="' . route('expenses.destroy', $expense->id) . '" style="display:inline;">
                                        ' . csrf_field() . method_field('DELETE') . '
                                        <button type="submit" class="btn dropdown-item nav-main-link delete-confirm">
                                            <i class="fa fa-trash me-3"></i> Delete
                                        </button>
                                   </form>';
                }

                if ($download === '' && $paymentReport === '' && $view === '' && $review === '' && $edit === '' && $delete === '') {
                    return '';
                }

                // Combine and return the full dropdown
                return '
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown"><i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions</button>
                        <div class="dropdown-menu dropdown-menu-end">
                            ' . $download . $paymentReport . $view . $review . $edit . $delete .  '
                        </div>
                    </div>
                ';
            })
            ->rawColumns(['actions', 'last_edited', 'status', 'amount', 'students']) // allow HTML in 'actions'
            ->make(true);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('expenses.addexpense');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StoreexpenseRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreexpenseRequest $request)
    {
        try {
            $messages = [
                'expenseGroupName.required' => 'Expense Group Name is required',
                'students.required' => 'Please select at least one student',
                'students.array' => 'Invalid student data format',
                'students.min' => 'Please select at least one student',
            ];

            $this->validate($request, [
                'expenseGroupName'  => 'required',
                'students'          => 'required|array|min:1',
                'students.*.studentId' => 'required|string|exists:students,id',
                'students.*.expenseTypesOption' => 'required|string|exists:expense_type_options,id',
            ], $messages);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation error.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            \Log::error('Validation failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Validation error.',
                'error' => $e->getMessage()
            ], 422);
        }

        try {
            $post = $request->all();
            $students = $post['students'];

            foreach ($students as $data) {
                $studentId = (string) $data['studentId'];
                $optionId = (string) $data['expenseTypesOption'];
                $option = ExpenseTypeOption::findOrFail($optionId);
                if ($option->requires_maltis
                    && ! $this->hasApprovedMaltisRecord($studentId, $optionId)) {
                    $optionName = $option->name ?: 'selected option';
                    $student = Student::findOrFail($studentId);
                    $fullName = trim(implode(' ', array_filter(
                        [$student->fname, $student->mname, $student->sname],
                        function ($part) {
                            return $part !== null && trim($part) !== '';
                        }
                    )));

                    return response()->json([
                        'message' => "{$optionName} MaLTIS lessons for {$fullName} have not been entered. The student cannot be added to this expense; please contact an administrator.",
                    ], 422);
                }
            }

            $user = Auth::user();
            $admin = Administrator::findOrFail($user->administrator_id);
        } catch (\Exception $e) {
            \Log::error('User or admin lookup failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'User authentication or administrator record failed.',
                'error' => $e->getMessage()
            ], 500);
        }

        try {
            $expense = new Expense();
            $expense->group = $post['expenseGroupName'];
            $expense->group_type = $post['expenseGroupType'] ?? null;
            $expense->description = $post['expenseDescription'] ?? null;
            $expense->amount = 0;
            $expense->added_by = $user->administrator_id;
            $expense->save();
        } catch (\Exception $e) {
            \Log::error('Expense creation failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to create expense record.',
                'error' => $e->getMessage()
            ], 500);
        }

        try {
            foreach ($students as $data) {
                $student = Student::findOrFail($data['studentId']);
                $student->expenses()->syncWithoutDetaching([
                    $expense->id => [
                        'expense_type' => $data['expenseTypesOption'],
                        'repeat'       => $data['expenses'][0]['pivot']['repeat'] ?? 0,
                        'amount'       => $data['expenseTypesOptionAmount'] ?? 0,
                        'balance'      => $data['expenseTypesOptionAmount'] ?? 0,
                    ]
                ]);
            }
        } catch (\Exception $e) {
            \Log::error('Attaching students to expense failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to link students to expense.',
                'error' => $e->getMessage()
            ], 500);
        }

        try {
            $superAdmins = User::role('superAdmin')->get();
            foreach ($superAdmins as $superAdmin) {
                $superAdmin->notify(new ExpenseCreated($expense, $admin->fname));
            }
        } catch (\Exception $e) {
            \Log::error('Notification to super admins failed: ' . $e->getMessage());
            // Continue even if notification fails
        }

        return response()->json(['message' => 'Expense added successfully'], 200);
    }


    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Expense  $expense
     * @return \Illuminate\Http\Response
     */
    public function show(expense $expense)
    {
        //
    }

    public function showPage(Expense $expense)
    {
        $expense = Expense::readableBy(Auth::user())->findOrFail($expense->id);
        return view('expenses.viewExpense', compact('expense'));
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Expense  $expense
     * @return \Illuminate\Http\Response
     */
    public function reviewExpense(expense $expense)
    {
        $expense = Expense::readableBy(Auth::user())->findOrFail($expense->id);
        return view('expenses.reviewExpense', compact('expense'));
    }

    public function reviewExpenseData(expense $expense)
    {
        $expense = Expense::readableBy(Auth::user())->findOrFail($expense->id);
        // Fetch students linked to the given expense ID
        $expenseId = $expense->id;

        $students = Student::with(['Invoice', 'Attendance', 'Course', 'Fleet'])
            ->whereHas('expenses', function ($query) use ($expenseId) {
                $query->where('expense_id', $expenseId);
            })
            ->with(['expenses' => function ($query) use ($expenseId) {
                $query->where('expense_id', $expenseId);
            }])
            ->get();

        // Extract all unique `payment_entered_by` IDs from the pivots
        $enteredByIds = $students
            ->flatMap(function ($student) {
                return $student->expenses->pluck('pivot.payment_entered_by');
            })
            ->filter()
            ->unique();

        // Load the User + Administrator data for those IDs
        $enteredByAdmins = \App\Models\User::with('administrator')
            ->whereIn('id', $enteredByIds)
            ->get()
            ->keyBy('id');

        //Return response
        return response()->json([
            'students' => $students,
            'enteredByAdmins' => $enteredByAdmins
        ], 200);

    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Expense  $expense
     * @return \Illuminate\Http\Response
     */
    public function edit(expense $expense)
    {
        $expense = Expense::readableBy(Auth::user())->with('Students')->findOrFail($expense->id);

        if($expense->approved == true){
            Alert::toast('You cannot edit an approved expense', 'error');
            return redirect()->route('expenses.index');
        };

        return view('expenses.editExpense', compact('expense'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdateexpenseRequest  $request
     * @param  \App\Models\Expense  $expense
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateexpenseRequest $request, Expense $expense)
    {
        if (!$expense->exists) {
            $expense = Expense::readableBy(Auth::user())->findOrFail($request->input('expenseId'));
        }
        $expense = Expense::readableBy(Auth::user())->findOrFail($expense->id);
        $request->merge(['expenseId' => $expense->id]);

        $messages = [
            'expenseGroupName.required' => 'Expense Group Name is required',
            'expenseAmount.required'   => 'Expense amount is required',
            'students.required' => 'Please select at least one student',
            'students.array' => 'Invalid student data format',
            'students.min' => 'Please select at least one student',
        ];

        try {
            $this->validate($request, [
                'expenseGroupName'  => 'required',
                'students'          => 'required|array|min:1'
            ], $messages);

            if($expense->approved == true){
                return redirect()->back()->withErrors(['error' => 'You cannot edit an approved expense']);
            }

            DB::beginTransaction();

            $expense = Expense::readableBy(Auth::user())->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ($expense->approved) {
                DB::rollBack();
                return redirect()->back()->withErrors(['error' => 'You cannot edit an approved expense']);
            }

            $post = $request->all();
            $students = $post['students'];

            // Update expense info
            $expense->group = $post['expenseGroupName'];
            $expense->group_type = $post['expenseGroupType'] ?? null;
            $expense->description = $post['expenseDescription'] ?? null;
            $expense->amount = 0;
            $expense->edited_by = Auth::user()->administrator_id;
            $expense->save();

            // Prepare pivot data for sync
            $syncData = [];

            foreach ($students as $data) {
                $fullName = trim($data['fname'] . ' ' . $data['mname'] . ' ' . $data['sname']);
                $student = havenUtils::student($fullName);

                if (!$student || !isset($data['expenses'][0]['pivot'])) {
                    continue;
                }

                $pivot = $data['expenses'][0]['pivot'];

                $repeat = $pivot['repeat'] ?? 0;

                $repeat = $pivot['repeat'] ?? 0;
                $amount = $pivot['amount'] ?? 0;
                $balance = $amount;

                if ($repeat == 1) {
                    $amount = 0;
                    $balance = 0;
                }

                $syncData[$student->id] = [
                    'expense_type' => $pivot['expense_type'] ?? null,
                    'repeat'       => $repeat,
                    'amount'       => $amount,
                    'paid'         => $pivot['paid'] ?? 0,
                    'balance'      => $balance,
                ];
            }

            // Sync students with pivot data
            $expense->students()->sync($syncData);

            DB::commit();

            return response()->json(['message' => 'Expense updated successfully'], 200);

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Expense update failed: ' . $e->getMessage());

            return response()->json([
                'error' => 'An error occurred while updating the expense. Please try again later.',
            ], 500);
        }
    }


    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Expense  $expense
     * @return \Illuminate\Http\Response
     */
    public function destroy(expense $expense)
    {
        DB::transaction(function () use ($expense) {
            $expense = Expense::readableBy(Auth::user())->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            abort_if($expense->approved, 409, 'An approved expense cannot be deleted.');
            $expense->delete();
        });
        Alert::toast('Expense deleted', 'success');
        return redirect()->route('expenses.index');
    }

    public function removeStudent(StoreexpenseRequest $request)
    {
        $request->validate([
            'student' => 'required',
            'expenseId' => 'required',
        ]);
        $post = $request->all();

        DB::transaction(function () use ($request) {
            $expense = Expense::readableBy(Auth::user())->whereKey($request->input('expenseId'))->lockForUpdate()->firstOrFail();
            abort_if($expense->approved, 409, 'Students cannot be removed from an approved expense.');
            DB::table('expense_student')->where('student_id', $request['student'])->where('expense_id', $expense->id)->delete();
        });

        return response()->json([$post], 200);
    }

    public function checkStudent(StoreexpenseRequest $request)
    {
        $request->validate([
            'student' => 'required',
            'expenseTypesOption' => 'required',
        ]);

        $student = Student::with('attendance')->find($request->student);

        if (!$student?->invoice) {
            return response()->json([
                'feedback' => 'error',
                'message' => 'Student not found or not enrolled yet.'
            ], 200);
        }

        $option = ExpenseTypeOption::find($request->expenseTypesOption);

        $expenseType = $option ? ExpenseType::find($option->expense_type_id) : null;

        if (!$option || !$expenseType) {
            return response()->json([
                'feedback' => 'error',
                'message' => 'Invalid expense type option selected.'
            ], 200);
        }

        if ($option->requires_maltis
            && ! $this->hasApprovedMaltisRecord((string) $student->id, (string) $option->id)) {
            $optionName = $option->name ?: 'selected option';
            $fullName = trim(implode(' ', array_filter(
                [$student->fname, $student->mname, $student->sname],
                function ($part) {
                    return $part !== null && trim($part) !== '';
                }
            )));

            return response()->json([
                'feedback' => 'error',
                'message' => "{$optionName} MaLTIS lessons not entered for {$fullName}, cannot be added to this expense."
            ], 200);
        }

        if (!$this->isTrnExpenseType($expenseType) && !$this->studentHasVerifiedTrn($student)) {
            return response()->json([
                'feedback' => 'error',
                'message' => "A verified TRN is required to add this student to {$expenseType->name} expenses."
            ], 200);
        }

        $allowedClasses = $expenseType->licenceClasses->pluck('class')->implode(', ');
        $studentClass = $student->course->licenceClass->class ?? 'N/A';

        if (!$expenseType->licenceClasses->pluck('id')->contains($student->course->licence_class_id)) {
            return response()->json([
                'feedback' => 'error',
                'message' => "Student cannot be added to this expense type. Allowed licence classes: $allowedClasses, student is registerer for $studentClass"
            ], 200);
        }

        $optionName = $option->name;
        $fullName = trim($student->fname . ' ' . ($student->mname ?? '') . ' ' . $student->sname);

        //Check if student already has that option
        $existingExpenses = DB::table('expense_student')
            ->where('student_id', $student->id)
            ->where('expense_type', $option->id)
            ->get();

        if ($existingExpenses->count() > 0) {
            $expenseIds = $existingExpenses->pluck('expense_id')->toArray();
            $expenses = Expense::whereIn('id', $expenseIds)->get();
            $groupDates = $expenses->pluck('group')->filter()->unique()->toArray();
            $groupDateString = !empty($groupDates) ? implode(', ', $groupDates) : 'Unknown date';

            return response()->json([
                'feedback' => 'alreadyExists',
                'message' => "{$fullName} was already selected for {$optionName} expenses dated {$groupDateString}. Do you want to continue adding to another list?"
            ], 200);
        }

        // Calculate student's paid percentage once
        if ($student->invoice && $student->invoice->invoice_total > 0) {
            $paidPercent = ($student->invoice->invoice_amount_paid / $student->invoice->invoice_total) * 100;
        } else {
            $paidPercent = 0;
        }

        // Use the option's threshold
        if ($option->fees_percent_threshhold !== null && $paidPercent < $option->fees_percent_threshhold) {
            return response()->json([
                'feedback' => 'error',
                'message' => "{$fullName} cannot be selected for {$optionName}. There is K{$student->invoice->invoice_balance} balance that must be paid."
            ], 200);
        }

        // Use the option's period threshold
        if ($option->period_threshold !== null && $option->period_threshold !== 0) {
            $dateDifferenceDays = Carbon::parse($student->invoice->created_at)->diffInDays(Carbon::now());

            if ($dateDifferenceDays <= $option->period_threshold) {

                $daysDifference = $option->period_threshold - $dateDifferenceDays;

                return response()->json([
                    'feedback' => 'error',
                    'message' => "{$fullName} cannot be selected for {$optionName}. {$daysDifference} day(s) remaining before they can be selected."
                ], 200);
            }
        }

        if ($option->attendance_threshold !== null && $option->attendance_threshold !== 0) {

            $totalLessons = $student->course ? $student->course->lessons()->sum('lesson_quantity') : 0;

            \Log::info("Total lessons for student {$student->id}: {$totalLessons}");

            $attendedSessions = $student->attendance()->count();

            $attendancePercent = $totalLessons > 0
                ? round(($attendedSessions / $totalLessons) * 100, 2)
                : 0;

            if ($attendancePercent < $option->attendance_threshold) {
                return response()->json([
                    'feedback' => 'error',
                    'message'  => "{$fullName} cannot be selected for {$optionName}. "
                                . "Attendance is at {$attendancePercent}%, which is below the "
                                . "required threshold of {$option->attendance_threshold}%."
                ]);
            }
        }

        return response()->json([
            'feedback' => 'success',
            'message' => 'Student added to list. Remember to click submit after selecting all students.'
        ], 200);

    }


    public function approveList(StoreexpenseRequest $request)
    {
        $request->validate([
            'expenseId' => 'required|exists:expenses,id',
            'approvedAmount' => 'required|numeric|min:0',
        ]);

        $user = Auth::user();
        $expense = DB::transaction(function () use ($request, $user) {
            $expense = Expense::readableBy($user)->whereKey($request->expenseId)->lockForUpdate()->firstOrFail();
            $expense->approved_by = $user->administrator_id;
            $expense->approved_amount = $request->approvedAmount;
            $expense->approved = !$expense->approved;
            $expense->date_approved = Carbon::now();
            $expense->save();
            return $expense;
        });

        $admin = Administrator::with('user')->find($expense->added_by);

        try {
            if ($admin && $admin->user) {
                $admin->user->notify(new ExpenseApproved($expense, $user->administrator->fname));
            }
        } catch (\Exception $e) {
            // Optionally log the error or handle it gracefully
            Log::error('Failed to send expense approval notification to admin: ' . $e->getMessage());
        }

        try {
            if ($expense->students && $expense->students->isNotEmpty() && $expense->approved) {
                foreach ($expense->students as $student) {
                    Log::info('Notifying student ID: ' . $student);
                    if ($student->user) {
                        $student->user->notify(new StudentAddedToExamList($student, $expense));
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error('Failed to send expense approval notification to student: ' . $e->getMessage());
        }

        return response()->json($expense, 200);
    }

    public function download(expense $expense){

        $expense = Expense::readableBy(Auth::user())->findOrFail($expense->id);
        $setting = $this->setting;
        $date = date('j F, Y');
        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143-8ytf6/'.$expense->id);

        $template = 'pdf_templates.theoryExpense';

        $expense = Expense::with(['students' => function ($query) {
            $query->orderBy('fname', 'asc');
        }])->findOrFail($expense->id);

        if($expense->group_type == '39d41003-4f04-11f0-aa86-52540066f921'){
            $template = 'pdf_templates.roadTestExpense';
        }

        $pdf = PDF::loadView($template, compact('expense', 'qrCode','setting', 'date'));
        Log::info('Generated PDF for expense ID: ' . $expense->group);
        return $pdf->download( 
            'Daron-Driving-School-' .
            str_replace('/', '', $expense->group) . '-' .
            ExpenseType::find($expense->group_type)?->name .
            '-Expense.pdf'
        );
    }

    public function expensePaymentReport(expense $expense){

        $expense = Expense::readableBy(Auth::user())->findOrFail($expense->id);
        $setting = $this->setting;
        $date = date('j F, Y');
        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/expense-payment-report/'.$expense->id);

        $template = 'pdf_templates.expensePaymentReport';

        $expense = Expense::with(['Students' => function ($query) {
            $query->orderBy('fname', 'asc');
        }])->findOrFail($expense->id);

        // Get unique payment_entered_by values
        $enteredByIds = $expense->students->pluck('pivot.payment_entered_by')->filter()->unique();

        $expenseTypeNames = ExpenseTypeOption::pluck('name', 'id')->toArray();
        $expensegroupTypeNames = ExpenseType::pluck('name', 'id')->toArray();

        // Get User -> Administrator once
        $enteredByAdmins = \App\Models\User::with('administrator')
            ->whereIn('id', $enteredByIds)
            ->get()
            ->keyBy('id');

            $pdf = PDF::loadView($template, compact(
                'expense',
                'qrCode',
                'setting',
                'date',
                'enteredByAdmins',
                'expenseTypeNames'
            ));

            $typeName = $expensegroupTypeNames[$expense->group_type] ?? 'Daron';

            return $pdf->download(
                $expense->id . ' - ' . $typeName . ' Expense Payment Report - Daron Driving School.pdf'
            );
    }

    public function autocompletestudentSearch(Request $request)
    {
        $user = $request->user();
        $expenseAccess = $user->can('create expenses') || $user->can('edit expenses');
        $bulkAccess = $user->can('create bulk attendances') || $user->can('edit bulk attendances');
        abort_unless(
            $expenseAccess || $bulkAccess
                || ($user->can('access management') && $user->can('manage operations')),
            403
        );
        $validated = $request->validate([
            'student' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['student'] ?? '');
        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }
        $searchTerms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY);

        $filterByVerifiedTrn = $expenseAccess
            && $request->boolean('expenseSelection')
            && !$this->isTrnExpenseTypeId($request->input('expenseGroupType'));

        if ($bulkAccess && !$expenseAccess) {
            abort_unless($user->can('view students'), 403);
            $query = Student::readableBy($user);
        } else {
            $query = Student::query();
        }

        $students = $query
            ->whereNotNull('course_id')
            ->where('course_id', '!=', '')
            ->where(function ($query) use ($searchTerms) {
                foreach ($searchTerms as $term) {
                    $query->where(function ($query) use ($term) {
                        $pattern = "%{$term}%";
                        $query->where('students.fname', 'LIKE', $pattern)
                            ->orWhere('students.mname', 'LIKE', $pattern)
                            ->orWhere('students.sname', 'LIKE', $pattern)
                            ->orWhere('students.trn', 'LIKE', $pattern);
                    });
                }
            })
            ->when($filterByVerifiedTrn, function ($query) {
                $query->whereNotNull('students.trn')->whereRaw("TRIM(students.trn) <> ''");
            })
            ->orderBy('students.fname')
            ->orderBy('students.mname')
            ->orderBy('students.sname')
            ->orderBy('students.id')
            ->limit(20)
            ->get(['students.id', 'students.fname', 'students.mname', 'students.sname', 'students.trn']);

        $dataModified = $students->map(function ($student) {
            return [
                'id' => $student->id,
                'name' => implode(' ', array_filter(
                    [$student->fname, $student->mname, $student->sname],
                    function ($part) {
                        return $part !== null && trim($part) !== '';
                    }
                )),
                'fname' => $student->fname,
                'mname' => $student->mname,
                'sname' => $student->sname,
                'trn' => $student->trn,
            ];
        });

        return response()->json($dataModified);
    }

    private function isTrnExpenseTypeId(?string $expenseTypeId): bool
    {
        if (strcasecmp(trim((string) $expenseTypeId), 'TRN') === 0) {
            return true;
        }

        return $this->isTrnExpenseType(
            $expenseTypeId ? ExpenseType::find($expenseTypeId) : null
        );
    }

    private function isTrnExpenseType(?ExpenseType $expenseType): bool
    {
        return $expenseType !== null && strcasecmp(trim($expenseType->name), 'TRN') === 0;
    }

    private function studentHasVerifiedTrn(Student $student): bool
    {
        return is_string($student->trn) && trim($student->trn) !== '';
    }

    private function hasApprovedMaltisRecord(string $studentId, string $optionId): bool
    {
        return MaltisLessonRecord::query()
            ->where('student_id', $studentId)
            ->where('lesson_type_option_id', $optionId)
            ->where('status', 'approved')
            ->exists();
    }


    public function makePayment(Request $request, $studentId, $expenseId)
    {
        if (!Auth::user()->can('manage finance')) {
            return response()->json([
                'message' => 'You do not have permission to make a payment.'
            ], 403);
        }

        // Validate input first
        $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'string', 'in:Cash,Bank Transfer,Mobile Money'],
        ]);

        // Make sure student exists
        $student = Student::findOrFail($studentId);

        DB::transaction(function () use ($request, $student, $expenseId) {

            // Lock expense row to prevent double payment
            $expense = $student->expenses()
                ->where('expenses.id', $expenseId)
                ->lockForUpdate()
                ->firstOrFail(); // simpler than manual null check

            // Check if expense is approved
            if (!$expense->approved) {
                abort(403, 'Expense is not approved yet.');
            }

            // Validate pivot status
            if ($expense->pivot->status == 1) {
                abort(422, 'Student has already paid for this expense.');
            }

            if ($expense->pivot->repeat == 1) {
                abort(422, 'Student is repeating and cannot pay.');
            }

            if ($request->amount != $expense->pivot->amount) {
                abort(422, 'Payment amount must exactly match the expense amount.');
            }

            // Update the pivot table safely
            $student->expenses()->updateExistingPivot($expenseId, [
                'amount' => $request->amount,
                'payment_method' => $request->payment_method,
                'status' => 1,
                'payment_entered_by' => auth()->id(),
                'paid_at' => now(),
            ]);

            $updatedExpense = $student->expenses()->where('expenses.id', $expenseId)->first();

            // Notify student (if they have a user)
            if ($student->user) {
                $student->user->notify(new ExpensePaymentMade($student, $updatedExpense));
            }
        });

        return response()->json([
            'message' => 'Payment recorded successfully.'
        ]);
    }


    /**
     * Display a list of expenses for a specific student.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $token
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function studentExpenses(Request $request, $token)
    {
        if (!Auth::user()->can('record expense payments')) {
            Alert::toast('You do not have permission to make a payment', 'error');
            return redirect()->back();
        }

        $student = Student::with('expenses')->find($token);

        // Check if the student exists
        if (!$student) {
            Alert::error('Student Not Found', 'The student record could not be found, scan another document or contact the Admin.');
            return redirect()->to('/scan-to-pay');
        }

        $expenses = $student->expenses()->orWherePivot('repeat', null)->orWherePivot('repeat', 0)->get();

        if ($expenses->isEmpty()) {
            Alert::warning('No Expenses Found', 'No expenses list is available for this student.');
            return redirect()->to('/scan-to-pay');
        }

        return view('expenses.studentExpenseList', [
            'student' => $student,
        ]);
    }

    public function expensePaymentsList(Request $request)
    {
        // Capture the search keyword from the request if provided
        $search = $request->input('search.value');

        $expensePayments = ExpensePayment::with(['paymentUser.administrator', 'student', 'expense'])
        ->where('status', 1);

        $expenseTypeOptions = ExpenseTypeOption::with('expenseType')->get();

        $optionToTypeName = $expenseTypeOptions->mapWithKeys(fn ($option) => [
            $option->id => $option?->name ?? '-',
        ]);

        if ($search) {
            $expensePayments->where(function($q) use ($search) {
                $q->whereHas('expense', function ($q2) use ($search) {
                    $q2->where('group', 'like', "%$search%")
                       ->orWhere('type', 'like', "%$search%");
                })
                ->orWhereHas('student', function ($q3) use ($search) {
                    $q3->where('fname', 'like', "%$search%")
                       ->orWhere('sname', 'like', "%$search%");
                });
            });
        }

        return DataTables::eloquent($expensePayments)
        ->filter(function () {
            // Search already applied above
        })
        ->addColumn('student', fn ($payment) =>
            $payment->student
                ? trim($payment->student->fname . ' ' . $payment->student->mname . ' ' . $payment->student->sname)
                : '-'
        )
        ->addColumn('group', fn ($payment) => $payment->expense ? $payment->expense->group : '-')
        ->addColumn('expense_type', fn ($payment) => $optionToTypeName[$payment->expense_type] ?? '-')
        ->addColumn('amount', fn ($payment) => '<div class="text-end"><strong>K' . number_format($payment->amount, 2) . '</strong></div>')
        ->addColumn('payment_method', fn ($payment) => $payment->payment_method ?? '-')
        ->addColumn('date_paid', fn ($payment) => $payment->paid_at ? \Carbon\Carbon::parse($payment->paid_at)->format('j F, Y') : '-')
        ->addColumn('paid_by', function ($payment) {
            return optional($payment->paymentUser->administrator)
                ? $payment->paymentUser->administrator->fname . ' ' . $payment->paymentUser->administrator->sname
                : '-';
        })
        ->addColumn('actions', function ($payment) {
            $receipt = '';
            $reverse = '';
            $delete = '';

            // Roles allowed
            if (auth()->user()->can('manage finance')) {

                $receipt = '<form method="GET" action="' . url('expense-payment-receipt', $payment->id) . '">
                    <button class="dropdown-item nav-main-link btn download-confirm" type="submit">
                        <i class="fa fa-download me-3"></i> Receipt
                    </button>
                </form>';

                // Reverse allowed for superAdmin
                if (auth()->user()->can('manage system')) {
                    $reverse = '<button type="button" class="dropdown-item nav-main-link btn" data-action="reverse-payment" data-payment-id="' . e($payment->id) . '">
                                    <i class="fa fa-undo me-3"></i> Reverse
                                </button>';
                }

                // Delete allowed for superAdmin if not approved
                if (auth()->user()->can('manage system') && $payment->approved == false) {
                    $delete = '<form method="POST" action="' . url('expense-payments', $payment->id) . '" style="display:inline;">
                                    ' . csrf_field() . method_field('DELETE') . '
                                    <button type="submit" class="btn dropdown-item nav-main-link delete-confirm">
                                        <i class="fa fa-trash me-3"></i> Delete
                                    </button>
                               </form>';
                }
            }

            return '
                <div class="dropdown d-inline-block">
                    <button class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown"><i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions</button>
                    <div class="dropdown-menu dropdown-menu-end">
                        ' . $receipt . $reverse . $delete . '
                    </div>
                </div>
            ';
        })
        ->rawColumns(['amount', 'actions', 'action'])
        ->make(true);

    }


    public function downloadExpensePaymentReceipt($id)
    {
        $user = auth()->user();
        $canDownloadAnyReceipt = $user->can('download expense payment receipts');

        if (!$canDownloadAnyReceipt && !$user->student_id) {
            abort(403);
        }

        // Find the payment
        $payment = ExpensePayment::with(['student', 'expense', 'paymentUser.administrator'])
                        ->findOrFail($id);

        abort_unless(
            $canDownloadAnyReceipt || (string) $payment->student_id === (string) $user->student_id,
            403
        );

        // Prepare PDF with thermal printer paper size
        $pdf = Pdf::loadView('pdf_templates.paymentReceipt', [
            'payment' => $payment
        ]);

        // Example for 58mm thermal roll: width ~ 164 points, height auto (use long height)
        $customPaper = [0, 0, 164, 500]; // width 58mm (164pt), height ~7 inch (500pt) or adjust

        $pdf->setPaper($customPaper);

        // Suggest filename
        $fileName = 'ExpensePaymentReceipt_' . $payment->id . '.pdf';

        return $pdf->download($fileName);
    }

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
