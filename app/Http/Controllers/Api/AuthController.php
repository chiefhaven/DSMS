<?php

namespace App\Http\Controllers\Api;
use Illuminate\Cache\RateLimiter;

use App\Models\User;
use App\Models\LoginAttempt;
use App\Jobs\SendSmsMessage;
use App\Notifications\StudentTemplateEmailNotification;
use App\Services\StudentNotificationTemplateCatalog;
use App\Services\StudentNotificationTemplateService;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\DB;
use Throwable;

class AuthController extends Controller
{
    /**
     * Login The User
     * @param Request $request
     * @return User
     */
    public function register (Request $request) {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6',
        ]);
        if ($validator->fails())
        {
            return response(['errors'=>$validator->errors()->all()], 422);
        }
        $request['password']=Hash::make($request['password']);
        $request['remember_token'] = Str::random(10);
        $user = User::create($request->toArray());
        // $token = $user->createToken('Laravel Password Grant Client')->accessToken;
        $token = $user->createToken('auth_token');

        $response = ['token' => $token->plainTextToken];
        return response($response, 200);
    }

    public function login(Request $request, RateLimiter $rateLimiter)
    {
        // Use a more specific rate limit key that includes identifier
        $key = 'login-attempts:' . $request->ip() . ':' . md5($request->login ?? '');

        // Rate limiting - check before validation to prevent resource waste
        if ($rateLimiter->tooManyAttempts($key, 4)) {
            LoginAttempt::create([
                'login' => (string) ($request->login ?? ''),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'channel' => 'api',
                'status' => 'blocked',
                'reason' => 'rate_limited',
            ]);

            Log::warning('Login attempt blocked by rate limiter', [
                'login' => (string) ($request->login ?? ''),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'channel' => 'api',
                'retry_after_seconds' => $rateLimiter->availableIn($key),
            ]);

            return $this->sendErrorResponse(
                'Too many login attempts. Please try again in ' .
                $rateLimiter->availableIn($key) . ' seconds.',
                429
            );
        }

        // Validation with better field names
        $validator = Validator::make($request->all(), [
            'login' => 'required|string|max:255',
            'password' => 'required|string|min:8', // Increased min length for better security
        ], [
            'login.required' => 'Email or phone number is required.',
            'password.required' => 'Password is required.',
            'password.min' => 'Password must be at least 8 characters.',
        ]);

        if ($validator->fails()) {
            return $this->sendErrorResponse(
                'Validation failed',
                422,
                $validator->errors()
            );
        }

        $loginInput = trim($request->login);
        $user = $this->findUserByLogin($loginInput);

        // Use constant-time comparison for password check
        if ($user && Hash::check($request->password, $user->password)) {
            // Check if user is active/verified
            if (!$this->isUserActive($user)) {
                $rateLimiter->hit($key);

                LoginAttempt::create([
                    'login' => $loginInput,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'channel' => 'api',
                    'status' => 'failed',
                    'reason' => 'inactive_account',
                ]);

                Log::warning('Failed login attempt', [
                    'login' => $loginInput,
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'channel' => 'api',
                    'reason' => 'inactive_account',
                ]);

                return $this->sendErrorResponse(
                    'Account is not active or verified.',
                    403
                );
            }

            // Clear rate limiter on successful login
            $rateLimiter->clear($key);

            LoginAttempt::create([
                'login' => $loginInput,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'channel' => 'api',
                'status' => 'success',
            ]);

            // Log successful login
            Log::info('User logged in successfully', [
                'user_id' => $user->id,
                'ip' => $request->ip()
            ]);

            // Create token with abilities/scopes if needed
            $token = $user->createToken(
                'auth_token_' . $request->userAgent(),
                ['basic-access'] // Add appropriate abilities
            );

            return response()->json([
                'status' => 'success',
                'data' => [
                    'token' => $token->plainTextToken,
                    'token_type' => 'Bearer',
                    'expires_in' => config('sanctum.expiration'),
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ]
                ],
            ], 200);
        }

        // Record failed attempt
        $rateLimiter->hit($key);

        LoginAttempt::create([
            'login' => $loginInput,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'channel' => 'api',
            'status' => 'failed',
            'reason' => 'invalid_credentials',
        ]);

        // Log failed attempt
        Log::warning('Failed login attempt', [
            'login' => $loginInput,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent()
        ]);

        // Use generic message to prevent user enumeration
        return $this->sendErrorResponse(
            'The provided credentials are incorrect.',
            401 // Use 401 Unauthorized for failed auth
        );
    }

    /**
     * Find user by email or phone
     */
    private function findUserByLogin($login)
    {
        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            return User::where('email', $login)->first();
        }

        // Validate phone format if needed
        if ($this->isValidPhoneNumber($login)) {
            $student = Student::where('phone', $login)
                ->with('user')
                ->first();

            return $student ? $student->user : null;
        }

        return null;
    }

    /**
     * Check if phone number is valid
     */
    private function isValidPhoneNumber($phone)
    {
        // Add phone validation logic based on your requirements
        return preg_match('/^[0-9+\-\s()]{10,15}$/', $phone);
    }

    /**
     * Check if user account is active
     */
    private function isUserActive($user)
    {
        return $user->is_active;
    }

    /**
     * Send consistent error response
     */
    private function sendErrorResponse($message, $statusCode, $errors = null)
    {
        $response = [
            'status' => 'error',
            'message' => $message,
        ];

        if ($errors) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $statusCode);
    }

    // Handle Forgot Password Request
    public function forgotPasswordReset(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:users,email',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::RESET_LINK_SENT
            ? response()->json(['status' => 'success', 'message' => 'Password reset link sent.'])
            : response()->json(['status' => 'error', 'message' => 'Unable to send reset link.'], 500);
    }

    public function otp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phonenumber' => 'required|exists:students,phone',
        ]);

        Log::info("OTP Request received for phone number: {$request->phonenumber}");

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        // Find student
        $student = Student::where('phone', $request->phonenumber)->first();

        if (!$student) {
            return response()->json([
                'status' => 'error',
                'message' => 'Student not found'
            ], 404);
        }

        // Get related user
        $user = $student->user;

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User account not found'
            ], 404);
        }

        if (!$user->is_active) {
            return $this->sendErrorResponse('Account is not active.', 403);
        }

        // Create OTP
        $otp = $user->createOneTimePassword();


        //Send SMS
        $message = app(\App\Services\StudentNotificationTemplateService::class)->renderSms(
            'student_otp',
            "Your OTP is: {$otp->password}",
            ['OTP' => $otp->password]
        );

        SendSmsMessage::dispatch($message, $student->phone)
            ->onConnection('database')
            ->afterCommit();

        $emailQueued = false;
        if (filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            try {
                $definition = StudentNotificationTemplateCatalog::definitions()['student_otp'];
                $templateData = ['OTP' => (string) $otp->password];
                $templateBody = implode("\n\n", array_filter([
                    $definition['email_greeting'] ?? '',
                    $definition['email_intro'] ?? '',
                    $definition['email_outro'] ?? '',
                    $definition['email_salutation'] ?? '',
                ], static fn (string $part): bool => trim($part) !== ''));
                $templates = app(StudentNotificationTemplateService::class);
                $subject = $templates->render($definition['email_subject'] ?? '', $templateData);
                $body = $templates->render($templateBody, $templateData);

                $user->notify(new StudentTemplateEmailNotification('student_otp', $subject, $body, $templateData));
                $emailQueued = true;
            } catch (Throwable $exception) {
                Log::error('Student sign-in code email could not be queued.', [
                    'user_id' => $user->id,
                    'exception' => get_class($exception),
                ]);
            }
        } else {
            Log::warning('Student sign-in code email could not be queued: valid student email missing.', [
                'user_id' => $user->id,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'OTP sent successfully.',
            'email_queued' => $emailQueued,
        ]);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'phonenumber' => 'required|exists:students,phone',
            'otp' => 'required|string',
        ]);

        $user = Student::where('phone', $request->phonenumber)->first()->user;

        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'User not found.'], 404);
        }

        if (!$user->is_active) {
            return $this->sendErrorResponse('Account is not active.', 403);
        }

        try {
            $result = $user->consumeOneTimePassword($request->otp);

            if ($result->isOk()) {
                // OTP is valid, user can proceed
                return response()->json(['status' => 'success', 'message' => 'OTP verified successfully.']);
            } else {
                // OTP invalid or expired
                return response()->json(['status' => 'error', 'message' => 'OTP is invalid or expired.'], 422);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Failed to verify OTP.'], 500);
        }
    }

    // Handle Password Reset
    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phonenumber' => 'required|exists:students,phone',
            'otp' => 'required|string',
            'password' => 'required|string|min:6|confirmed', // expects password_confirmation in request
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        // Get the user linked to the student
        $student = Student::where('phone', $request->phonenumber)->first();

        if (!$student || !$student->user) {
            return response()->json(['status' => 'error', 'message' => 'User not found.'], 404);
        }

        $user = $student->user;
        if (! $user->is_active) {
            return $this->sendErrorResponse('Account is not active.', 403);
        }

        $passwordWasReset = DB::transaction(function () use ($user, $request): bool {
            $user->oneTimePasswords()
                ->where('password', $request->otp)
                ->lockForUpdate()
                ->first();

            if (! $user->consumeOneTimePassword($request->otp)->isOk()) {
                return false;
            }

            $user->password = Hash::make($request->password);
            $user->must_change_password = false;
            $user->save();

            return true;
        });

        if (! $passwordWasReset) {
            return response()->json([
                'status' => 'error',
                'message' => 'OTP is invalid or expired.',
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Password reset successful.'
        ]);
    }

}
