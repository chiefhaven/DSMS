<?php

namespace App\Http\Controllers;
use App\Http\Controllers\havenUtils;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Request;
use App\Models\Student;
use App\Models\Invoice;
use App\Models\User;
use App\Models\District;
use App\Models\Setting;
use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\PdfStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\Administrator;
use App\Models\Classroom;
use App\Models\Fleet;
use App\Models\Instructor;
use App\Models\TrainingLevel;
use App\Notifications\StudentCarAssigned;
use App\Notifications\StudentClassAssignment;
use App\Notifications\StudentRegistered;
use App\Notifications\StudentTrnApprovalRequestedNotification;
use App\Notifications\StudentTrnChangeRejectedNotification;
use Illuminate\Support\Str;
use PDF;
use RealRashid\SweetAlert\Facades\Alert;
use Auth;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class StudentController extends Controller
{
    private const UNENROLLED_REVIEW_INVOICE_STATUSES = ['pending_review', 'reviewed', 'rejected'];

    public function __construct()
    {
        $this->middleware('permission:view students')->only(['index', 'unenrolled', 'fetchStudents', 'fetchInstructorStudents', 'show', 'search']);
        $this->middleware('permission:view students')->only('trnPicture');
        $this->middleware('permission:create students')->only(['create', 'store']);
        $this->middleware('permission:edit students')->only(['edit', 'update']);
        $this->middleware('permission:delete students')->only('destroy');
        $this->middleware('permission:change student status')->only('updateStudentStatus');
        $this->middleware('permission:enter student TRN|edit student TRN')->only('updateTrn');
        $this->middleware('permission:approve student TRN')->only([
            'trnApprovalQueue', 'trnApprovalPicture', 'approveTrnChange', 'rejectTrnChange',
        ]);
        $this->middleware('permission:assign students')->only(['assignCar', 'unAssignCar', 'assignClassRoom']);
        $this->middleware('permission:generate student reports')->only(['studentsPDF', 'lessonReport']);
        $this->middleware('permission:generate student letters')->only([
            'trafficCardReferenceLetter', 'aptitudeTestReferenceLetter', 'secondAptitudeTestReferenceLetter',
            'finalReferenceLetter', 'gdRoadTestReferenceLetter', 'gdAptitudeTestReferenceLetter',
            'categoryPAptitudeReferenceLetter', 'categoryPRoadTestReferenceLetter',
        ]);
        $this->middleware(function ($request, $next) {
            $student = $request->route('student') ?? $request->route('id')
                ?? $request->input('student') ?? $request->input('student_id');
            if ($student instanceof Student) {
                $student = $student->getKey();
            }
            if (is_string($student) && $student !== '') {
                $this->readableStudents()->findOrFail($student);
            }
            return $next($request);
        })->only(['edit', 'update', 'destroy', 'updateStudentStatus', 'updateTrn', 'assignCar', 'unAssignCar', 'assignClassRoom']);
        $this->middleware(function ($request, $next) {
            $this->readableStudents()->findOrFail($request->route('id'));
            return $next($request);
        })->only([
            'lessonReport', 'trafficCardReferenceLetter', 'aptitudeTestReferenceLetter',
            'secondAptitudeTestReferenceLetter', 'finalReferenceLetter', 'gdRoadTestReferenceLetter',
            'gdAptitudeTestReferenceLetter', 'categoryPAptitudeReferenceLetter', 'categoryPRoadTestReferenceLetter',
        ]);
    }

    private function readableStudents(): Builder
    {
        return Student::readableBy(Auth::user());
    }

    private function ensureStudentEnrolled(Student $student): void
    {
        abort_unless(
            $student->invoice?->status === 'approved' && $student->course_id !== null,
            422,
            'Student must be enrolled before assignments can be made.'
        );
    }

    private function courseEnrollmentDisplayLabel(Student $student): string
    {
        if ($student->enrollment_status_label === 'Course enrolled' && $student->course) {
            return $student->course->name;
        }

        return $student->enrollment_status_label;
    }

    private function invoiceReviewAction(Student $student): string
    {
        $invoice = $student->invoice;
        if (!$invoice) {
            return '';
        }

        if ($invoice->status === 'pending_review' && auth()->user()->can('review invoices')) {
            return '<a class="dropdown-item" href="'
                . route('invoices.show', $invoice->getKey())
                . '"><i class="fa fa-check me-2" aria-hidden="true"></i>Review</a>';
        }

        if ($invoice->status === 'reviewed' && auth()->user()->can('approve invoices')) {
            return '<a class="dropdown-item" href="'
                . route('invoices.show', $invoice->getKey())
                . '"><i class="fa fa-user-check me-2" aria-hidden="true"></i>Approve</a>';
        }

        if ($invoice->status === 'rejected'
            && (string) $invoice->user_id === (string) auth()->id()
            && auth()->user()->can('Enroll students')) {
            return '<a class="dropdown-item" href="'
                . route('invoices.edit', $invoice->getKey()) . '">Correct</a>';
        }

        return '';
    }

    private function studentLevelCount(Builder $students, string $level): int
    {
        $levelId = TrainingLevel::where('name', $level)->firstOrFail()->id;
        return (clone $students)->whereHas('course', fn ($query) => $query->where('trainingLevel_id', $levelId))->count();
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function fetchStudents(Request $request): JsonResponse
    {
        // Capture the search keyword from the request if provided
        $search = $request->input('search.value'); // This is the global search input

        $status = $request->status;
        $unenrolledOnly = $request->boolean('unenrolled_only') || $status === 'unenrolled';
        $enrollmentStatus = $request->input('enrollment_status');

        $students = $this->readableStudents()->with(['user', 'course', 'fleet', 'invoice', 'classroom', 'trainingLevel'])
            ->when($unenrolledOnly, function ($query) {
                $query->whereNull('course_id');
            })
            ->when($status === 'unenrolled', function ($query) {
                $query->where('status', '!=', 'Finished');
            })
            ->when($status === 'active', function ($query) {
                $query->where(function ($q) {
                    $q->whereNotNull('fleet_id')
                    ->orWhereNotNull('classroom_id');
                })->where('status', '!=', 'Finished');
            })
            ->when($status === 'unassigned', function ($query) {
                $query->whereNull('fleet_id')
                    ->whereNull('classroom_id')
                    ->where('status', '!=', 'Finished');
            })
            ->when($status === 'finished', function ($query) {
                $query->where('status', 'Finished');
            })
            ->when($status === 'pending', function ($query) {
                $query->where('status', 'Pending');
            })
            ->when($status === 'in-progress', function ($query) {
                $query->where('status', 'In progress');
            })
            ->when($status === 'cancelled', function ($query) {
                $query->where('status', 'Cancelled');
            })
            ->when($status === 'theory', function ($query) {
                $traingingLevel = TrainingLevel::where('name', 'theory')->first()->id;
                $query->where('trainingLevel_id', $traingingLevel)
                    ->where('status', '!=', 'Finished');
            })
            ->when($status === 'practical', function ($query) {
                $traingingLevel = TrainingLevel::where('name', 'practical')->first()->id;
                $query->where('trainingLevel_id', $traingingLevel)
                    ->where('status', '!=', 'Finished');
            })
            ->orderBy('created_at', $unenrolledOnly ? 'asc' : 'desc');

        if ($unenrolledOnly && is_string($enrollmentStatus)) {
            $students = $this->filterByUnenrolledEnrollmentStatus($students, $enrollmentStatus);
        }

        // Apply the search filter to the 'fname', 'mname', and 'sname' columns
        if ($search) {
            $students->where(function($query) use ($search) {
                $query->where('fname', 'like', "%$search%")
                    ->orWhere('mname', 'like', "%$search%")
                    ->orWhere('sname', 'like', "%$search%")
                    ->orWhere('phone', 'like', "%$search%")
                    ->orWhereHas('course', function($q) use ($search) {
                        $q->where('name', 'like', "%$search%");
                    });
            });
        }

        return DataTables::of($students)
            ->filter(function () {
                // Search already applied above; skip Yajra's default column search
            })
            ->addColumn('full_name', function ($student) {
                $middle = $student->mname ? $student->mname . ' ' : '';
                return '<span class="text-uppercase">' . e($student->fname) . ' ' . e($middle) . '<b>' . e($student->sname) . '</b></span>';
            })
            ->addColumn('course_enrolled', function ($student) {
                return $this->courseEnrollmentDisplayLabel($student);
            })
            ->addColumn('fees', function ($student) {
                return 'K' . number_format($student->invoice->invoice_total ?? 0);
            })
            ->addColumn('balance', function ($student) {
                $invoiceBalance = $student->invoice->invoice_balance ?? 0;
                $balanceClass = $invoiceBalance > 0 ? 'text-danger' : 'text-success';

                return '<strong>
                            <span class="' . $balanceClass . '">
                                K' . number_format($invoiceBalance, 2) . '
                            </span>
                        </strong>';
            })
            ->addColumn('registered_on', function ($student) {
                return $student->created_at->format('d M, Y');
            })
            ->addColumn('level', function ($student) {
                return '<div class="text-capitalize">' . ($student->trainingLevel ? $student->trainingLevel->name : 'Not assigned') . '</div>';
            })
            ->addColumn('car_assigned', function ($student) {
                if ($student->fleet) {
                    return $student->fleet->car_registration_number;
                } elseif ($student->classroom) {
                    return $student->classroom->name;
                } else {
                    return 'Not assigned';
                }
            })->addColumn('attendance', function ($student) {
                $attendanceCount = $student->attendance ? $student->attendance->count() : 0;
                $courseDuration = $student->course?->lessons->sum('pivot.lesson_quantity') ?? 0;
                $percentage = ($courseDuration > 0) ? number_format(($attendanceCount / $courseDuration) * 100, 1) : 0;

                $text = "{$attendanceCount} of {$courseDuration} ";

                if ($percentage >= 100) {
                    $badge = '<span class="badge bg-success">Completed</span>';
                } elseif ($percentage >= 50) {
                    $badge = '<span class="badge bg-info">' . $percentage . '%</span>';
                } else {
                    $badge = '<span class="badge bg-warning">' . $percentage . '%</span>';
                }

                return $text . '<br>' . $badge;
            })
            ->addColumn('course_status', function ($student) {
                if (!auth()->user()->can('change student status')) {
                    return e(ucfirst($student->status));
                }
                return '<span class="status-span"
                            data-status="' . e($student->status) . '"
                            data-fname="' . e($student->fname) . '"
                            data-mname="' . e($student->mname) . '"
                            data-sname="' . e($student->sname) . '"
                            data-id="' . e($student->id) . '"
                            style="cursor: pointer; color: #0d6efd;">' . ucfirst($student->status) . '</span>';
            })
            ->addColumn('phone', function ($student) {
                return $student->phone ?? '-';
            })
            ->addColumn('email', function ($student) {
                return $student->user->email ?? '-';
            })
            ->addColumn('trn', function ($student) {
                return $student->trn ?? '-';
            })
            ->addColumn('actions', function ($student) {
                $view = '<a class="dropdown-item" href="' . route('students.show', $student->id) . '">
                            <i class="fa fa-user me-2"></i> View
                        </a>';
                $invoiceAction = $this->invoiceReviewAction($student);

                $edit = '';
                $delete = '';
                $enroll = '';
                $paymentReminder = '';

                if (auth()->user()->can('Enroll students') && $student->course_id === null && !$student->invoice) {
                    $enroll = '<a class="dropdown-item" href="' . url('/addinvoice', $student->id) . '">
                                <i class="fa fa-plus-circle me-2"></i> Enroll
                            </a>';
                }

                $changeStatus = auth()->user()->can('change student status') ? "<button
                                    class='dropdown-item change-status-btn'
                                    data-fname=\"" . e($student->fname) . "\"
                                    data-mname=\"" . e($student->mname) . "\"
                                    data-sname=\"" . e($student->sname) . "\"
                                    data-id=\"" . e($student->id) . "\"
                                    data-status=\"" . e($student->status) . "\">
                                        <i class='fas fa-toggle-on me-2'></i> Change status
                                </button>" : '';
                $editTrn = '';
                $trnPermission = filled($student->trn) ? 'edit student TRN' : 'enter student TRN';
                if (auth()->user()->can($trnPermission)) {
                    $trnAction = filled($student->trn) ? 'Edit TRN' : 'Enter TRN';
                    $editTrn = '<button type="button" class="dropdown-item edit-trn-btn"
                                    data-id="' . e($student->id) . '"
                                    data-fname="' . e($student->fname) . '"
                                    data-mname="' . e($student->mname) . '"
                                    data-sname="' . e($student->sname) . '"
                                    data-trn="' . e($student->trn) . '"
                                    data-trn-picture-url="' . e($student->trn_picture ? route('students.trn-picture', ['student' => $student->id]) : '') . '"
                                    data-bs-toggle="modal" data-bs-target="#editStudentTrnModal">
                                    <i class="fas fa-id-card me-2"></i> ' . $trnAction . '
                                </button>';
                }
                if (auth()->user()->can('send balance reminders') && ($student->invoice->invoice_balance ?? 0) > 0) {
                    $paymentReminder = '
                        <form method="POST" action="' . url('send-balance-sms', [$student->id, 'Balance']) . '">
                            ' . csrf_field() . '
                            <button class="dropdown-item" type="submit">
                                <i class="fas fa-bell me-2"></i> Send balance reminder
                            </button>
                        </form>
                    ';
                }

                if (auth()->user()->can('edit students')) {
                    $edit = '<a class="dropdown-item" href="' . route('students.edit', $student->id) . '">
                                <i class="fa fa-pencil me-2"></i> Edit
                            </a>';
                }
                if (auth()->user()->can('delete students')) {
                    $delete = '<form method="POST" action="' . route('students.destroy', $student->id) . '" style="display:inline;">
                                    ' . csrf_field() . method_field('DELETE') . '
                                    <button type="submit" class="dropdown-item delete-confirm">
                                        <i class="fa fa-trash me-2"></i> Delete
                                    </button>
                                </form>';
                }

                return '
                    <div class="d-inline-flex align-items-center gap-2">
                        <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown"><i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions</button>
                        <div class="dropdown-menu dropdown-menu-end">
                            ' . $invoiceAction . $enroll . $view . $edit . $delete . $paymentReminder . $changeStatus . $editTrn . '
                        </div>
                        </div>
                    </div>
                ';
            })
            ->rawColumns(['actions', 'full_name', 'attendance', 'balance', 'course_status', 'level']) // allow HTML in 'actions'
            ->make(true);
    }

    public function fetchInstructorStudents(Request $request): JsonResponse
    {
        $search = $request->input('search.value');
        $status = $request->status;
        $instructorId = $request->instructorId;
        if (!Auth::user()->can('view all students')) {
            abort_unless(Auth::user()->instructor_id && Auth::user()->instructor_id === $instructorId, 403);
        }

        $instructor = Instructor::find($instructorId);

        if (!$instructor) {
            return response()->json(['error' => 'No students found.'], 404);
        }

        $students = $instructor->assignedStudents()
            ->with(['user', 'course', 'invoice'])
            ->withCount('attendance')
            ->when($status === 'active', function ($query) {
                $query->where(function ($q) {
                    $q->whereNotNull('fleet_id')->orWhereNotNull('classroom_id');
                })->where('status', '!=', 'Finished');
            })
            ->when($status === 'unassigned', function ($query) {
                $query->whereNull('fleet_id')->whereNull('classroom_id')->where('status', '!=', 'Finished');
            })
            ->when($status === 'finished', function ($query) {
                $query->where('status', 'Finished');
            })
            ->when(!$request->has('order'), fn ($query) => $query->orderBy('created_at', 'desc'));

        if ($search) {
            $students->where(function ($query) use ($search) {
                $query->where('fname', 'like', "%$search%")
                    ->orWhere('mname', 'like', "%$search%")
                    ->orWhere('sname', 'like', "%$search%")
                    ->orWhereHas('course', function ($q) use ($search) {
                        $q->where('name', 'like', "%$search%");
                    });
            });
        }

        return DataTables::of($students)
            ->filter(function () {
                // Search already applied above
            })
            ->addColumn('full_name', function ($student) {
                $middle = $student->mname ? $student->mname . ' ' : '';
                return '<span class="text-uppercase">' . e($student->fname) . ' ' . e($middle) . '<b>' . e($student->sname) . '</b></span>';
            })
            ->addColumn('course_enrolled', function ($student) {
                return $this->courseEnrollmentDisplayLabel($student);
            })
            ->addColumn('fees', function ($student) {
                return 'K' . number_format($student->invoice->invoice_total ?? 0);
            })
            ->addColumn('balance', function ($student) {
                $invoiceBalance = $student->invoice->invoice_balance ?? 0;
                $balanceClass = $invoiceBalance > 0 ? 'text-danger' : 'text-success';
                return '<strong><span class="' . $balanceClass . '">K' . number_format($invoiceBalance, 2) . '</span></strong>';
            })
            ->addColumn('registered_on', function ($student) {
                return $student->created_at->format('d M, Y');
            })
            ->addColumn('car_assigned', function ($student) {
                if ($student->fleet) {
                    return $student->fleet->car_registration_number;
                } elseif ($student->classroom) {
                    return $student->classroom->name;
                } else {
                    return 'Not assigned';
                }
            })
            ->addColumn('attendance', function ($student) {
                $attendanceCount = $student->attendance_count;
                $courseDuration = $student->course->duration ?? 0;

                if ($courseDuration <= 0) {
                    return '<span class="text-danger">No course info</span>';
                }

                $percentage = number_format(($attendanceCount / $courseDuration) * 100, 1);
                $text = "{$attendanceCount} of {$courseDuration} ";

                if ($percentage >= 100) {
                    $badge = '<span class="badge bg-success">Completed</span>';
                } elseif ($percentage >= 50) {
                    $badge = '<span class="badge bg-info">' . $percentage . '%</span>';
                } else {
                    $badge = '<span class="badge bg-warning">' . $percentage . '%</span>';
                }

                return $text . $badge;
            })
            ->addColumn('course_status', function ($student) {
                if (!auth()->user()->can('change student status')) {
                    return e(ucfirst($student->status));
                }
                return '<span class="status-span"
                            data-status="' . e($student->status) . '"
                            data-fname="' . e($student->fname) . '"
                            data-mname="' . e($student->mname) . '"
                            data-sname="' . e($student->sname) . '"
                            data-id="' . e($student->id) . '"
                            style="cursor: pointer; color: #0d6efd;">' . ucfirst($student->status) . '</span>';
            })
            ->addColumn('phone', function ($student) {
                return $student->phone ?? '-';
            })
            ->addColumn('email', function ($student) {
                return $student->user->email ?? '-';
            })
            ->addColumn('trn', function ($student) {
                return $student->trn ?? '-';
            })
            ->addColumn('actions', function ($student) {
                $view = '<a class="dropdown-item" href="' . route('students.show', $student->id) . '">
                            <i class="fa fa-user"></i> View
                        </a>';
                $invoiceAction = $this->invoiceReviewAction($student);

                $edit = '';
                $delete = '';
                $paymentReminder = '';

                $changeStatus = auth()->user()->can('change student status') ? "<button
                                    class='dropdown-item change-status-btn'
                                    data-fname=\"" . e($student->fname) . "\"
                                    data-mname=\"" . e($student->mname) . "\"
                                    data-sname=\"" . e($student->sname) . "\"
                                    data-id=\"" . e($student->id) . "\"
                                    data-status=\"" . e($student->status) . "\">
                                        <i class='fas fa-toggle-on'></i> Change status
                                </button>" : '';

                if (auth()->user()->can('edit students')) {
                    $edit = '<a class="dropdown-item" href="' . route('students.edit', $student->id) . '">
                                <i class="fa fa-pencil"></i> Edit
                            </a>';
                }
                if (auth()->user()->can('delete students')) {
                    $delete = '<form method="POST" action="' . route('students.destroy', $student->id) . '" style="display:inline;">
                                    ' . csrf_field() . method_field('DELETE') . '
                                    <button type="submit" class="dropdown-item delete-confirm">
                                        <i class="fa fa-trash"></i> Delete
                                    </button>
                                </form>';
                }

                if (auth()->user()->can('send balance reminders') && ($student->invoice->invoice_balance ?? 0) > 0) {
                    $paymentReminder = '
                        <form method="POST" action="' . url('send-balance-sms', [$student->id, 'Balance']) . '">
                            ' . csrf_field() . '
                            <button class="dropdown-item" type="submit">
                                <i class="fas fa-bell me-2"></i> Send balance reminder
                            </button>
                        </form>
                    ';
                }

                return '
                    <div class="d-inline-flex align-items-center gap-2">
                        <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown"><i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions</button>
                        <div class="dropdown-menu dropdown-menu-end">
                            ' . $invoiceAction . $view . $edit . $delete . $paymentReminder . $changeStatus . '
                        </div>
                        </div>
                    </div>
                ';
            })
            ->rawColumns(['actions', 'full_name', 'attendance', 'balance', 'course_status'])
            ->make(true);
    }

    public function index(Request $request)
    {
        if ($request->query('status') === 'unenrolled') {
            return redirect()->route('students.unenrolled');
        }

        return $this->studentList('active');
    }

    public function unenrolled()
    {
        return $this->studentList('unenrolled');
    }

    private function studentList(string $studentStatus)
    {
        $readableStudents = $this->readableStudents();
        try {
            $fleet = Fleet::all();
            $students = (clone $readableStudents)->with('User')->latest('created_at')->get();

            $theoryCount = 0;
            $practicalCount = 0;
            $notEnrolledYetCount = null;
            $reviewingCount = null;
            $waitingApprovalCount = null;
            $returnedForCorrectionsCount = null;

            if ($studentStatus === 'unenrolled') {
                $unenrolledStudents = (clone $readableStudents)
                    ->whereNull('course_id')
                    ->where('status', '!=', 'Finished');
                $notEnrolledYetCount = $this->filterByUnenrolledEnrollmentStatus(
                    clone $unenrolledStudents,
                    'not-enrolled-yet'
                )->count();
                $reviewingCount = $this->filterByUnenrolledEnrollmentStatus(
                    clone $unenrolledStudents,
                    'reviewing'
                )->count();
                $waitingApprovalCount = $this->filterByUnenrolledEnrollmentStatus(
                    clone $unenrolledStudents,
                    'waiting-approval'
                )->count();
                $returnedForCorrectionsCount = $this->filterByUnenrolledEnrollmentStatus(
                    clone $unenrolledStudents,
                    'returned-for-corrections'
                )->count();
            } else {
                $theoryCount = $this->studentLevelCount($readableStudents, 'theory');
                $practicalCount = $this->studentLevelCount($readableStudents, 'practical');
            }

            return view('students.students', compact(
                'students',
                'fleet',
                'theoryCount',
                'practicalCount',
                'notEnrolledYetCount',
                'reviewingCount',
                'waitingApprovalCount',
                'returnedForCorrectionsCount',
                'studentStatus'
            ));

        } catch (ModelNotFoundException $e) {
            Alert::error(__('No students'), $e->getMessage());
            Log::error($e);
            return redirect('/');
        } catch (\Exception $e) {
            Alert::error(__('Error'), __('An unexpected error occurred.'));
            Log::error($e);
            return redirect('/');
        }
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $district = district::get();
        return view('students.addstudent', compact('district'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StoreStudentRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreStudentRequest $request)
    {
        // Custom error messages
        $messages = [
            'fname.required' => 'Firstname is required!',
            'sname.required' => 'Sirname is required!',
            'email.required' => 'Email address is required!',
            'email.unique' => 'Email address is already in use',
            'gender.required' => 'The "Gender" field is required!',
            'date_of_birth.required' => 'Date of birth is required',
            'signature.required' => 'Signature is required',
            'signature.image' => 'Signature must be an image',
        ];

        // Validation rules
        $rules = [
            'fname' => 'required',
            'mname' => 'nullable|string',
            'sname' => 'required',
            'email' => 'required|email|unique:users',
            'address' => 'required',
            'gender' => 'required',
            'date_of_birth' => 'required',
            'district' => 'required',
            'phone' => 'required|unique:students',
            'signature' => 'required|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ];

        // Validate the request
        $validatedData = $request->validate($rules, $messages);

        $post = $request->all();

        // Select district using havenUtils
        $district = havenUtils::selectDistrict($post['district']);

        // Create new student
        $student = new Student;

        $user = Auth::user();

        $admin = Administrator::where('id', $user->administrator_id)->firstOrFail();

        // Signature processing
        if ($request->file('signature')) {
            $signatureName = $request->file('signature')->getClientOriginalName();
            $request->signature->move(public_path('media/signatures'), $signatureName);
            $student->signature = $signatureName;
        }

        $trainingLevel = havenUtils::trainingLevelID('registered');

        $student->fname = $post['fname'];
        $student->mname = $request->input('mname');
        $student->sname = $post['sname'];
        $student->gender = $post['gender'];
        $student->phone = $post['phone'];
        $student->address = $post['address'];
        $student->date_of_birth = $post['date_of_birth'];
        $student->district_id = $district;
        if ($trainingLevel) {
            $student->trainingLevel_id = $trainingLevel;
        }
        $student->added_by = $user->administrator_id;

        $student->save();

        // Create new user
        $user = new User;
        $user->name = mb_substr(trim($student->fname.' '.$student->sname), 0, 255);
        $user->student_id = $student->id;
        $user->email = $post['email'];
        $user->password = bcrypt(Str::random(40));

        $user->save();

        $user->assignRole('student');

        $superAdmins = User::role('superAdmin')->get();

        foreach ($superAdmins as $superAdmin) {
            $superAdmin->notify(new StudentRegistered($student, $admin->fname.' '.$admin->sname));
        }

        // Send notification SMS
        $sms = new NotificationController;
        $sms->balanceSMS($student->id, 'Registration');

        // Get the last student ID and show success message
        $studentLastID = Student::max('id');
        Alert::toast('Student ' . $student->fname . ' added successfully', 'success');

        return redirect()->route('students.show', ['student' => $studentLastID]);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Student  $student
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $student = $this->readableStudents()->with('User', 'Course', 'Enrollment', 'Invoice', 'Classroom')->findOrFail($id);
        $payableBalance = $student->invoice ? $student->invoice->payableBalance() : 0;
        if (Auth::user()->canAny(['view fee payments', 'view own fee payments', 'review fee payments', 'approve fee payments'])) {
            $student->load(['payment' => fn ($query) => $query->readableBy(Auth::user())->with(['invoice', 'paymentMethod'])]);
        }

        $courseId = optional($student->course)->id;
        $courseDuration = $courseId ? havenUtils::courseDuration($courseId) : 0;

        $attendancePercent = havenUtils::attendancePercent($id)['attendancePercent'] ?? 0;

        $attendanceTheoryCount = havenUtils::attendanceByDepartment($id, 'd9b69664-b8ca-11ef-9fee-525400adf70e');
        $attendancePracticalCount = havenUtils::attendanceByDepartment($id, 'd9b6a9c9-b8ca-11ef-9fee-525400adf70e');

        if (request()->wantsJson()) {
            return response()->json(compact(
                'student',
                'attendancePercent',
                'courseDuration',
                'attendanceTheoryCount',
                'attendancePracticalCount'
            ));
        }

        return view('students.viewstudent', compact(
            'student',
            'attendancePercent',
            'courseDuration',
            'payableBalance',
            'attendanceTheoryCount',
            'attendancePracticalCount'
        ));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Student  $student
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $student = Student::with('User')->find($id);

        if(!isset($student)){
            abort(404);
        }

        $district = district::get();
        return view('students.editstudent', [ 'student' => $student ], compact('student', 'district'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdateStudentRequest  $request
     * @param  \App\Models\Student  $student
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateStudentRequest $request, Student $student)
    {
        $post = $request->All();
        $student = $student->exists ? $student : Student::findOrFail($request->input('student_id'));
        $user = User::where('student_id', $student->id)->firstOrFail();
        $requestedEmail = $request->input('email');
        if (is_string($requestedEmail) && $requestedEmail !== $user->email) {
            abort_unless($request->user()->can('manage student accounts'), 403);
        }

        $messages = [
            'fname.required' => 'First name is required!',
            'sname.required'   => 'Sir name is required!',
            'email.required' => 'Email address is required!',
            'email.email' => 'Email address must be valid!',
            'email.unique' => 'Email address is already in use',
            'name.in' => 'Usernames are read-only.',
            'username.in' => 'Usernames are read-only.',
            'gender.required'   => 'Gender is required!',
            'phone.required'   => 'Gender is required!',
        ];

        // Validate the request
        $this->validate($request, [
            'fname' => 'required',
            'mname' => 'nullable|string',
            'sname' => 'required',
            'name' => ['sometimes', 'string', Rule::in([$user->name])],
            'username' => ['sometimes', 'string', Rule::in([$user->name])],
            'email' => [
                'bail',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->getKey()),
            ],
            'address' => 'required',
            'gender' => 'required',
            'date_of_birth' => 'required',
            'district' => 'required',
            'phone' => 'required',
        ], $messages);

        $district = havenUtils::selectDistrict($post['district']);

        //signature processing
        if($request->file('signature')){
            $signatureName = $request->file('signature')->getClientOriginalName();
            $request->signature->move(public_path('media/signatures'), $signatureName);
            $student->signature = $signatureName;
        }

        $student->fname = $post['fname'];
        $student->mname = $request->input('mname', $student->mname);
        $student->sname = $post['sname'];
        $student->gender = $post['gender'];
        $student->phone = $post['phone'];
        $student->address = $post['address'];
        $student->date_of_birth = $post['date_of_birth'];
        $student->district_id = $district;

        $user->email = $post['email'];

        $student->save();
        $user->save();

        Alert::toast('Student updated successifully', 'success');

        return redirect()->route('students.show', ['student' => $student->id]);
    }

    public function updateStudentStatus(UpdateStudentRequest $request, $student)
    {
        $validated = $request->validate([
            'status' => 'required|string|in:Finished,In progress,Pending',
        ], [
            'status.required' => 'Status is required!',
        ]);

        $student = Student::findOrFail($student);
        $student->status = $validated['status'];
        if($validated['status'] == 'Finished'){
            $student->trainingLevel_id = havenUtils::trainingLevelID('finished');
            $student->fleet_id = Null;
            $student->classroom_id = Null;
        }
        else{
            $student->trainingLevel_id = havenUtils::trainingLevelID('registered');
        }

        $student->save();

        return response()->json([
            'message' => 'Student status updated to ' . $validated['status'],
            'status' => $validated['status']
        ]);
    }

    public function updateTrn(Request $request, $student)
    {
        $student = $this->readableStudents()->findOrFail($student);
        $permission = filled($student->trn) ? 'edit student TRN' : 'enter student TRN';
        abort_unless($request->user()->can($permission), 403);

        $pendingRequest = DB::table('student_trn_approval_requests')
            ->where('student_id', $student->getKey())
            ->where('status', 'pending')
            ->first();
        $hasPicture = ($student->trn_picture && Storage::disk('local')->exists($student->trn_picture))
            || ($pendingRequest && $pendingRequest->picture_path && Storage::disk('local')->exists($pendingRequest->picture_path));
        $validated = $request->validate([
            'trn' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('students', 'trn')->ignore($student->getKey(), $student->getKeyName()),
                Rule::unique('student_trn_approval_requests', 'requested_trn')
                    ->where(fn ($query) => $query->where('status', 'pending')->where('student_id', '!=', $student->getKey())),
            ],
            'trn_picture' => [$hasPicture ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ], [
            'trn.unique' => 'This TRN is already assigned or awaiting approval for another student.',
            'trn_picture.required' => 'A TRN picture is required.',
        ]);

        $isApprover = $request->user()->can('approve student TRN');
        $uploadedPicturePath = $request->hasFile('trn_picture')
            ? $request->file('trn_picture')->store($isApprover ? 'student-trn' : 'student-trn/pending', 'local')
            : null;

        if ($request->hasFile('trn_picture') && !$uploadedPicturePath) {
            throw new \RuntimeException('Unable to store the uploaded TRN picture.');
        }

        if ($isApprover) {
            try {
                $pathsToDelete = DB::transaction(function () use ($student, $validated, $uploadedPicturePath, $request) {
                    $lockedStudent = Student::whereKey($student->getKey())->lockForUpdate()->firstOrFail();

                    return $this->applyApprovedTrn(
                        $lockedStudent,
                        $validated['trn'] ?? null,
                        $uploadedPicturePath,
                        (string) $request->user()->getKey()
                    );
                });
            } catch (\Throwable $error) {
                if ($uploadedPicturePath) {
                    $this->deleteTrnPictureFiles([$uploadedPicturePath]);
                }
                throw $error;
            }

            $this->deleteTrnPictureFiles($pathsToDelete);
            $student->refresh();

            return response()->json([
                'message' => 'Student TRN updated and approved successfully.',
                'trn' => $student->trn,
                'trn_picture_url' => $student->trn_picture ? route('students.trn-picture', ['student' => $student->id]) : null,
                'approval_status' => 'approved',
            ]);
        }

        $requestId = (string) Str::uuid();
        try {
            $pathsToDelete = DB::transaction(function () use ($student, $validated, $uploadedPicturePath, $request, $requestId) {
                $lockedStudent = Student::whereKey($student->getKey())->lockForUpdate()->firstOrFail();
                $this->validateTrnAvailability($lockedStudent, $validated['trn'] ?? null);
                $existingRequest = DB::table('student_trn_approval_requests')
                    ->where('student_id', $lockedStudent->getKey())
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->first();
                $picturePath = $uploadedPicturePath ?: ($existingRequest->picture_path ?? null);
                $effectivePicturePath = $picturePath ?: $lockedStudent->trn_picture;
                if (!$effectivePicturePath || !Storage::disk('local')->exists($effectivePicturePath)) {
                    Validator::make([], ['trn_picture' => 'required'], [
                        'trn_picture.required' => 'A TRN picture is required.',
                    ])->validate();
                }

                if ($existingRequest) {
                    DB::table('student_trn_approval_requests')
                        ->where('id', $existingRequest->id)
                        ->update([
                            'status' => 'superseded',
                            'reviewed_by' => $request->user()->getKey(),
                            'reviewed_at' => now(),
                            'picture_path' => null,
                            'updated_at' => now(),
                        ]);
                }

                DB::table('student_trn_approval_requests')->insert([
                    'id' => $requestId,
                    'student_id' => $lockedStudent->getKey(),
                    'requested_trn' => $validated['trn'] ?? null,
                    'picture_path' => $picturePath,
                    'requested_by' => $request->user()->getKey(),
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $existingRequest && $existingRequest->picture_path && $existingRequest->picture_path !== $picturePath
                    ? [$existingRequest->picture_path]
                    : [];
            });
        } catch (\Throwable $error) {
            if ($uploadedPicturePath) {
                $this->deleteTrnPictureFiles([$uploadedPicturePath]);
            }
            throw $error;
        }

        $this->deleteTrnPictureFiles($pathsToDelete);
        $this->notifyTrnApprovers($student, $request->user());

        return response()->json([
            'message' => 'Student TRN change submitted for approval.',
            'trn' => $student->trn,
            'trn_picture_url' => $student->trn_picture ? route('students.trn-picture', ['student' => $student->id]) : null,
            'approval_status' => 'pending',
        ]);
    }

    public function trnApprovalQueue()
    {
        $approvalRequests = DB::table('student_trn_approval_requests as requests')
            ->join('students', 'students.id', '=', 'requests.student_id')
            ->leftJoin('users as requesters', 'requesters.id', '=', 'requests.requested_by')
            ->where('requests.status', 'pending')
            ->whereNull('students.deleted_at')
            ->orderBy('requests.created_at')
            ->select([
                'requests.id',
                'requests.student_id',
                'requests.requested_trn',
                'requests.picture_path',
                'requests.requested_by',
                'requests.created_at',
                'students.fname',
                'students.mname',
                'students.sname',
                'students.trn as current_trn',
                'students.trn_picture as current_picture_path',
                'requesters.name as requester_name',
            ])
            ->paginate(20);

        return view('students.trn-approvals', compact('approvalRequests'));
    }

    public function trnApprovalPicture($approval)
    {
        $approvalRequest = DB::table('student_trn_approval_requests')
            ->where('id', $approval)
            ->where('status', 'pending')
            ->firstOrFail();
        $student = Student::findOrFail($approvalRequest->student_id);
        $picturePath = $approvalRequest->picture_path ?: $student->trn_picture;
        abort_unless($picturePath && Storage::disk('local')->exists($picturePath), 404);

        return Storage::disk('local')->response(
            $picturePath,
            basename($picturePath),
            ['Cache-Control' => 'private, no-store'],
            'inline'
        );
    }

    public function approveTrnChange(Request $request, $approval)
    {
        $pathsToDelete = DB::transaction(function () use ($request, $approval) {
            $approvalRequest = DB::table('student_trn_approval_requests')
                ->where('id', $approval)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->firstOrFail();
            $student = Student::whereKey($approvalRequest->student_id)->lockForUpdate()->firstOrFail();

            return $this->applyApprovedTrn(
                $student,
                $approvalRequest->requested_trn,
                $approvalRequest->picture_path,
                (string) $request->user()->getKey(),
                $approvalRequest->id
            );
        });

        $this->deleteTrnPictureFiles($pathsToDelete);

        return redirect()->route('students.trn-approvals.index')->with('message', 'Student TRN change approved.');
    }

    public function rejectTrnChange(Request $request, $approval)
    {
        $rejectedRequest = DB::transaction(function () use ($request, $approval) {
            $approvalRequest = DB::table('student_trn_approval_requests')
                ->where('id', $approval)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->firstOrFail();

            DB::table('student_trn_approval_requests')
                ->where('id', $approvalRequest->id)
                ->update([
                    'status' => 'rejected',
                    'reviewed_by' => $request->user()->getKey(),
                    'reviewed_at' => now(),
                    'picture_path' => null,
                    'updated_at' => now(),
                ]);

            return $approvalRequest;
        });

        if ($rejectedRequest->picture_path) {
            $this->deleteTrnPictureFiles([$rejectedRequest->picture_path]);
        }
        $student = Student::withTrashed()->findOrFail($rejectedRequest->student_id);
        $this->notifyTrnEditorOfRejection($student, $rejectedRequest->requested_by);

        return redirect()->route('students.trn-approvals.index')->with('message', 'Student TRN change rejected.');
    }

    private function applyApprovedTrn(
        Student $student,
        ?string $trn,
        ?string $picturePath,
        string $reviewerId,
        ?string $approvedRequestId = null
    ): array {
        $this->validateTrnAvailability($student, $trn);
        $pendingRequests = DB::table('student_trn_approval_requests')
            ->where('student_id', $student->getKey())
            ->where('status', 'pending')
            ->lockForUpdate()
            ->get();
        $oldPicturePath = $student->trn_picture;
        $pendingRequestWithPicture = $pendingRequests->first(fn ($pendingRequest) => $pendingRequest->picture_path !== null);
        $pendingPicturePath = $pendingRequestWithPicture->picture_path ?? null;
        $effectivePicturePath = $picturePath
            ?: (($oldPicturePath && Storage::disk('local')->exists($oldPicturePath)) ? $oldPicturePath : $pendingPicturePath);
        if (!$effectivePicturePath || !Storage::disk('local')->exists($effectivePicturePath)) {
            Validator::make([], ['trn_picture' => 'required'], [
                'trn_picture.required' => 'A TRN picture is required before this change can be approved.',
            ])->validate();
        }

        $student->trn = $trn;
        $student->trn_picture = $effectivePicturePath;
        $student->save();

        foreach ($pendingRequests as $pendingRequest) {
            $isApprovedRequest = $approvedRequestId && $pendingRequest->id === $approvedRequestId;
            DB::table('student_trn_approval_requests')
                ->where('id', $pendingRequest->id)
                ->update([
                    'status' => $isApprovedRequest ? 'approved' : 'superseded',
                    'reviewed_by' => $reviewerId,
                    'reviewed_at' => now(),
                    'picture_path' => $isApprovedRequest ? $pendingRequest->picture_path : null,
                    'updated_at' => now(),
                ]);
        }

        if (!$approvedRequestId) {
            DB::table('student_trn_approval_requests')->insert([
                'id' => (string) Str::uuid(),
                'student_id' => $student->getKey(),
                'requested_trn' => $trn,
                'picture_path' => $effectivePicturePath,
                'requested_by' => $reviewerId,
                'reviewed_by' => $reviewerId,
                'status' => 'approved',
                'reviewed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $pathsToDelete = [];
        if ($oldPicturePath && $oldPicturePath !== $effectivePicturePath) {
            $pathsToDelete[] = $oldPicturePath;
        }
        foreach ($pendingRequests as $pendingRequest) {
            if (
                $pendingRequest->id !== $approvedRequestId
                && $pendingRequest->picture_path
                && $pendingRequest->picture_path !== $effectivePicturePath
            ) {
                $pathsToDelete[] = $pendingRequest->picture_path;
            }
        }

        return $pathsToDelete;
    }

    private function validateTrnAvailability(Student $student, ?string $trn): void
    {
        Validator::make(['trn' => $trn], [
            'trn' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('students', 'trn')->ignore($student->getKey(), $student->getKeyName()),
                Rule::unique('student_trn_approval_requests', 'requested_trn')
                    ->where(fn ($query) => $query->where('status', 'pending')->where('student_id', '!=', $student->getKey())),
            ],
        ], [
            'trn.unique' => 'This TRN is already assigned or awaiting approval for another student.',
        ])->validate();
    }

    private function deleteTrnPictureFiles(array $paths): void
    {
        foreach (array_unique(array_filter($paths)) as $path) {
            if (Storage::disk('local')->exists($path) && !Storage::disk('local')->delete($path)) {
                Log::warning('Unable to remove a replaced or rejected TRN picture.', ['picture_path' => $path]);
            }
        }
    }

    private function notifyTrnApprovers(Student $student, User $requester): void
    {
        try {
            $approvers = User::query()
                ->permission('approve student TRN')
                ->where('id', '!=', $requester->getKey())
                ->get();

            if ($approvers->isEmpty()) {
                Log::warning('No users with the approve student TRN permission were found.', [
                    'student_id' => $student->getKey(),
                ]);
                return;
            }

            $notification = new StudentTrnApprovalRequestedNotification(
                $student,
                $requester->name ?: 'A staff member'
            );
            foreach ($approvers as $approver) {
                try {
                    $approver->notify($notification);
                } catch (\Throwable $exception) {
                    Log::warning('Student TRN approval notification failed for an approver.', [
                        'student_id' => $student->getKey(),
                        'approver_id' => $approver->getKey(),
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $exception) {
            Log::warning('Student TRN approval notification failed.', [
                'student_id' => $student->getKey(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function notifyTrnEditorOfRejection(Student $student, string $requesterId): void
    {
        try {
            $editor = User::find($requesterId);
            if (!$editor) {
                Log::warning('Unable to find the TRN change requester for rejection notification.', [
                    'student_id' => $student->getKey(),
                    'requester_id' => $requesterId,
                ]);
                return;
            }

            $editor->notify(new StudentTrnChangeRejectedNotification($student));
        } catch (\Throwable $exception) {
            Log::warning('Student TRN rejection notification failed.', [
                'student_id' => $student->getKey(),
                'requester_id' => $requesterId,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function trnPicture($student)
    {
        $student = $this->readableStudents()->findOrFail($student);
        abort_unless($student->trn_picture && Storage::disk('local')->exists($student->trn_picture), 404);

        return Storage::disk('local')->response(
            $student->trn_picture,
            basename($student->trn_picture),
            ['Cache-Control' => 'private, no-store'],
            'inline'
        );
    }

    private function filterByUnenrolledEnrollmentStatus(Builder $students, string $status): Builder
    {
        switch ($status) {
            case 'reviewing':
                return $students->whereHas('invoice', fn ($query) => $query->where('status', 'pending_review'));
            case 'waiting-approval':
                return $students->whereHas('invoice', fn ($query) => $query->where('status', 'reviewed'));
            case 'returned-for-corrections':
                return $students->whereHas('invoice', fn ($query) => $query->where('status', 'rejected'));
            case 'not-enrolled-yet':
                return $students->whereDoesntHave('invoice', fn ($query) => $query->whereIn(
                    'status',
                    self::UNENROLLED_REVIEW_INVOICE_STATUSES
                ));
            default:
                return $students;
        }
    }


    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Student  $student
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $student = Student::find($id);
        $invoicelist = Invoice::where('student_id', $student->id)->get();
        $invoiceCount = $invoicelist->count();

        if($invoiceCount >= 1){

            Alert()->error('Student not deleted','There are invoices associated with the student, delete them first');
        }

        else{

            $student->delete();

            Alert::toast('Student deleted', 'success');
        }


        return back();
    }

    public function trafficCardReferenceLetter($id)
    {
        $student = Student::find($id);
        $setting = Setting::find(1);
        $date = date('j F, Y');

        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143-ceb2bb517cc7/'.$id);

        $pdf = PDF::loadView('pdf_templates.trafficCardReferenceLetter', compact('student', 'setting', 'date', 'qrCode'));
        return $pdf->download('Daron Driving School-'.$student->fname.' '.$student->sname.' Trafic Card Reference Letter.pdf');
    }

    public function aptitudeTestReferenceLetter($id)
    {
        $student = Student::find($id);
        $setting = Setting::find(1);
        $date = date('j F, Y');

        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143-ceb2bb517cc7/'.$id);

        $pdf = PDF::loadView('pdf_templates.aptitudeTestreferenceLetter', compact('student', 'setting', 'date', 'qrCode'));
        return $pdf->download('Daron Driving School-'.$student->fname.' '.$student->sname.' Highway Code I Reference Letter.pdf');
    }

    public function secondAptitudeTestReferenceLetter($id)
    {
        $student = Student::find($id);
        $setting = Setting::find(1);
        $date = date('j F, Y');

        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143-ceb2bb517cc7/'.$id);

        $pdf = PDF::loadView('pdf_templates.secondAptitudeTestreferenceLetter', compact('student', 'setting', 'date', 'qrCode'));
        return $pdf->download('Daron Driving School-'.$student->fname.' '.$student->sname.' Highway Code II Reference Letter.pdf');
    }

    public function finalReferenceLetter($id)
    {
        $student = Student::find($id);
        $setting = Setting::find(1);
        $date = date('j F, Y');

        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143-ceb2bb517cc7/'.$id);

        $pdf = PDF::loadView('pdf_templates.finalReferenceLetter', compact('student', 'setting', 'date', 'qrCode'));
        return $pdf->download('Daron Driving School-'.$student->fname.' '.$student->sname.' Final Reference Letter.pdf');
    }

    public function gdRoadTestReferenceLetter($id)
    {
        $student = Student::find($id);
        $setting = Setting::find(1);
        $date = date('j F, Y');

        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143-ceb2bb517cc7/'.$id);

        $pdf = PDF::loadView('pdf_templates.gAndDRoadTestReferenceLetter', compact('student', 'setting', 'date', 'qrCode'));
        return $pdf->download('Daron Driving School-'.$student->fname.' '.$student->sname.' G and D Road Test Reference Letter.pdf');
    }

    public function gdAptitudeTestReferenceLetter($id)
    {
        $student = Student::find($id);
        $setting = Setting::find(1);
        $date = date('j F, Y');

        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143-ceb2bb517cc7/'.$id);

        $pdf = PDF::loadView('pdf_templates.gAndDAptitudeTestReferenceLetter', compact('student', 'setting', 'date', 'qrCode'));
        return $pdf->download('Daron Driving School-'.$student->fname.' '.$student->sname.' G and D Aptitude Test Reference Letter.pdf');
    }

    public function categoryPAptitudeReferenceLetter($id)
    {
        $student = Student::find($id);
        $setting = Setting::find(1);
        $date = date('j F, Y');

        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143-ceb2bb517cc7/'.$id);

        $pdf = PDF::loadView('pdf_templates.categoryPAptitudeTestReferenceLetter', compact('student', 'setting', 'date', 'qrCode'));
        return $pdf->download('Daron Driving School-'.$student->fname.' '.$student->sname.' Category P Aptitude Test Reference Letter.pdf');

    }

    public function categoryPRoadTestReferenceLetter($id)
    {
        $student = Student::find($id);
        $setting = Setting::find(1);
        $date = date('j F, Y');

        $qrCode = havenUtils::qrCode('https://www.dsms.darondrivingschool.com/e8704ed2-d90e-41ca-9143-ceb2bb517cc7/'.$id);

        $pdf = PDF::loadView('pdf_templates.categoryPRoadTestReferenceLetter', compact('student', 'setting', 'date', 'qrCode'));
        return $pdf->download('Daron Driving School-'.$student->fname.' '.$student->sname.' Category P Road Test Reference Letter.pdf');
    }

    public function lessonReport($id)
    {
        $student = Student::with(['attendance', 'course.lessons'])->findOrFail($id);

        $attendance = $student->attendance()->orderBy('attendance_date', 'ASC')->get();

        $setting = Setting::find(1);
        $date = now()->format('j F, Y');

        $attendanceCount = $attendance->count();

        $courseId = optional($student->course)->id;
        $courseDuration = $courseId ? havenUtils::courseDuration($courseId) : 0;

        $qrCode = havenUtils::qrCode(
            url('e8704ed2-d90e-41ca-9143-ceb2bb517cc7/' . $id)
        );

        $pdf = PDF::loadView('pdf_templates.lessonReport', compact(
            'student',
            'attendance',
            'setting',
            'date',
            'qrCode',
            'attendanceCount',
            'courseDuration'
        ));

        return $pdf->download(
            'Daron Driving School-' . $student->fname . ' ' . $student->sname . ' Lesson Report.pdf'
        );
    }

    public function studentsPDF(PdfStudentRequest $request)
    {
         $messages = [
            'Something is wrong PDF cant download!',
         ];

        $validator = Validator::make($request->all(), [
            'date' => [
                'required',
                Rule::in(['all_time']),
            ],

            'balance' => [
                'required',
                Rule::in(['all', 'balance', 'no_balance']),
            ],

            'status' => [
                'required',
                Rule::in(['allstatus', 'inprogress', 'finished']),
            ],
        ]);

        if ($validator->fails()) {

            Alert::toast($messages, 'Error');
            return back();

         }



        $balance = $request['balance'];

        if($request['status'] == 'allstatus'){
            $status = ['inprogress', 'finished', 'pending', 'suspended'];
        }

        else{
            $status = $request['status'];
        }

        $fleet_id = havenUtils::fleetID($request['fleet']);
        if(isset($fleet_id)){
            $fleet = Fleet::find($fleet_id);
            $fleet_number = $fleet->car_registration_number;
        }

        else{
            $fleet = null;
            $fleet_number = null;
        }

        switch($balance){
            case('balance'):
                if(isset($fleet_id)){
                    $student = $this->readableStudents()->with('User', 'Invoice', 'Attendance', 'Fleet')
                    ->WhereRelation('invoice','invoice_balance','>', 0)
                    ->Where('fleet_id', $fleet_id)
                    ->Where('status', $status)
                    ->orderBy('sname', 'ASC')->get();
                }
                else{
                    $student = $this->readableStudents()->with('User', 'Invoice', 'Attendance', 'Fleet')
                    ->whereRelation('invoice','invoice_balance','>', 0)
                    ->where('status', $status)
                    ->orderBy('sname', 'ASC')->get();
                }
            break;

            case('no_balance'):
                if(isset($fleet_id)){
                        $student = $this->readableStudents()->with('User', 'Invoice', 'Attendance', 'Fleet')
                        ->WhereRelation('invoice','invoice_balance','=', 0)
                        ->Where('status', $status)
                        ->Where('fleet_id', $fleet_id)
                        ->orderBy('sname', 'ASC')->get();
                }
                else{
                    $student = $this->readableStudents()->with('User', 'Invoice', 'Attendance', 'Fleet')
                    ->WhereRelation('invoice','invoice_balance','=', 0)
                    ->Where('status', $status)
                    ->orderBy('sname', 'ASC')->get();
                }
            break;

            case('all'):
                if(isset($fleet_id)){
                        $student = $this->readableStudents()->with('User', 'Invoice', 'Attendance', 'Fleet')
                        ->Where('fleet_id', $fleet_id)
                        ->Where('status', $status)
                        ->orderBy('sname', 'ASC')
                        ->get();
                }
                else{
                    $student = $this->readableStudents()->with('User', 'Invoice', 'Attendance', 'Fleet')
                    ->Where('status', $status)
                    ->orderBy('sname', 'ASC')
                    ->get();
                }
            break;

            default:
                $student = $this->readableStudents()->with('User', 'Invoice', 'Attendance')
                ->orderBy('sname', 'ASC')->get();

        }

        $date = date('j F, Y');
        $pdf = PDF::loadView('pdf_templates.studentsReport', compact('student', 'date', 'fleet', 'balance'))->setOption(['dpi' => 150, 'defaultFont' => 'sans-serif'])->setPaper('a4', 'potrait');
        return $pdf->download('Daron Driving School -'.$fleet_number.' Students Report.pdf');
    }

    public function search(Request $request){
        $fleet = Fleet::get();
        $search = '%' . $request->input('search') . '%';
        $readableStudents = $this->readableStudents();
        $activeStudents = (clone $readableStudents)->with('User')
            ->where(function ($query) use ($search) {
                $query->where('fname', 'like', $search)
                    ->orWhere('mname', 'like', $search)
                    ->orWhere('sname', 'like', $search)
                    ->orWhere('phone', 'like', $search)
                    ->orWhere('trn', 'like', $search)
                    ->orWhereHas('User', fn ($user) => $user->where('email', 'like', $search));
            })->orderBy('fname', 'ASC')->paginate(20);

        $finishedStudents = $activeStudents;
        $theoryCount = $this->studentLevelCount($readableStudents, 'theory');
        $practicalCount = $this->studentLevelCount($readableStudents, 'practical');

        return view('students.students', compact('activeStudents', 'fleet', 'finishedStudents', 'theoryCount', 'practicalCount'));
    }

    public function assignCar(Request $request)
    {
        $student = Student::with(['invoice', 'course', 'user'])->findOrFail($request['student']);
        $this->ensureStudentEnrolled($student);
        $fleet = Fleet::with('instructor')->where('car_registration_number', $request['fleet'])->firstOrFail();

        // Check if the student and fleet belong to the same licence class
        if (!$student->course || $student->course->licence_class_id !== $fleet->licence_class_id) {
            return response()->json('Student cannot be assigned to a different car class type', 403);
        }

        $student->fleet_id = $fleet->id;
        $student->classroom_id = Null;
        $student->trainingLevel_id = havenUtils::trainingLevelID('practical');
        $student->save();

        try {
            $sms = new NotificationController;
            $sms->generalSMS($student, 'Carassignment');

            if ($student->user) {
                $student->user->notify(new StudentCarAssigned($fleet, 'assign'));
            }
        } catch (\Throwable $e) {
            \Log::error('Car assignment notification failed: ' . $e->getMessage(), [
                'student_id' => $student->id ?? null,
                'fleet_id' => $fleet->id ?? null,
        ]);

            // Optionally return a response or silently continue
            // return response()->json(['error' => 'Notification failed'], 500);
        }


        if(!$student->save()){
            return response()->json('Something wrong happened', 403);
        }

        return response()->json('Success, student assigned car', 200);

    }

    public function unAssignCar(Request $request)
    {
        $student = Student::with(['fleet', 'invoice', 'user'])->findOrFail($request['student']);
        $this->ensureStudentEnrolled($student);
        $fleet = $student->fleet;
        $student->fleet_id = null;
        $student->save();


        $student->user->notify(new StudentCarAssigned($fleet, 'un-assign'));


        if(!$student->save()){
            return response()->json('Something wrong happened', 403);
        }

        return response()->json('Success, student un assigned car', 200);

    }

    public function assignClassRoom(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'classroom' => 'required|exists:classrooms,id',
            'student'   => 'required|exists:students,id',
        ], [
            'classroom.required' => 'The classroom field is required.',
            'classroom.exists'   => 'The selected classroom does not exist.',
            'student.required'   => 'The student field is required.',
            'student.exists'     => 'The selected student does not exist.',
        ]);

        $student = Student::with(['user', 'invoice'])->findOrFail($request->student);
        $this->ensureStudentEnrolled($student);

        try {
            $student->classroom_id     = $request->classroom;
            $student->fleet_id         = null;
            $student->trainingLevel_id = havenUtils::trainingLevelID('theory');
            $student->save();

            $classRoom = Classroom::with('instructors')->findOrFail($request->classroom);

            if ($student->user) {
                $student->user->notify(new StudentClassAssignment($classRoom, $student));
            } else {
                Log::warning('Student has no associated user; notification skipped.', [
                    'student_id' => $student->id,
                ]);
            }

            return response()->json([
                'message' => 'Student successfully assigned to classroom.',
            ], 200);

        } catch (ModelNotFoundException $e) {
            return response()->json([
                'error' => 'Student or classroom not found.',
            ], 404);

        } catch (\Exception $e) {
            Log::error('assignClassRoom failed', [
                'student_id'   => $request->student   ?? null,
                'classroom_id' => $request->classroom ?? null,
                'error'        => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'An unexpected error occurred. Please try again.',
            ], 500);
        }
    }

}
