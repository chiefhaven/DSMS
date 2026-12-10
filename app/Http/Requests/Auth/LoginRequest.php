<?php

namespace App\Http\Requests\Auth;

use App\Models\LoginAttempt;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate()
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt([...$this->only('email', 'password'), 'is_active' => true], $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            LoginAttempt::create([
                'login' => (string) $this->input('email'),
                'ip_address' => $this->ip(),
                'user_agent' => $this->userAgent(),
                'channel' => 'web',
                'status' => 'failed',
                'reason' => 'invalid_credentials',
            ]);

            Log::warning('Failed login attempt', [
                'login' => (string) $this->input('email'),
                'ip' => $this->ip(),
                'user_agent' => $this->userAgent(),
                'channel' => 'web',
            ]);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        LoginAttempt::create([
            'login' => (string) $this->input('email'),
            'ip_address' => $this->ip(),
            'user_agent' => $this->userAgent(),
            'channel' => 'web',
            'status' => 'success',
        ]);
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited()
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 4)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        LoginAttempt::create([
            'login' => (string) $this->input('email'),
            'ip_address' => $this->ip(),
            'user_agent' => $this->userAgent(),
            'channel' => 'web',
            'status' => 'blocked',
            'reason' => 'rate_limited',
        ]);

        Log::warning('Login attempt blocked by rate limiter', [
            'login' => (string) $this->input('email'),
            'ip' => $this->ip(),
            'user_agent' => $this->userAgent(),
            'channel' => 'web',
            'retry_after_seconds' => $seconds,
        ]);

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     *
     * @return string
     */
    public function throttleKey()
    {
        return Str::lower($this->input('email')).'|'.$this->ip();
    }
}
