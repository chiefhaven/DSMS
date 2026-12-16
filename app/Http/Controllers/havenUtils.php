<?php
    namespace App\Http\Controllers;

    use App\Models\Invoice;
    use App\Models\Course;
    use App\Models\Fleet;
    use App\Models\Student;
    use App\Models\Instructor;
    use App\Models\District;
    use App\Models\Lesson;
    use App\Models\Attendance;
    use App\Models\ExpenseTypeOption;
    use App\Models\PaymentMethod;
    use App\Models\InvoiceSetting;
use App\Models\licenceClass;
use App\Models\TrainingLevel;
    use Carbon\Carbon;
    use SimpleSoftwareIO\QrCode\Facades\QrCode;
    use Auth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class havenUtils extends Controller
{
    static function student($studentName){

        $parts = preg_split('/\s+/', trim($studentName));

        return Student::when(count($parts) >= 1, fn ($q) => $q->where('fname', $parts[0]))
            ->when(count($parts) === 2, fn ($q) => $q->where('sname', $parts[1]))
            ->when(count($parts) >= 3, fn ($q) => $q->where('mname', $parts[1])
                                                ->where('sname', $parts[2]))
            ->first();

    }

    public static function studentProgress($studentId, $asJson = false)
    {
        // Validate
        if (empty($studentId)) {
            return $asJson
                ? response()->json(['error' => 'Invalid student ID'], 400)
                : 0;
        }

        // Fetch student with attendance and course lessons
        $student = Student::with(['attendance', 'course.lessons'])->find($studentId);

        if (!$student || !$student->course) {
            return $asJson
                ? response()->json(['error' => 'Student or course not found'], 404)
                : 0;
        }

        // Count lessons attended
        $lessonsCount = $student->attendance
            ? $student->attendance->groupBy('lesson_id')->map->count()
            : collect();

        $lessons = $student->course->lessons->map(function ($lesson) use ($lessonsCount) {
            $lesson->attended = $lessonsCount->get($lesson->id, 0);
            return $lesson;
        });

        $totalLessons = $lessons->count();
        $attendedLessons = $lessons->filter(fn($lesson) => $lesson->attended > 0)->count();

        $progressPercentage = $totalLessons > 0
            ? round(($attendedLessons / $totalLessons) * 100, 2)
            : 0;

        // Return either JSON or raw percentage
        if ($asJson) {
            return response()->json([
                'student' => "{$student->fname} {$student->sname}",
                'course' => $student->course->name,
                'progress_percentage' => $progressPercentage,
                'total_lessons' => $totalLessons,
                'attended_lessons' => $attendedLessons,
            ]);
        }

        return $progressPercentage;
    }


    public function getLessons(){
        $lessons = Lesson::get();
        return response()->json($lessons);
    }

    public function autocompleteLessonSearch(Request $request){
        // Retrieve the search term from the request
        $searchTerm = $request->input('search');

        if (empty($searchTerm)) {
            // Return an empty JSON response if no input is provided
            return response()->json([]);
        }

        // Fetch lessons matching the search term
        $datas = \DB::table('lessons')
            ->where('name', 'LIKE', "%{$searchTerm}%")
            ->orWhere('description', 'LIKE', "%{$searchTerm}%")
            ->get();

        return response()->json($datas);
    }


    static function studentID_InvoiceNumber($invoiceNumber){

            $invoice = Invoice::where('invoice_number', $invoiceNumber)->first();
            return $invoice;

    }

    static function instructorID($instructorName){

        $instructor_name = explode(" ", $instructorName);

        $instructor = Instructor::where('fname', $instructor_name[0])->where('sname',$instructor_name[1])->firstOrFail();
        return $instructor->id;
    }


    static function courseID($courseName){

        $course = Course::where('name', $courseName)->firstOrFail();
        return $course->id;
    }

    static function trainingLevelID($trainingName){
        $trainingLevel = TrainingLevel::where('name', $trainingName)->first();
        return $trainingLevel->id;
    }

    static function invoiceDiscountedPrice($courseName, $discount){

        $course = Course::where('name', $courseName)->firstOrFail();
        $discount = $discount;
        $total_price = $course->price - $discount;
        return $total_price;
    }

    static function coursePrice($courseName){

        $course = Course::where('name', $courseName)->firstOrFail();
        return $course->price;
    }



    static function invoiceTotal($courseName, $invoiceDiscount){

        $course = Course::where('name', $courseName)->firstOrFail();

        $invoiceTotal = $course->price-$invoiceDiscount;
        return $invoiceTotal;
    }

    static function invoiceBalance($paidAmount, $invoiceTotal){

        $invoiceBalance = $invoiceTotal - $paidAmount;
        return $invoiceBalance;
    }

    static function invoicePaid($invoiceNumber, $paid_amount){

        $invoicePaid = Invoice::find($invoiceNumber)->invoice_amount_paid + $paid_amount;
        return $invoicePaid;
    }


    static function selectDistrict($district){

        $district = District::where('name', $district)->firstOrFail();
        return $district->id;
    }

    static function lessonID($lessonName){

        $lesson = Lesson::where('name', $lessonName)->firstOrFail();
        return $lesson->id;
    }

    static function attendancePercent($studentID){
        $course_id = Student::where('id', $studentID)->value('course_id');

        $attendanceCount = 0;
        $attendancePercent = 0;

        if (!is_null($course_id)) {
            $courseDuration = self::courseDuration($course_id);
            $attendanceCount = Attendance::where('student_id', $studentID)->count();

            if ($attendanceCount > 0 && $courseDuration > 0) {
                $attendancePercent = ($attendanceCount / $courseDuration) * 100;
            }
        }

        return [
            'attendancePercent' => number_format((int)$attendancePercent),
            'attendanceCount' => $attendanceCount
        ];
    }


    //check for course Duration a students is enrolled in based on current invoice
    static function courseDuration($course_id)
    {
        $course = Course::where('id', $course_id)->with('lessons')->first();

        if (!$course) return 0;

        if (Auth::user()->hasRole('instructor') && Auth::user()->instructor?->department_id !== null) {
            return $course->lessons
                ->filter(fn($lesson) => $lesson->department_id === Auth::user()->instructor->department_id)
                ->sum(fn($lesson) => $lesson->pivot->lesson_quantity);
        }

        return $course->lessons->sum(fn($lesson) => $lesson->pivot->lesson_quantity);
    }

    //check for course Duration a students is enrolled in based on current invoice
    public static function totalAttendancePerDepartment($student_id)
    {
        $user = Auth::user();

        $departmentId = $user->hasRole('instructor')
            ? $user->instructor?->department_id
            : null;

        return Attendance::where('student_id', $student_id)
            ->when($departmentId !== null, function ($query) use ($departmentId) {
                $query->whereHas('lesson', function ($q) use ($departmentId) {
                    $q->where('department_id', $departmentId);
                });
            })
            ->count();
    }

    //Generate invoice number
    public static function generateInvoiceNumber(){
        // Fetch invoice settings once to avoid multiple queries
        $invoiceSettings = InvoiceSetting::find(1);
        $prefix = $invoiceSettings->prefix ?? 'Invoice';
        $useYear = $invoiceSettings->year ?? 0;

        // Build the query for the latest invoice
        $query = Invoice::whereMonth('created_at', Carbon::now());

        if ($useYear) {
            $query->whereYear('created_at', Carbon::now());
        }

        $latestInvoice = $query->orderBy('id', 'desc')->first();

        // Extract and increment the invoice number
        if ($latestInvoice) {
            $highestInvoiceNumber = $latestInvoice->invoice_number;
            $invoiceNumberOnly = (int)substr(strrchr($highestInvoiceNumber, '-'), 1);
            $newInvoiceNumber = sprintf("%05d", $invoiceNumberOnly + 1);
        } else {
            $newInvoiceNumber = sprintf("%05d", 1);
        }

        // Generate the invoice number based on settings
        if ($useYear) {
            $invoiceNumber = "{$prefix}-" . date('Y') . '-' . date('m') . "-{$newInvoiceNumber}";
        } else {
            $invoiceNumber = "{$prefix}-{$newInvoiceNumber}";
        }

        return $invoiceNumber;
    }


    //Get a payment method
    static function paymentMethod($paymentMethod){

        $paymentMethod = PaymentMethod::where('name', $paymentMethod)->firstOrFail()->id;
        return $paymentMethod;
    }

    static function fleetID($carRegistrationNumber){



            $fleet = Fleet::where('car_registration_number', $carRegistrationNumber)->first();

            if(!is_null($fleet)){

                return $fleet->id;
            }

            else{

                return null;
            }

    }

    static function qrCode($link){
        $qrCode = base64_encode(QrCode::format('svg')->size(120)->errorCorrection('H')->generate($link));
        return $qrCode;
    }

    static function checkStudentInstructor($studentId){
        // Ensure there is an authenticated user
        $user = Auth::user();

        if (!$user || !$user->instructor_id) {
            return false;
        }

        // Retrieve the instructor's fleet
        $instructorFleet = Fleet::where('instructor_id', $user->instructor_id)->first();
        if (!$instructorFleet) {
            return false; // Instructor does not have a fleet assigned
        }

        // Retrieve the student and validate their fleet
        $student = Student::find($studentId);
        return $student && $instructorFleet->id == $student->fleet_id;
    }

    static function getExpenceTypeOption($optionId){
        $expenseTypeOption = ExpenseTypeOption::find($optionId);

        if (!$expenseTypeOption) {
            return false;
        }

        return $expenseTypeOption->name;
    }

    static function getExpenseTypeOptions(Request $request){
        $user = $request->user();
        abort_unless(
            $user->canAny([
                'view expense types',
                'record expense payments',
                'view expenses',
                'create expenses',
                'edit expenses',
                'review expenses',
            ]) || ($user->student_id && Student::whereKey($user->student_id)->exists()),
            403
        );

        $expenseTypeOptions = ExpenseTypeOption::get();

        if (!$expenseTypeOptions) {
            return false;
        }

        return $expenseTypeOptions->map(function ($option) {
            return [
                'id' => $option->id,
                'name' => $option->name,
            ];
        });
    }

    public function getLicenceClasses(): JsonResponse
    {
        return response()->json(
            licenceClass::select('id', 'class')->orderBy('class')->get()
        );
    }

    public function getSmsBalance()
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => config('services.smsApi.token'),
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
            ])->get(config('services.smsApi.url') . '/balance');

            if ($response->failed()) {
                Log::error('SMS Balance Fetch Failed: ' . $response->body());
                return response()->json(['balance' => null, 'error' => 'Failed to fetch balance'], 500);
            }

            $data = $response->json();
            $balance = data_get($data, 'data.remaining_balance');
            if (is_string($balance)) {
                $balance = str_replace(',', '', trim($balance));
            }

            if (!is_numeric($balance)) {
                Log::error('SMS Balance Fetch Failed: Invalid remaining balance in response.');
                return response()->json(['balance' => null, 'error' => 'Invalid balance response'], 502);
            }

            $balance = (float) $balance;
            Log::info($balance);

            return response()->json(['balance' => $balance]);
        } catch (\Exception $e) {
            Log::error('SMS Balance Exception: ' . $e->getMessage());
            return response()->json(['balance' => null, 'error' => $e->getMessage()], 500);
        }
    }

    static function checkClassRoom($studentId){
        // Ensure there is an authenticated user and retrieve their classroom IDs
        $user = Auth::user();

        if (!$user || !$user->instructor || !$user->instructor->classrooms()->exists()) {
            return false; // Instructor does not have a classroom assigned
        }

        // Get all classroom IDs associated with the instructor
        $classroomIds = $user->instructor->classrooms->pluck('id');

        // Retrieve the student and validate their classroom
        $student = Student::find($studentId);
        if (!$student) {
            Log::warning("Student not found with ID: $studentId");
            return false;
        }

        // Check if the student's classroom ID exists in the instructor's classrooms
        return $classroomIds->contains($student->classroom_id);
    }

    static function invoiceQrCode($id){
        $invoice = Invoice::with('student')->find($id);
        $student = $invoice->student;

        if(!isset($student)){
            abort(404);
        }
        return $student;
    }

    static function docsQrCode($id){
        $student = Student::find($id);
        if(!isset($student)){
            abort(404);
        }
        return $student;
    }

    public function checkInstructorClassFleetAssignment(Request $request)
    {
        $data = $request->all();

        // Validate the incoming request data
        $request->validate([
            'instructor' => 'required|exists:instructors,id'
        ]);

        // Check if the instructor has a fleet assigned
        $fleetAssigned = Fleet::where('instructor_id', $data['instructor'])->exists();

        return response()->json($fleetAssigned);
    }

    public function getStudentLessons(Request $request)
    {
        $studentId = $request->input('studentId');

        // Validate the student ID
        if (!is_string($studentId) || $studentId === '') {
            return response()->json(['error' => 'Something went wrong'], 400);
        }

        // Retrieve the lessons for the student
        $student = $this->studentForSelfOrStaff($studentId);

        if ($student && $student->course) {
            // Group attendance records by lesson_id and count occurrences
            $lessonsCount = $student->attendance
            ->groupBy('lesson_id')
            ->map(fn($group) => $group->count());

            // Filter and map lessons
            $lessons = $student->course->lessons
            ->filter(function ($lesson) use ($lessonsCount) {

                // Get attendance count or default to 0
                $attendanceCount = $lessonsCount->get($lesson->id, 0);

                // Include lessons with lesson_quantity > attendanceCount
                return $lesson->pivot->lesson_quantity > $attendanceCount;
            })
            ->map(function ($lesson) use ($lessonsCount) {
                // Add an 'attended' flag
                $lesson->attended = $lessonsCount->has($lesson->id);
                return $lesson;
            })
            ->sortBy('pivot.order') // Sort lessons by the order field in the pivot table
            ->values(); // Reset collection keys

        } else {
            return response()->json(['error' => 'Student or course not found'], 404);
        }

        return response()->json($lessons);
    }

    public function StudentLessonAttendancesCount(Request $request)
    {
        $studentId = $request->query('studentId');
        $lessonId = $request->query('lessonID');

        Log::info('StudentLessonAttendancesCount called', [
            'studentId' => $studentId,
            'lessonId' => $lessonId,
        ]);

        if (!is_string($studentId) || $studentId === '' || !is_string($lessonId) || $lessonId === '') {
            Log::warning('Missing parameters in StudentLessonAttendancesCount', [
                'studentId' => $studentId,
                'lessonId' => $lessonId,
            ]);
            return response()->json(['message' => 'Missing parameters.'], 400);
        }

        $this->studentForSelfOrStaff($studentId);
        $count = Attendance::where('student_id', $studentId)
                    ->where('lesson_id', $lessonId)
                    ->count();

        Log::info('Attendance count result', [
            'studentId' => $studentId,
            'lessonId' => $lessonId,
            'count' => $count,
        ]);

        return response()->json(['count' => $count]);
    }

    private function studentForSelfOrStaff(string $studentId): Student
    {
        $user = Auth::user();
        if ($user->student_id === $studentId) {
            return Student::findOrFail($studentId);
        }

        abort_unless($user->can('view students'), 403);
        return Student::readableBy($user)->findOrFail($studentId);
    }

    public static function attendanceByDepartment($student_id, $department_name)
    {
        return Attendance::where('student_id', $student_id)
            ->whereHas('lesson.department', fn($q) => $q->where('id', $department_name))
            ->count();
    }

    public static function fetchInstructors(): JsonResponse
    {
        $instructors = Instructor::select('id', 'fname', 'sname')
            ->where('status', 'Active')
            ->orderBy('fname')
            ->get()
            ->map(function ($instructor) {
                return [
                    'id' => $instructor->id,
                    'name' => trim("{$instructor->fname} {$instructor->sname}"),
                ];
            });

        return response()->json($instructors);
    }
}
