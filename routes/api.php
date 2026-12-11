<?php

use App\Http\Controllers\AnnouncementController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\HomeController as ApiHomeController;
use App\Http\Controllers\Api\InvoiceController as ApiInvoiceController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MbiraStudentVersion;
use App\Http\Controllers\Api\studentController as ApiStudentController;
use App\Http\Controllers\Api\studentProfileController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BulkAttendanceController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpensePaymentController;
use App\Http\Controllers\ExpenseTypeController;
use App\Http\Controllers\FleetTrackerController;
use App\Http\Controllers\havenUtils;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\VehicleTrackerController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::post('register', [AuthController::class, 'register'])->name('register.api'); // Signup
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('resetPassword.api');

Route::post('/forgot-password', [AuthController::class, 'forgotPasswordReset'])->name('forgotPasswordReset.api'); //send password reset email

Route::post('/otp', [AuthController::class, 'otp'])->name('otp.api'); // Request OTP
Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->name('verifyOtp.api'); // Verify OTP and login
Route::post('login', [AuthController::class, 'login'])->name('login.api'); // Login

Route::middleware(['auth:sanctum', 'permission:view invoices|view own invoices'])->group(function () {
    Route::get('invoicesHome', [HomeController::class, 'index']);
    Route::get('/invoices', [ApiInvoiceController::class, 'index']);
    Route::get('invoice-view/{id}', [ApiInvoiceController::class, 'show']);
});
Route::get('/fetchInvoices', [InvoiceController::class, 'fetchInvoices'])
    ->middleware(['auth:sanctum', 'permission:view invoices|view own invoices|review invoices|approve invoices']);
Route::get('/dashboardSummary', [ApiHomeController::class, 'dashboardSummary'])
    ->middleware(['auth:sanctum', 'permission:access management'])->name('dashboardSummary');


Route::get('/studentProfile', [studentProfileController::class, 'show'])->middleware('auth:sanctum')->name('studentProfile');
Route::get('/classroomDetails/{id}', [ApiStudentController::class, 'showClassRoom'])->middleware('auth:sanctum')->name('classroomDetails');
Route::get('/fleetDetails/{id}', [ApiStudentController::class, 'showFleet'])->middleware('auth:sanctum')->name('fleetDetails');
Route::get('/attendance', [studentProfileController::class, 'showAttendance'])->middleware('auth:sanctum')->name('attendance');
Route::get('/students', [StudentController::class, 'fetchStudents'])->middleware('auth:sanctum')->name('api.students.index');
Route::get('/instructor-students', [StudentController::class, 'fetchInstructorStudents'])->name('InstructorStudents')->middleware('auth:sanctum');

Route::get('/fetch-instructors', [havenUtils::class, 'fetchInstructors'])
    ->name('fetchInstructors')
    ->middleware(['auth:sanctum', 'permission:send announcements']);


Route::get('/courses', [studentProfileController::class, 'courses'])->middleware('auth:sanctum')->name('api.student.courses');

Route::get('/student-mbira-version', [MbiraStudentVersion::class, 'index'])->name('student-mbira-version');

Route::get('/notifications', [studentProfileController::class, 'notifications'])->middleware('auth:sanctum')->name('notifications');
Route::get('/attendances', [studentProfileController::class, 'attendances'])->middleware('auth:sanctum')->name('attendances');

Route::get('/fetch-attendances', [AttendanceController::class, 'fetchAttendances'])->middleware('auth')->name('fetch-attendances');

Route::get('/courseDetails', [studentProfileController::class, 'courseDetails'])->middleware('auth:sanctum')->name('api.student.course-details');

Route::get('/student-lessons', [havenUtils::class, 'getStudentLessons'])
    ->middleware('auth:sanctum')
    ->name('api.student-lessons');

Route::get('/lessons', [havenUtils::class, 'getLessons'])
    ->middleware(['auth:sanctum', 'permission:view lessons|edit bulk attendances'])
    ->name('api.lessons');

Route::get("/bulk-attendances", [BulkAttendanceController::class, 'index'])->middleware('auth')->name('api.bulk-attendances');
Route::post("/store-bulk-attendance", [BulkAttendanceController::class, 'store'])->middleware('auth')->name('api.store-bulk-attendance');
Route::post("/update-bulk-attendance", [BulkAttendanceController::class, 'update'])->middleware('auth')->name('api.update-bulk-attendance');
Route::delete('/bulk-attendance/{bulkAttendance}', [BulkAttendanceController::class, 'destroy'])
    ->middleware('auth')
    ->name('api.bulk-attendance.destroy');

Route::get('/expenses', [ExpenseController::class, 'fetchExpenses'])->name('api.expenses.index')->middleware('auth:sanctum');

Route::get('/expense-types', [ExpenseTypeController::class, 'index'])->name('api.expense-types')->middleware('auth:sanctum');

Route::get('/fetch-expense-types', [ExpenseTypeController::class, 'fetch'])->name('fetch-expense-types')->middleware('auth:sanctum');

Route::get('/viewExpenseData', [ExpenseController::class, 'show'])->middleware('auth')->name('viewExpenseData');

Route::get('/payments', [PaymentController::class, 'fetchPayments'])
    ->name('api.payments.index')
    ->middleware(['auth:sanctum', 'permission:view fee payments|view own fee payments']);

Route::get('/expense-payments', [ExpensePaymentController::class, 'index'])->name('expense.expensePayments')->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'permission:delete expense payments'])->post('/reverse-payment/{id}', [ExpensePaymentController::class, 'reverseExpensePayment'])->name('reverseExpensePayments');
Route::middleware('auth:sanctum')->post('/delete-payment/{id}', [ExpensePaymentController::class, 'destroy'])->name('deleteExpensePayments');

Route::apiResource('expense-types', ExpenseTypeController::class)
    ->only(['index', 'store', 'update', 'destroy'])
    ->middleware('auth:sanctum')
    ->names('api.expense-types');

Route::post('/studentExpensePayment/{student}/{expense}', [ExpensePaymentController::class, 'store'])
    ->name('makeExpensePayment')
    ->middleware('auth:sanctum');

Route::post('/studentExpensePayment/{student}/{expense}/request-code', [ExpensePaymentController::class, 'requestConfirmationCode'])
    ->name('requestExpensePaymentConfirmationCode')
    ->middleware(['auth:sanctum', 'throttle:3,10']);

Route::post('/studentExpensePayment/{student}/{expense}/verify-code', [ExpensePaymentController::class, 'verifyConfirmationCode'])
    ->name('verifyExpensePaymentConfirmationCode')
    ->middleware(['auth:sanctum', 'throttle:10,10']);

Route::get('/getPaymentMethods', [PaymentMethodController::class, 'fetchPaymentMethods'])
    ->name('paymentMethods')
    ->middleware(['auth:sanctum', 'permission:record fee payments']);

Route::post('/save-vehicle-location', [VehicleTrackerController::class, 'store'])->name('save-vehicle-location')->middleware(['auth:sanctum', 'permission:record vehicle locations']);

Route::middleware(['auth:sanctum', 'permission:view vehicle locations'])->group(function () {
    Route::get('/get-all-vehicle-locations', [VehicleTrackerController::class, 'show'])->name('api.vehicle-locations');
    Route::get('/show-vehicle-geo-data/{vehicleId}', [VehicleTrackerController::class, 'showVehicleGeoData'])->name('api.vehicle-location');
});

Route::middleware([
    'auth:sanctum',
    'permission:view expense types|record expense payments|view expenses|create expenses|edit expenses|review expenses',
])->group(function () {
    Route::get('/getExpenceTypeOption/{id}', [havenUtils::class, 'getExpenceTypeOption'])->name('getExpenceTypeOption');
});

Route::get('/getExpenseTypeOptions', [havenUtils::class, 'getExpenseTypeOptions'])
    ->middleware('auth:sanctum')
    ->name('getExpenseTypeOptions');

Route::get('/student-lesson-attendances-count', [havenUtils::class, 'StudentLessonAttendancesCount'])->middleware('auth:sanctum')->name('StudentLessonAttendancesCount');

Route::get('/sms-balance', [havenUtils::class, 'getSmsBalance'])
    ->name('sms.balance')
    ->middleware(['auth:sanctum', 'permission:view sms balance']);

Route::get('/licence-classes', [havenUtils::class, 'getLicenceClasses'])
    ->name('getLicenceClasses')
    ->middleware(['auth:sanctum', 'permission:view expense types|create expense types|edit expense types']);

Route::post('/sendAnnouncement', [AnnouncementController::class,'send'])->middleware('auth:sanctum')->name('sendAnnouncement');

Route::prefix('mbirasync')->middleware(['auth:sanctum', 'permission:view vehicle locations'])->group(function () {
    Route::get('/positions',                    [FleetTrackerController::class, 'index']);
    Route::get('/positions/live',               [FleetTrackerController::class, 'live']);
    Route::get('/positions/{deviceId}/history', [FleetTrackerController::class, 'history']);
});

Route::apiResource('bulk-attendances', BulkAttendanceController::class)
    ->only(['index', 'store', 'update', 'destroy'])
    ->middleware('auth')
    ->names('api.bulk-attendances');
