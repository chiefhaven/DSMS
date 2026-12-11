<?php

namespace App\Http\Controllers;

use App\Jobs\SendSmsMessage;
use GuzzleHttp\Client;
use RealRashid\SweetAlert\Facades\Alert;
use App\Models\Student;
use App\Models\User;
use App\Models\notification_template;
use App\Notifications\StudentTemplateEmailNotification;
use App\Models\Setting;
use App\Services\StudentNotificationTemplateCatalog;
use App\Services\StudentNotificationTemplateService;
use Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class NotificationController extends Controller
{
    private const NOTIFICATION_CATEGORY_KEYWORDS = [
        'Support' => ['ticket'],
        'Students' => ['student', 'invoice', 'enrollment', 'account', 'trn'],
        'Expenses' => ['expense'],
        'Payments' => ['payment'],
        'Payroll' => ['payroll', 'payslip'],
        'Attendance' => ['attendance'],
        'Leave' => ['leave'],
        'Fleet' => ['fleet', 'vehicle'],
        'MaLTIS Lesson' => ['maltis'],
        'Lessons' => ['lesson', 'schedule'],
    ];

    private const NOTIFICATION_CATEGORY_DISPLAY_ORDER = [
        'Students',
        'Expenses',
        'Payments',
        'Payroll',
        'Attendance',
        'Leave',
        'Fleet',
        'MaLTIS Lesson',
        'Lessons',
        'Support',
        'Other',
    ];

    private const NOTIFICATION_CATEGORY_ACCESS = [
        'Students' => [
            'permissions' => [
                'view students',
                'view all students',
                'view student',
                'create students',
                'Enroll students',
                'view invoices',
                'view own invoices',
                'review invoices',
                'approve invoices',
            ],
            'roles' => ['student'],
        ],
        'Expenses' => [
            'permissions' => [
                'view expenses',
                'create expenses',
                'edit expenses',
                'review expenses',
                'approve expenses',
                'view expense types',
                'view expense payments',
                'record expense payments',
                'view own fee payments',
            ],
            'roles' => [],
        ],
        'Payments' => [
            'permissions' => [
                'view fee payments',
                'view all fee payments',
                'view own fee payments',
                'record fee payments',
                'review fee payments',
                'approve fee payments',
                'view expense payments',
                'record expense payments',
                'view instructor payments',
                'process instructor payments',
            ],
            'roles' => ['student'],
        ],
        'Payroll' => [
            'permissions' => [
                'view payroll',
                'process payroll',
                'review payroll',
                'access payslip',
            ],
            'roles' => ['instructor'],
        ],
        'Attendance' => [
            'permissions' => [
                'view attendances',
                'view all attendances',
                'record attendances',
                'create attendances',
                'edit attendances',
                'view bulk attendances',
                'create bulk attendances',
                'edit bulk attendances',
                'download attendance reports',
            ],
            'roles' => ['student', 'instructor'],
        ],
        'Leave' => [
            'permissions' => [
                'view leaves',
                'manage leave types',
                'review leave requests',
            ],
            'roles' => ['instructor'],
        ],
        'Fleet' => [
            'permissions' => [
                'view fleet',
                'create fleet',
                'edit fleet',
                'delete fleet',
                'view vehicle locations',
                'record vehicle locations',
                'approve fleet updates',
                'receive fleet due notifications',
            ],
            'roles' => ['instructor'],
        ],
        'MaLTIS Lesson' => [
            'permissions' => [
                'create maltis lesson records',
                'edit maltis lesson records',
                'delete maltis lesson records',
                'review maltis lesson records',
                'approve maltis lesson records',
            ],
            'roles' => ['student', 'instructor'],
        ],
        'Lessons' => [
            'permissions' => [
                'view lessons',
                'create lessons',
                'edit lessons',
                'view schedules',
                'create schedules',
                'edit schedules',
            ],
            'roles' => ['student', 'instructor'],
        ],
        'Support' => [
            'permissions' => [
                'view student tickets',
                'view all student tickets',
                'view student ticket summaries',
                'manage student tickets',
                'create student tickets',
                'reply to student tickets',
                'close student tickets',
                'reopen student tickets',
                'assign student tickets',
            ],
            'roles' => ['student'],
        ],
    ];

    public function __construct()
    {
        $this->middleware('permission:send balance reminders')->only('balanceSMS');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $user = Auth::user();
        $notificationCategories = $this->availableNotificationCategories($user);

        return view('notifications/notifications', [
            'notificationCategories' => $notificationCategories,
            'notificationCounts' => $this->notificationCounts($user, $notificationCategories),
        ]);
    }

    private function availableNotificationCategories(User $user): array
    {
        return array_values(array_filter(
            self::NOTIFICATION_CATEGORY_DISPLAY_ORDER,
            function (string $category) use ($user): bool {
                if ($category === 'Other') {
                    return true;
                }

                $access = self::NOTIFICATION_CATEGORY_ACCESS[$category];

                return $user->hasAnyRole(['superAdmin', 'Super-Admin'])
                    || $user->hasAnyRole($access['roles'])
                    || $user->hasAnyPermission($access['permissions']);
            }
        ));
    }

    private function notificationCounts(User $user, array $categories): array
    {
        $counts = [
            'all' => $user->notifications()->count(),
            'unread' => $user->unreadNotifications()->count(),
        ];

        foreach ($categories as $category) {
            $query = $user->notifications()->whereNull('read_at');
            $this->applyNotificationCategoryFilter($query, $category);
            $counts[$category] = $query->count();
        }

        return $counts;
    }


    /**
     * Display a listing of notifications.
     *
     * @return \Illuminate\Http\Response
     */
    public function loadNotifications(Request $request)
    {
        $user = Auth::user();
        $availableCategories = $this->availableNotificationCategories($user);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'unread' => ['sometimes', 'boolean'],
            'category' => ['sometimes', 'string', Rule::in(array_merge(
                ['all'],
                $availableCategories
            ))],
        ]);

        $page = $validated['page'] ?? 1;
        $category = $validated['category'] ?? 'all';

        // Define how many per page
        $perPage = 10;

        // Use the notifications relationship with pagination
        $query = $user->notifications()->orderBy('created_at', 'desc');
        if ($category !== 'all') {
            $this->applyNotificationCategoryFilter($query, $category);
        }
        if (filter_var($validated['unread'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereNull('read_at');
        }
        $notifications = $query->paginate($perPage, ['*'], 'page', $page);

        $items = collect($notifications->items())->map(function ($notification) {
            $data = $notification->data;
            if (isset($data['url'])) {
                $data['url'] = $this->relativeNotificationUrl($data['url']);
                $notification->data = $data;
            }

            $notification->category = $this->notificationCategory($notification);

            return $notification;
        });

        return response()->json($items);
    }

    private function applyNotificationCategoryFilter($query, string $category): void
    {
        $excludedKeywords = [];

        foreach (self::NOTIFICATION_CATEGORY_KEYWORDS as $currentCategory => $keywords) {
            if ($currentCategory === $category) {
                $query->where(function ($matchesCategory) use ($keywords) {
                    foreach ($keywords as $keyword) {
                        $pattern = '%' . $keyword . '%';
                        $matchesCategory->orWhere('type', 'like', $pattern)
                            ->orWhere('data->type', 'like', $pattern);
                    }
                });
                break;
            }

            $excludedKeywords = array_merge($excludedKeywords, $keywords);
        }

        foreach ($excludedKeywords as $keyword) {
            $pattern = '%' . $keyword . '%';
            $query->where(function ($doesNotMatch) use ($pattern) {
                $doesNotMatch->where('type', 'not like', $pattern)
                    ->where(function ($dataDoesNotMatch) use ($pattern) {
                        $dataDoesNotMatch->whereNull('data->type')
                            ->orWhere('data->type', 'not like', $pattern);
                    });
            });
        }

    }

    private function notificationCategory($notification): string
    {
        $data = $notification->data;
        $source = Str::lower(($data['type'] ?? '') . ' ' . class_basename($notification->type));

        foreach (self::NOTIFICATION_CATEGORY_KEYWORDS as $category => $keywords) {
            if (Str::contains($source, $keywords)) {
                return $category;
            }
        }

        return 'Other';
    }



    /**
     * Update the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function updateSMSTemplates()
    {

    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function createSMSTemplate()
    {
        $templates = notification_template::get();
        return view('sms_templates', compact('templates'));
    }


    /**
     * Send the sms.
     *
     * @return \Illuminate\Http\Response
     */
    public function sendSMS($sms_body, $destination)
    {
        try {

            $destination = preg_replace('/\D/', '', $destination); // Remove non-numeric characters

            // If the number doesn't already start with 265, add it
            if (!str_starts_with($destination, '265')) {
                // Remove leading 0 if present
                $destination = ltrim($destination, '0');
                $destination = '265' . $destination;
            }

            $apiResponse = Http::withHeaders([
                'Authorization' => config('services.smsApi.token'),
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
            ])->post(config('services.smsApi.url') . '/sms/send', [
                'message'    => $sms_body,
                'type'       => 'plain',
                'sender_id'  => config('services.smsApi.from'),
                'recipient' => $destination,
            ]);

            if ($apiResponse->failed()) {
                Log::error("SMS Failed: " . $apiResponse->body());
                return [
                    'statusCode' => $apiResponse->status(),
                    'message'    => 'SMS sending failed',
                    'error'      => $apiResponse->body(),
                ];
            }

            Log::info("SMS Sent: " . $apiResponse->body());

            return [
                'statusCode' => $apiResponse->status(),
                'message'    => 'SMS sent successfully',
                'data'       => $apiResponse->json(),
            ];
        } catch (\Exception $e) {
            Log::error("SMS Exception: " . $e->getMessage());

            return [
                'statusCode' => 500,
                'message'    => 'Exception while sending SMS',
                'error'      => $e->getMessage(),
            ];
        }
    }

    // Send SMS for enrollment, payments, and balance reminders
    public function balanceSMS($studentId, $type)
    {
        $type = StudentNotificationTemplateCatalog::normalizeLegacySmsType((string) $type);
        $student = Student::with(['user', 'invoice', 'course'])->find($studentId);

        if (!$student) {
            Alert::toast('Student not found', 'error');
            return back();
        }

        $variables = [
            "first_name"    => $student->fname ?? '',
            "middle_name"   => $student->mname ?? '',
            "sir_name"      => $student->sname ?? '',
        ];

        if ($type !== 'New-registration') {
            $invoice = $student->invoice;
            if (!$invoice) {
                Alert::toast('No invoice found for this student', 'error');
                return back();
            }

            $balance = (float) $invoice->invoice_balance;
            if ($type === 'Balance' && $balance <= 0) {
                Alert::toast('No outstanding balance to remind.', 'info');
                return back();
            }

            $variables += [
                'invoice_total' => number_format($invoice->invoice_total, 2),
                'invoice_paid' => number_format($invoice->invoice_amount_paid, 2),
                'balance' => number_format($invoice->invoice_balance, 2),
                'due_date' => $invoice->invoice_payment_due_date
                    ? $invoice->invoice_payment_due_date->format('j F, Y')
                    : 'N/A',
                'course_name' => $student->course->name ?? 'N/A',
            ];
        }

        $definition = StudentNotificationTemplateCatalog::definitions()[$type] ?? null;
        if (!$definition || !in_array('sms', $definition['channels'], true)) {
            Alert::toast('SMS template not found', 'error');
            return back();
        }

        $smsBody = app(StudentNotificationTemplateService::class)->renderSms(
            $type,
            $definition['body_default'] ?? '',
            $variables
        );

        $smsQueued = false;
        if (!empty($student->phone)) {
            try {
                SendSmsMessage::dispatch($smsBody, $student->phone)
                    ->onConnection('database')
                    ->afterCommit();
                $smsQueued = true;
            } catch (Throwable $exception) {
                Log::error('Student template SMS could not be queued.', [
                    'student_id' => $student->id,
                    'template_type' => $type,
                    'exception' => get_class($exception),
                ]);
            }
        } else {
            Log::warning('Student template SMS could not be queued: phone number missing.', [
                'student_id' => $student->id,
                'template_type' => $type,
            ]);
        }

        $emailRequired = in_array('email', $definition['channels'], true);
        $emailQueued = !$emailRequired || $this->queueStudentTemplateEmail($student, $type, $variables);
        $allQueued = $smsQueued && $emailQueued;

        if ($type === 'Balance' && $allQueued) {
            $message = 'Balance reminder sent';
        } elseif ($emailRequired) {
            $message = match (true) {
                $allQueued => 'SMS and email notifications queued successfully.',
                $smsQueued => 'SMS queued, but the student email could not be queued.',
                $emailQueued => 'Email queued, but SMS could not be queued.',
                default => 'SMS and email notifications could not be queued.',
            };
        } else {
            $message = $smsQueued
                ? 'SMS sent successfully'
                : 'SMS could not be queued.';
        }

        Alert::toast($message, $allQueued || (!$emailRequired && $smsQueued) ? 'success' : 'warning');

        return back();
    }

    private function queueStudentTemplateEmail(Student $student, string $type, array $variables): bool
    {
        $user = $student->user;
        if (!$user || !filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Student template email could not be queued: valid student email missing.', [
                'student_id' => $student->id,
                'template_type' => $type,
            ]);
            return false;
        }

        $definition = StudentNotificationTemplateCatalog::definitions()[$type] ?? null;
        if (!$definition || !in_array('email', $definition['channels'], true)) {
            Log::error('Student email template is not defined.', [
                'student_id' => $student->id,
                'template_type' => $type,
            ]);
            return false;
        }

        try {
            $templateData = array_change_key_case($variables, CASE_UPPER);
            $templateBody = implode("\n\n", array_filter([
                $definition['email_greeting'] ?? '',
                $definition['email_intro'] ?? '',
                $definition['email_outro'] ?? '',
                $definition['email_salutation'] ?? '',
            ], static fn (string $part): bool => trim($part) !== ''));
            $templates = app(StudentNotificationTemplateService::class);
            $subject = $templates->render($definition['email_subject'] ?? '', $templateData);
            $body = $templates->render($templateBody, $templateData);

            $user->notify(new StudentTemplateEmailNotification($type, $subject, $body, $templateData));
        } catch (Throwable $exception) {
            Log::error('Student template email could not be queued.', [
                'student_id' => $student->id,
                'template_type' => $type,
                'exception' => get_class($exception),
            ]);

            return false;
        }

        return true;
    }

    public function announcementSMS(){

    }

    public function generalSMS($student, string $type): \Illuminate\Http\RedirectResponse
    {
        $destination = $student->phone;

        $student = Student::with([
            'classroom',
            'user',
            'invoice',
            'course.lessons',
            'attendance.lesson',
            'fleet.instructor',
        ])->find($student->id);

        if (!$student || !$student->course) {
            Alert::toast('Student or course not found', 'error');
            return back();
        }

        $user        = Auth::user();
        $attendances = $student->attendance;

        $lessonDeptId = $student->attendance->last()?->lesson?->department_id ?: null;
        $userDeptId   = $user->instructor?->department_id ?: null;

        $isFilteredInstructor = $user->hasRole('instructor')
            && $userDeptId !== null
            && $lessonDeptId !== null
            && $userDeptId === $lessonDeptId;

        $lessons = $student->course->lessons;

        $attendanceRequired = $isFilteredInstructor
            ? (int) $lessons->where('department_id', $lessonDeptId)->sum('pivot.lesson_quantity')
            : (int) $lessons->sum('pivot.lesson_quantity');

        Log::info('Attendance calculation', [
            'is_filtered_instructor' => $isFilteredInstructor,
            'lesson_department_id' => $lessonDeptId,
            'user_department_id' => $userDeptId,
            'attendance_required' => $attendanceRequired,
            'total_lessons' => $lessons->count(),
            'lessons' => $lessons,
        ]);

        $attendanceCount   = $attendances->count();
        $attendance_balance = $attendanceRequired - $attendanceCount;

        Log::info('Attendance summary', [
            'required'  => $attendanceRequired,
            'count'     => $attendanceCount,
            'balance'   => $attendance_balance,
            'student_id' => $student->id,
        ]);

        $attendanceLatest = $attendances->isNotEmpty()
            ? $attendances->sortByDesc('created_at')->first()->created_at->format('Y-m-d H:i:s')
            : '';

        $fleet     = $student->fleet;
        $classRoom = $student->classroom;
        $instructor = $fleet?->instructor;

        $variables = [
            'first_name'                => $student->fname  ?? '',
            'middle_name'               => $student->mname  ?? '',
            'sir_name'                  => $student->sname  ?? '',
            'total_attendance_entered'  => $attendanceCount,
            'attendance_balance'        => $attendance_balance,
            'total_required_attendance' => $attendanceRequired,
            'attendance_date'           => $attendanceLatest,
            'car_assigned'              => $fleet
                ? "{$fleet->car_brand_model}, {$fleet->car_registration_number}"
                : '',
            'class_room_assigned'       => $classRoom
                ? "{$classRoom->name}, {$classRoom->location}"
                : '',
            'instructor'                => $instructor
                ? "{$instructor->fname} {$instructor->mname} {$instructor->sname}, {$instructor->phone}"
                : '',
        ];

        $definition = StudentNotificationTemplateCatalog::definitions()[$type] ?? null;
        if (!$definition || !in_array('sms', $definition['channels'], true)) {
            Alert::toast("SMS template '{$type}' not found", 'error');
            return back();
        }

        $body = app(StudentNotificationTemplateService::class)->renderSms(
            $type,
            $definition['body_default'] ?? '',
            $variables
        );

        SendSmsMessage::dispatch($body, $destination)
            ->onConnection('database')
            ->afterCommit();

        $emailQueued = $this->queueStudentTemplateEmail($student, $type, $variables);
        Alert::toast(
            $emailQueued
                ? 'SMS sent successfully'
                : 'SMS sent successfully, but the student email could not be queued.',
            $emailQueued ? 'success' : 'warning'
        );

        return back();
    }

    public function markAsRead(Request $request, $notificationId)
    {
        // Find the notification by ID
        $notification = Auth::user()->notifications()->findOrFail($notificationId);

        // Mark the notification as read
        $notification->markAsRead();

        if($request->api)
        {
            return response()->json(['status' => 'read']);
        }

        // Redirect to the URL stored in the notification data
        return redirect($this->relativeNotificationUrl($notification->data['url'] ?? null) ?? '/');
    }

    private function relativeNotificationUrl(?string $url): ?string
    {
        if (!$url) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        $appHost = parse_url(config('app.url'), PHP_URL_HOST);
        $urlHost = $parts['host'] ?? null;

        $internalHosts = array_filter([$appHost, request()->getHost()]);
        if ($urlHost && !collect($internalHosts)->contains(
            fn ($host) => strcasecmp($urlHost, $host) === 0
        )) {
            return $url;
        }

        $path = $parts['path'] ?? '/';
        if (str_starts_with($path, '//')) {
            return null;
        }

        return $path
            . (isset($parts['query']) ? '?' . $parts['query'] : '')
            . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }

    public function markAllRead()
    {
        $user = Auth::user();
        $user->unreadNotifications->markAsRead();

        Alert::toast('All notifications marked as read.', 'success');

        return back()->with('status', 'All notifications marked as read.');
    }
}
