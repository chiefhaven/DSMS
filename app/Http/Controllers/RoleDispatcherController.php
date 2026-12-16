<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ExpenseController;

class RoleDispatcherController extends Controller
{
    public function authorizeExpenseScan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'string', 'exists:students,id'],
        ]);

        return response()->json([
            'url' => URL::temporarySignedRoute(
                'attendanceQrCode',
                now()->addMinutes(5),
                ['token' => $validated['student_id']]
            ),
        ]);
    }

    public function handle(Request $request, $token)
    {
        $user = Auth::user();

        if ($user->hasRole('instructor')) {
            abort_unless($user->can('record attendances'), 403);
            return app(AttendanceController::class)->create($request, $token);
        }

        if ($user->can('record expense payments')) {
            abort_unless($request->hasValidSignature(), 404);

            return app(ExpenseController::class)->studentExpenses($request, $token);
        }

        abort(403, 'Unauthorized.');
    }
}
