<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginAttempt;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers {
        sendFailedLoginResponse as protected sendDefaultFailedLoginResponse;
        sendLockoutResponse as protected sendDefaultLockoutResponse;
    }

    protected $maxAttempts = 4;

    protected function credentials(Request $request)
    {
        return [...$request->only($this->username(), 'password'), 'is_active' => true];
    }

    protected function authenticated(Request $request, $user)
    {
        LoginAttempt::create([
            'login' => (string) $request->input($this->username()),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'channel' => 'web',
            'status' => 'success',
        ]);

        $instructor = $user->instructor;

        if (
            $user->hasRole('instructor')
            && strtolower((string) $instructor?->department?->name) === 'practical'
            && $instructor?->fleet
        ) {
            $request->session()->put('open_vehicle_update_modal_after_login', true);
        }
    }

    protected function sendFailedLoginResponse(Request $request)
    {
        LoginAttempt::create([
            'login' => (string) $request->input($this->username()),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'channel' => 'web',
            'status' => 'failed',
            'reason' => 'invalid_credentials',
        ]);

        Log::warning('Failed login attempt', [
            'login' => (string) $request->input($this->username()),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'channel' => 'web',
        ]);

        return $this->sendDefaultFailedLoginResponse($request);
    }

    protected function sendLockoutResponse(Request $request)
    {
        $seconds = RateLimiter::availableIn($this->throttleKey($request));

        LoginAttempt::create([
            'login' => (string) $request->input($this->username()),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'channel' => 'web',
            'status' => 'blocked',
            'reason' => 'rate_limited',
        ]);

        Log::warning('Login attempt blocked by rate limiter', [
            'login' => (string) $request->input($this->username()),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'channel' => 'web',
            'retry_after_seconds' => $seconds,
        ]);

        return $this->sendDefaultLockoutResponse($request);
    }

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }
}
