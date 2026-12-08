<?php
namespace App\Http\Controllers;

use App\Services\EmploymentTermsSanitizer;
use App\Models\Instructor;
use App\Models\Designation;
use App\Models\SalaryGrade;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\District;
use App\Models\Lesson;
use App\Models\Permission;
use App\Models\Role;
use App\Http\Requests\StoreInstructorRequest;
use App\Http\Requests\UpdateInstructorRequest;
use App\Models\Administrator;
use App\Models\Department;
use App\Models\Fleet;
use App\Models\Student;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Session;
use Illuminate\Support\Str;
use PDF;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use RealRashid\SweetAlert\Facades\Alert;
use Yajra\DataTables\Facades\DataTables;

class InstructorController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('permission:view instructors')->only(['index', 'indexInstructors', 'show', 'showProfile', 'instructorSearch', 'instructorData']);
        $this->middleware('permission:view instructors|create classrooms|edit classrooms')->only('instructorOptions');
        foreach (['view fleet', 'view lessons', 'manage instructor accounts'] as $permission) {
            $this->middleware('permission:'.$permission)->only('indexInstructors');
        }
        $this->middleware('permission:create instructors')->only(['create', 'store']);
        $this->middleware('permission:edit instructors')->only(['edit', 'update']);
        $this->middleware('permission:delete instructors')->only('destroy');
        $this->middleware('permission:manage administration')->only('fetchStudents');
        foreach (['view students', 'view all students', 'view invoices', 'view attendances', 'view all attendances', 'view schedules', 'view all schedules', 'view fleet', 'view classrooms'] as $permission) {
            $this->middleware('permission:'.$permission)->only('instructorData');
        }
        $this->middleware(function ($request, $next) {
            if ($request->ajax() && in_array($request->input('section'), ['attendances', 'chart'], true)) {
                $user = $request->user();
                abort_unless($user->can('view attendances'), 403);
                abort_unless($user->can('view all attendances')
                    || ($user->instructor_id && (string) $user->instructor_id === (string) $request->route('instructor')), 403);
                if ($request->input('section') === 'chart') {
                    abort_unless($user->can('view schedules'), 403);
                    abort_unless($user->can('view all schedules')
                        || ($user->instructor_id && (string) $user->instructor_id === (string) $request->route('instructor')), 403);
                }
            }
            return $next($request);
        })->only('show');
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $search = trim((string) $request->input('search.value', ''));
            $instructors = Instructor::query()
                ->with(['user', 'department', 'fleet', 'classrooms']);

            if ($search !== '') {
                $instructors->where(function ($query) use ($search) {
                    $query->where('fname', 'like', "%{$search}%")
                        ->orWhere('sname', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('status', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($userQuery) => $userQuery->where('email', 'like', "%{$search}%"))
                        ->orWhereHas('department', fn ($departmentQuery) => $departmentQuery->where('name', 'like', "%{$search}%"));
                });
            }

            return DataTables::of($instructors)
                ->filter(function () {
                    // Search is applied to the instructor and related user/profile fields above.
                })
                ->addColumn('instructor', fn (Instructor $instructor) =>
                    e(trim($instructor->fname . ' ' . $instructor->sname))
                )
                ->addColumn('email', fn (Instructor $instructor) => e($instructor->user?->email ?? '-'))
                ->addColumn('department_name', fn (Instructor $instructor) => e($instructor->department?->name ?? '-'))
                ->addColumn('assignment', function (Instructor $instructor) {
                    $assignments = [];

                    if ($instructor->fleet) {
                        $assignments[] = '<div class="fw-semibold">'
                            . e($instructor->fleet->car_registration_number)
                            . '</div><small class="text-muted">'
                            . e($instructor->fleet->car_brand_model)
                            . '</small>';
                    }

                    foreach ($instructor->classrooms as $classroom) {
                        $assignments[] = e($classroom->name . ' - ' . $classroom->location);
                    }

                    return $assignments ? implode('<br>', $assignments) : '<span class="text-muted">None</span>';
                })
                ->addColumn('status_badge', fn (Instructor $instructor) =>
                    '<span class="badge bg-' . (strcasecmp($instructor->status, 'active') === 0 ? 'success' : 'secondary') . '">'
                    . e($instructor->status) . '</span>'
                )
                ->addColumn('actions', function (Instructor $instructor) {
                    $id = e($instructor->getKey());
                    $name = e(trim($instructor->fname . ' ' . $instructor->sname));

                    $actions = '<li><a class="dropdown-item" href="' . route('instructors.show', $id) . '"><i class="fas fa-eye me-2"></i>View Profile</a></li>';
                    if (auth()->user()->can('edit instructors')) {
                        $actions .= '<li><a class="dropdown-item" href="' . route('instructors.edit', $id) . '"><i class="fas fa-edit me-2"></i>Edit Profile</a></li>';
                    }
                    if (auth()->user()->can('delete instructors')) {
                        $actions .= '<li><hr class="dropdown-divider"></li>'
                            . '<li><form method="POST" action="' . route('instructors.destroy', $id) . '">'
                            . csrf_field() . method_field('DELETE')
                            . '<button class="dropdown-item text-danger delete-confirm" type="submit" data-name="' . $name . '"><i class="fas fa-trash-alt me-2"></i>Delete</button>'
                            . '</form></li>';
                    }
                    return '<div class="dropdown">'
                        . '<button class="btn btn-sm btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Actions</button>'
                        . '<ul class="dropdown-menu dropdown-menu-end">'
                        . $actions . '</ul></div>';
                })
                ->only(['actions', 'instructor', 'department_name', 'assignment', 'email', 'phone', 'status_badge'])
                ->rawColumns(['assignment', 'status_badge', 'actions'])
                ->toJson();
        }

        return view('instructors.instructors');
    }

    public function fetchStudents(Request $request): JsonResponse
    {
        // Capture the search keyword from the request if provided
        $search = $request->input('search.value'); // This is the global search input

        $status = $request->status;

        $students = Student::with(['user', 'course', 'fleet', 'invoice', 'classroom', 'trainingLevel'])
            ->when($status === 'active', function ($query) {
                $query->where(function ($q) {
                    $q->whereNotNull('fleet_id')
                    ->orWhereNotNull('classroom_id');
                })->where('status', '!=', 'Finished');
            })
            ->when($status === 'unassigned', function ($query) {
                // Unassigned means no fleet or classroom assigned and not finished
                $query->whereNull('fleet_id')
                    ->whereNull('classroom_id')
                    ->where('status', '!=', 'Finished');
            })
            ->when($status === 'finished', function ($query) {
                $query->where('status', 'Finished');
            })
            ->orderBy('created_at', 'desc');

        if (Auth::user()->hasRole('instructor')) {

            $instructor = Auth::user()->instructor;

            if ($instructor->department) {
                $departmentName = $instructor->department->name;

                switch ($departmentName) {
                    case 'practical':
                        $fleetAssigned = Fleet::where('instructor_id', $instructor->id)->first();
                        if ($fleetAssigned) {
                            $students->where('fleet_id', $fleetAssigned->id);
                        } else {
                            throw new ModelNotFoundException(__('You are not allocated a car.'));
                        }
                        break;

                    case 'theory':
                        $classroomIds = $instructor->classrooms->pluck('id');
                        if ($classroomIds->isNotEmpty()) {
                            $students->whereIn('classroom_id', $classroomIds);
                        } else {
                            throw new ModelNotFoundException(__('You are not allocated a class room.'));
                        }
                        break;
                }
            }
        }

        // Apply the search filter to the 'fname', 'mname', and 'sname' columns
        if ($search) {
            $students->where(function($query) use ($search) {
                $query->where('fname', 'like', "%$search%")
                    ->orWhere('mname', 'like', "%$search%")
                    ->orWhere('sname', 'like', "%$search%")
                    ->orWhereHas('course', function($q) use ($search) {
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
                return $student->enrollment_status_label;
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
                $attendanceCount = $student->attendance ? $student->attendance->count() : 0;
                $courseDuration = $student->course->duration ?? 0;
                $percentage = ($courseDuration > 0) ? round(($attendanceCount / $courseDuration) * 100, 1) : 0;

                if ($percentage >= 100) {
                    return '<span class="badge bg-success">Completed</span>';
                } elseif ($percentage >= 50) {
                    return '<span class="badge bg-info">' . $percentage . '%</span>';
                } else {
                    return '<span class="badge bg-warning">' . $percentage . '%</span>';
                }
            })
            ->addColumn('course_status', function ($student) {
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
                $view = '<a class="dropdown-item" href="' . route('students.show', ['student' => $student->id]) . '">
                            <i class="fa fa-user"></i> View
                        </a>';

                $edit = '';
                $delete = '';
                $paymentReminder = '';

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

                $changeStatus = "<button
                                    class='dropdown-item change-status-btn'
                                    data-fname=\"" . e($student->fname) . "\"
                                    data-mname=\"" . e($student->mname) . "\"
                                    data-sname=\"" . e($student->sname) . "\"
                                    data-id=\"" . e($student->id) . "\"
                                    data-status=\"" . e($student->status) . "\">
                                        <i class='fas fa-toggle-on'></i> Change status
                                </button>";

                if (auth()->user()->can('manage system')) {
                    $edit = '<a class="dropdown-item" href="' . route('students.edit', ['student' => $student->id]) . '">
                                <i class="fa fa-pencil"></i> Edit
                            </a>';

                    $delete = '<form method="POST" action="' . route('students.destroy', ['student' => $student->id]) . '" style="display:inline;">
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
                            ' . $view . $edit . $paymentReminder . $delete . $changeStatus . '
                        </div>
                    </div>
                ';
            })
            ->rawColumns(['actions', 'full_name', 'attendance', 'balance', 'course_status']) // allow HTML in 'actions'
            ->make(true);
    }

    public function indexInstructors(Request $request)
    {
        // Validate the query parameters
        $validated = $request->validate([
            'status' => 'nullable|string|in:active,inactive',
            'department' => 'nullable|string',
        ]);

        // Apply filters dynamically
        $query = Instructor::with(['User', 'Lesson', 'Fleet']);

        if ($request->has('status')) {
            $query->where('status', $validated['status']);
        }

        $instructors = $query->whereHas('department', function($query) {
            $query->where('name', 'Theory');
        })->get(); // Adjust the number per page as needed

        return response()->json($instructors);
    }

    public function instructorOptions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'nullable|string|in:active,inactive',
            'department' => 'nullable|string',
        ]);
        $instructors = Instructor::query()
            ->whereHas('department', fn ($query) => $query->where('name', 'Theory'))
            ->when(!empty($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->get(['id', 'fname', 'sname']);

        return response()->json($instructors);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $district = District::get();
        $instructor = null;
        $departments = Department::get();
        return view('instructors.addinstructor', compact('district', 'departments', 'instructor'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StoreInstructorRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreInstructorRequest $request)
    {
        $messages = [
            'first_name.required'      => 'The "First name" field is required!',
            'sir_name.required'        => 'The "Surname" field is required!',
            'email.required'           => 'The "Email" field is required!',
            'email.unique'             => 'The "Email" is already in use!',
            'gender.required'          => 'The "Gender" field is required!',
            'date_of_birth.required'   => 'The "Date of Birth" field is required!',
            'date_of_birth.before'     => 'Instuctors age must be at least 18 years old!',
            'department.required'      => 'The "Department" field is required!',
            'department.exists'        => 'The selected "Department" is invalid!',
            'address.required'         => 'The "Address" field is required!',
            'district.required'        => 'The "District" field is required!',
            'phone.required'           => 'The "Phone" field is required!',
            'signature.required'       => 'The "Signature" field is required!',
            'signature.image'          => 'The "Signature" must be an image!',
            'signature.mimes'          => 'The "Signature" must be a file of type: jpeg, png, jpg, gif!',
            'signature.max'            => 'The "Signature" may not be greater than 2MB!',
        ];

        $this->validate($request, [
            'first_name'    => 'required',
            'sir_name'      => 'required',
            'email'         => 'required|unique:users',
            'address'       => 'required',
            'gender'        => 'required',
            'date_of_birth' => ['required', 'date', 'before:' . now()->subYears(18)->format('Y-m-d')],
            'district'      => 'required',
            'phone'         => 'required',
            'department'    => 'required|exists:departments,id',
            'paye'          => 'nullable|boolean',
            'pension_applicable' => 'nullable|boolean',
            'signature'     => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ], $messages);

        $post = $request->All();

        $district = havenUtils::selectDistrict($post['district']);

        $filename = null;
        if ($request->hasFile('signature')) {
            $filename = time() . '.' . $request->signature->extension();
            $request->signature->move(public_path('media/signatures'), $filename);
        }

        $instructor = new instructor;

        $instructor->fname = $post['first_name'];
        $instructor->sname = $post['sir_name'];
        $instructor->gender = $post['gender'];
        $instructor->phone = $post['phone'];
        $instructor->address = $post['address'];
        $status = $post['status'] ?? null;
        $instructor->status = is_string($status) && strcasecmp($status, 'contract ended') === 0 ? 'Contract ended' : $status;
        $instructor->date_of_birth = $post['date_of_birth'];
        $instructor->employment_date = $post['employment_date'] ?? null;
        $instructor->employment_type = $post['employment_type'] ?? null;
        $instructor->end_date = $post['end_date'] ?? null;
        $instructor->paye = (bool) ($post['paye'] ?? false);
        $instructor->pension_applicable = (bool) ($post['pension_applicable'] ?? false);
        $instructor->terms_of_employment = app(EmploymentTermsSanitizer::class)
            ->sanitize($post['terms_of_employment'] ?? null);
        $instructor->contract_signed = (bool) ($post['contract_signed'] ?? false);
        $instructor->contract_signed_at = $post['contract_signed_at'] ?? null;
        $instructor->bank_name = $post['bank_name'] ?? null;
        $instructor->bank_branch = $post['bank_branch'] ?? null;
        $instructor->bank_account_name = $post['bank_account_name'] ?? null;
        $instructor->bank_account_number = $post['bank_account_number'] ?? null;
        $instructor->bank_account_type = $post['bank_account_type'] ?? null;
        $instructor->district_id = $district;
        $instructor->department_id = $post['department'];
        $instructor->signature = $filename;

        $instructor->save();


        $user = new User;
        $user->name = $post['username'];
        $user->instructor_id = $instructor->id;
        $user->email = $post['email'];
        $user->password = Hash::make($post['password']);
        $user->save();

        $user->assignRole('instructor');

        return redirect()->route('instructors.index')->with('message', 'Instructor added!');
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Instructor  $instructor
     * @return \Illuminate\Http\Response
     */
    public function show($instructor, Request $request)
    {
        $instructor = Instructor::findOrFail($instructor);

        if ($request->ajax()) {
            $request->validate(['section' => 'required|in:attendances,chart']);

            if ($request->section === 'chart') {
                $request->validate(['month' => 'sometimes|required|date_format:Y-m']);
                $start = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $request->input('month', now()->format('Y-m')));
                $end = $start->copy()->addMonth();
                $attendances = $instructor->attendances()
                    ->where('attendance_date', '>=', $start)->where('attendance_date', '<', $end)
                    ->selectRaw('DATE(attendance_date) as day, COUNT(*) as total')
                    ->groupByRaw('DATE(attendance_date)')->pluck('total', 'day');
                $schedules = $instructor->schedules()
                    ->where('start_time', '>=', $start)->where('start_time', '<', $end)
                    ->selectRaw('DATE(start_time) as day, COUNT(*) as total')
                    ->groupByRaw('DATE(start_time)')->pluck('total', 'day');
                $labels = $attendances->keys()->merge($schedules->keys())->unique()->sort()->values();

                return response()->json([
                    'labels' => $labels,
                    'attendances' => $labels->map(fn ($day) => (int) $attendances->get($day, 0)),
                    'schedules' => $labels->map(fn ($day) => (int) $schedules->get($day, 0)),
                ]);
            }

            $search = trim((string) $request->input('search.value', ''));

            return DataTables::of($instructor->attendances()->with(['student', 'lesson'])->select('attendances.*'))
                ->makeHidden(['student', 'lesson'])
                ->filter(function ($query) use ($search) {
                    if ($search !== '') {
                        $query->where(function ($query) use ($search) {
                            $query->where('attendances.created_at', 'like', "%{$search}%")
                                ->orWhereHas('student', function ($student) use ($search) {
                                    $student->where('fname', 'like', "%{$search}%")
                                        ->orWhere('mname', 'like', "%{$search}%")
                                        ->orWhere('sname', 'like', "%{$search}%");
                                })
                                ->orWhereHas('lesson', fn ($lesson) => $lesson->where('name', 'like', "%{$search}%"));
                        });
                    }
                })
                ->editColumn('created_at', fn ($attendance) => $attendance->created_at?->toIso8601String())
                ->addColumn('student_name', fn ($attendance) => $attendance->student
                    ? trim(implode(' ', array_filter([
                        $attendance->student->fname, $attendance->student->mname, $attendance->student->sname,
                    ])))
                    : 'Unavailable')
                ->addColumn('lesson_name', fn ($attendance) => $attendance->lesson?->name ?? 'Unavailable')
                ->only(['created_at', 'student_name', 'lesson_name'])
                ->toJson();
        }

        $relations = [
            'user',
            'department',
            'fleet',
            'classrooms',
            'hrDepartment',
            'designation',
            'salaryGrade',
        ];
        $isOwnProfile = $request->user()->instructor_id
            && (string) $request->user()->instructor_id === (string) $instructor->id;
        $canManagePayroll = $request->user()->can('process payroll') || $request->user()->can('view payroll');
        if ($canManagePayroll || $isOwnProfile) {
            $relations['payrolls'] = function ($query) use ($canManagePayroll, $isOwnProfile) {
                $query->orderByDesc('payment_month');
                if ($isOwnProfile && !$canManagePayroll) {
                    $query->whereIn('status', ['Final', 'Paid']);
                }
            };
        }
        $instructor->load($relations);
        $activeStudents = $instructor->assignedStudents()->where('status', '!=', 'Finished')->count();
        $completedStudents = $instructor->assignedStudents()->where('status', 'Finished')->count();

        return view('instructors.viewinstructor', compact('instructor', 'activeStudents', 'completedStudents'));
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Instructor  $instructor
     * @return \Illuminate\Http\Response
     */
    public function instructorData($instructor)
    {
        $instructor = Instructor::with('Fleet.student.invoice', 'classrooms.students.invoice', 'attendances.student', 'attendances.lesson', 'Schedules')->findOrFail($instructor);
        return response()->json($instructor);
    }

    /**
     * Display own profile.
     *
     * @param  \App\Models\Instructor  $instructor
     * @return \Illuminate\Http\Response
     */
    public function showProfile()
    {
        return $this->show(auth()->user()->instructor_id, request());
    }

    /**
     * Display HRM self-service information for the authenticated staff member.
     */
    public function myHrm(Request $request)
    {
        $user = $request->user();
        abort_unless($user && ($user->instructor_id || $user->administrator_id), 403, 'Employee profile not found.');

        $isInstructor = (bool) $user->instructor_id;
        $employee = null;

        if ($isInstructor) {
            $employee = Instructor::with([
                'user',
                'department',
                'fleet',
                'classrooms',
                'hrDepartment',
                'designation',
                'salaryGrade',
                'payrolls' => fn ($query) => $query
                    ->whereIn('status', ['Final', 'Paid'])
                    ->orderByDesc('payment_month'),
            ])->findOrFail($user->instructor_id);
        } else {
            $employee = \App\Models\Administrator::with([
                'User',
                'hrDepartment',
                'designation',
                'salaryGrade',
                'payrolls' => fn ($query) => $query
                    ->whereIn('status', ['Final', 'Paid'])
                    ->orderByDesc('payment_month'),
            ])->findOrFail($user->administrator_id);
        }

        $leaveRequests = collect();
        $leaveRequests = collect();
        if (class_exists(\App\Models\LeaveRequest::class) && \Illuminate\Support\Facades\Schema::hasTable('leave_requests')) {
            $leaveRequests = \App\Models\LeaveRequest::query()
                ->with(['leaveType', 'reviewer'])
                ->where(function ($query) use ($isInstructor, $employee) {
                    if ($isInstructor) {
                        $query->where('instructor_id', $employee->id);
                    } else {
                        $query->where('administrator_id', $employee->id);
                    }
                })
                ->latest()
                ->get();
        }

        $leaveTypes = collect();
        if (class_exists(\App\Models\LeaveType::class) && \Illuminate\Support\Facades\Schema::hasTable('leave_types')) {
            $leaveTypes = \App\Models\LeaveType::query()->orderBy('name')->get();
        }

        $canRequestLeave = \Illuminate\Support\Facades\Schema::hasTable('leave_requests');

        return view('instructors.my-hrm', [
            'employee' => $employee,
            'instructor' => $isInstructor ? $employee : null,
            'leaveRequests' => $leaveRequests,
            'leaveTypes' => $leaveTypes,
            'isInstructorEmployee' => $isInstructor,
            'canRequestLeave' => $canRequestLeave,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Instructor  $instructor
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $instructor = Instructor::with(['User', 'salaryGrade'])->findOrFail($id);
        $district = district::get();
        $departments = Department::get();
        $hrDepartments = auth()->user()->can('process payroll')
            ? \App\Models\HrDepartment::orderBy('name')->get()
            : collect();
        $designations = auth()->user()->can('process payroll')
            ? \App\Models\Designation::orderBy('name')->get()
            : collect();
        $salaryGrades = auth()->user()->can('process payroll')
            ? SalaryGrade::orderBy('code')->get()
            : collect();
        return view('instructors.editinstructor', compact('instructor', 'district', 'departments', 'hrDepartments', 'designations', 'salaryGrades'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdateInstructorRequest  $request
     * @param  \App\Models\Instructor  $instructor
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateInstructorRequest $request, Instructor $instructor)
    {
        if (!$instructor->exists) {
            $instructor = Instructor::findOrFail($request->input('instructor_id'));
        }
        $request->merge(['instructor_id' => $instructor->id]);

        $messages = [
            'first_name.required'      => 'The "First name" field is required!',
            'sir_name.required'        => 'The "Surname" field is required!',
            'email.required'           => 'The "Email" field is required!',
            'email.unique'             => 'The "Email" is already in use!',
            'gender.required'          => 'The "Gender" field is required!',
            'date_of_birth.required'   => 'The "Date of Birth" field is required!',
            'date_of_birth.before'     => 'Instructors age must be at least 18 years old!',
            'department.required'      => 'The "Department" field is required!',
            'department.exists'        => 'The selected "Department" is invalid!',
            'address.required'         => 'The "Address" field is required!',
            'district.required'        => 'The "District" field is required!',
            'phone.required'           => 'The "Phone" field is required!',
            'signature.image'          => 'The "Signature" must be an image!',
            'signature.mimes'          => 'The "Signature" must be a file of type: jpeg, png, jpg, gif!',
            'signature.max'            => 'The "Signature" may not be greater than 2MB!',
        ];

        $directory = config('bank_directory', []);
        $bankName = $request->input('bank_name');
        $branchNames = is_string($bankName) && isset($directory[$bankName])
            ? array_keys($directory[$bankName]['branches'] ?? [])
            : [];

        $this->validate($request, [
            'first_name'    => 'required',
            'sir_name'      => 'required',
            'email'          => 'required|unique:users,email,' . $instructor->user->id,
            'address'       => 'required',
            'gender'        => 'required',
            'date_of_birth' => ['required', 'date', 'before:' . now()->subYears(18)->format('Y-m-d')],
            'employment_date' => ['nullable', 'date'],
            'employment_type' => ['nullable', Rule::in(['Full time', 'Contract', 'Part-time'])],
            'end_date' => ['nullable', 'date'],
            'terms_of_employment' => ['nullable', 'string'],
            'contract_signed' => ['nullable', 'boolean'],
            'contract_signed_at' => ['nullable', 'date'],
            'paye' => ['nullable', 'boolean'],
            'pension_applicable' => ['nullable', 'boolean'],
            'district'      => 'required',
            'phone'         => 'required',
            'department'    => 'required|exists:departments,id',
            'status'        => 'required|in:active,pending,suspended,Contract ended,contract ended',
            'signature'     => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'bank_name' => ['nullable', 'string', Rule::in(array_keys($directory)), 'required_with:bank_branch,bank_account_name,bank_account_number,bank_account_type'],
            'bank_branch' => ['nullable', 'string', Rule::in($branchNames), 'required_with:bank_name,bank_account_name,bank_account_number,bank_account_type'],
            'bank_account_name' => 'nullable|string|max:255',
            'bank_account_number' => 'nullable|string|max:100',
            'bank_account_type' => 'nullable|string|max:100',
        ], $messages);

        $post = $request->all();
        $user = $instructor->user;
        if ($post['email'] !== $user->email || !empty($post['password'])) {
            abort_unless($request->user()->can('manage instructor accounts'), 403);
        }
        if ($instructor->department_id != $post['department']) {
            if ($instructor->fleet()->exists()) {
                abort_unless($request->user()->can('edit fleet'), 403);
            }
            if ($instructor->classrooms()->exists()) {
                abort_unless($request->user()->can('edit classrooms'), 403);
            }
        }

        $district = havenUtils::selectDistrict($post['district']);

        if ($request->hasFile('signature')) {
            $filename = time() . '.' . $request->signature->extension();
            $request->signature->move(public_path('media/signatures'), $filename);
        }

        // Update instructor data
        $instructor->fname = $post['first_name'];
        $instructor->sname = $post['sir_name'];
        $instructor->gender = $post['gender'];
        $instructor->phone = $post['phone'];
        $instructor->address = $post['address'];
        $status = $post['status'] ?? null;
        $instructor->status = is_string($status) && strcasecmp($status, 'contract ended') === 0 ? 'Contract ended' : $status;
        $instructor->date_of_birth = $post['date_of_birth'];
        if ($request->exists('employment_date')) {
            $instructor->employment_date = $post['employment_date'] ?? null;
        }
        if ($request->exists('employment_type')) {
            $instructor->employment_type = $post['employment_type'] ?? null;
        }
        if ($request->exists('end_date')) {
            $instructor->end_date = $post['end_date'] ?? null;
        }
        if ($request->exists('paye')) {
            $instructor->paye = (bool) ($post['paye'] ?? false);
        }
        if ($request->exists('pension_applicable')) {
            $instructor->pension_applicable = (bool) ($post['pension_applicable'] ?? false);
        }
        if ($request->exists('terms_of_employment')) {
            $instructor->terms_of_employment = app(EmploymentTermsSanitizer::class)
                ->sanitize($post['terms_of_employment'] ?? null);
        }
        if ($request->exists('contract_signed')) {
            $instructor->contract_signed = (bool) ($post['contract_signed'] ?? false);
        }
        if ($request->exists('contract_signed_at')) {
            $instructor->contract_signed_at = $post['contract_signed_at'] ?? null;
        }
        if ($request->exists('bank_name') || $request->exists('bank_branch')) {
            $instructor->bank_name = $post['bank_name'] ?? null;
            $instructor->bank_branch = $post['bank_branch'] ?? null;
        }
        foreach (['bank_account_name', 'bank_account_number', 'bank_account_type'] as $field) {
            if ($request->exists($field)) {
                $instructor->{$field} = $post[$field] ?? null;
            }
        }
        $instructor->district_id = $district;
        if ($instructor->department_id != $post['department']) {
            DB::transaction(function () use ($instructor) {

                // Unassign fleet (if exists)
                if ($instructor->fleet) {
                    $instructor->fleet()->update([
                        'instructor_id' => null
                    ]);
                }

                // Unassign all classrooms in one query
                $instructor->classrooms()->detach();
            });
        }

        $instructor->department_id = $post['department'];

        if ($request->user()->can('process payroll')
            && ($request->exists('hr_department_id') || $request->exists('basic_salary') || $request->exists('designation_id') || $request->exists('salary_grade_id'))) {
            $hrm = $request->validate([
                'hr_department_id' => ['nullable', Rule::exists('hr_departments', 'id')->whereNull('deleted_at')],
                'designation_id' => ['nullable', Rule::exists('designations', 'id')->whereNull('deleted_at')],
                'salary_grade_id' => ['nullable', Rule::exists('salary_grades', 'id')->whereNull('deleted_at')],
                'basic_salary' => 'nullable|numeric|min:0',
            ]);
            if (!empty($hrm['designation_id'])) {
                $designation = Designation::findOrFail($hrm['designation_id']);
                $departmentId = $request->exists('hr_department_id')
                    ? ($hrm['hr_department_id'] ?? null)
                    : $instructor->hr_department_id;
                $isUnchangedAssignment = $designation->id === $instructor->designation_id
                    && $departmentId === $instructor->hr_department_id;

                if ($designation->hr_department_id !== $departmentId && !$isUnchangedAssignment) {
                    throw ValidationException::withMessages([
                        'designation_id' => 'The selected designation does not belong to the selected HR department.',
                    ]);
                }
            }
            if ($request->exists('hr_department_id')) {
                $instructor->hr_department_id = $hrm['hr_department_id'] ?? null;
            }
            if ($request->exists('designation_id')) {
                $instructor->designation_id = $hrm['designation_id'] ?? null;
            }
            if ($request->exists('salary_grade_id')) {
                $instructor->salary_grade_id = $hrm['salary_grade_id'] ?? null;
            }
            if ($request->exists('basic_salary')) {
                $instructor->basic_salary = $hrm['basic_salary'] ?? null;
            }
        }

        if($filename ?? false){
            $instructor->signature = $filename;
        }


        $instructor->save();

        // Update associated user
        $user->email = $post['email'];
        if (!empty($post['password'])) {
            $user->password = Hash::make($post['password']);
        }

        $user->save();
        Alert::toast('Instructor updated!', 'success');

        return redirect()->route('instructors.index')->with('message', 'Instructor updated!');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Instructor  $instructor
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $instructor = Instructor::findOrFail($id);

        // Check if the instructor exists
        if ($instructor) {
            // Store the instructor's name for alert
            $instructorName = $instructor->fname . " " . $instructor->sname;

            // Start a database transaction to ensure consistency
            DB::beginTransaction();

            try {
                // Delete related users with the instructor_id
                User::where('instructor_id', $id)->delete();

                // Delete the instructor record
                $instructor->delete();

                // Commit the transaction
                DB::commit();

                // Show success message
                Alert::toast('Instructor ' . $instructorName . ' deleted', 'success');
            } catch (\Exception $e) {
                // Rollback in case of error
                DB::rollBack();

                // Log the error for debugging
                Log::error('Error deleting instructor: ' . $e->getMessage());

                // Show error message
                Alert::toast('Failed to delete instructor. Please try again later.', 'error');
            }
        } else {
            // Show error message if instructor not found
            Alert::toast('Instructor not found', 'error');
        }

        // Redirect to the instructors page
        return redirect()->route('instructors.index');
    }

    public function instructorSearch(Request $request)
    {
        $datas = Instructor::select("fname", "sname")
            ->where("fname","LIKE","%{$request->instructor}%")
            ->orWhere("sname","LIKE","%{$request->instructor}%")
            ->get();

        $dataModified = array();

        foreach ($datas as $instructor){
           $dataModified[] = $instructor->fname.' '.$instructor->sname;
         }

        return response()->json($dataModified);
    }
}
