<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\LoginAttemptController;
use App\Models\LoginAttempt;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Tests\TestCase;

class LoginAttemptLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
        ]);

        (require base_path('database/migrations/2026_12_10_121500_create_login_attempts_table.php'))->up();
    }

    public function test_web_login_locks_out_after_four_failed_attempts(): void
    {
        $request = Request::create('/login', 'POST', [
            'email' => 'user@example.com',
            'password' => 'wrong-password',
        ]);

        $guard = \Mockery::mock();
        $guard->shouldReceive('attempt')->times(4)->andReturnFalse();
        Auth::shouldReceive('guard')->times(4)->andReturn($guard);
        Log::shouldReceive('warning')->times(5);
        $controller = app(LoginController::class);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            try {
                $controller->login($request);
                $this->fail('Invalid credentials should fail authentication.');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertArrayHasKey('email', $exception->errors());
            }
        }

        $this->assertSame(4, DB::table('login_attempts')->where('status', 'failed')->count());
        $this->assertDatabaseHas('login_attempts', [
            'login' => 'user@example.com',
            'channel' => 'web',
            'status' => 'failed',
            'reason' => 'invalid_credentials',
        ]);

        $this->assertSame(4, app(LoginController::class)->maxAttempts());

        try {
            $controller->login($request);
            $this->fail('Rate-limited logins should be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertDatabaseHas('login_attempts', [
                'login' => 'user@example.com',
                'channel' => 'web',
                'status' => 'blocked',
                'reason' => 'rate_limited',
            ]);
        }
    }

    public function test_successful_web_login_is_captured(): void
    {
        $request = Request::create('/login', 'POST', [
            'email' => 'user@example.com',
        ]);
        $user = new class {
            public $instructor;

            public function hasRole(string $role): bool
            {
                return false;
            }
        };
        $authenticated = new \ReflectionMethod(LoginController::class, 'authenticated');
        $authenticated->setAccessible(true);
        $authenticated->invoke(app(LoginController::class), $request, $user);

        $this->assertDatabaseHas('login_attempts', [
            'login' => 'user@example.com',
            'channel' => 'web',
            'status' => 'success',
        ]);
        $this->assertStringContainsString(
            'LoginController@login',
            app('router')->getRoutes()->match(Request::create('/login', 'POST'))->getActionName()
        );
    }

    public function test_api_login_locks_out_after_four_failed_attempts(): void
    {
        $request = request()->create('/api/login', 'POST', [
            'login' => 'user@example.com',
        ]);
        $key = 'login-attempts:' . $request->ip() . ':' . md5($request->login);
        $rateLimiter = app(RateLimiter::class);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $rateLimiter->hit($key);
        }

        $response = app(AuthController::class)->login($request, $rateLimiter);

        $this->assertSame(429, $response->getStatusCode());
        $this->assertDatabaseHas('login_attempts', [
            'login' => 'user@example.com',
            'channel' => 'api',
            'status' => 'blocked',
            'reason' => 'rate_limited',
        ]);
    }

    public function test_login_activity_page_shows_newest_attempts_and_requires_admin_view_permission(): void
    {
        $olderAttempt = LoginAttempt::create([
            'login' => 'older@example.com',
            'channel' => 'web',
            'status' => 'failed',
            'reason' => 'invalid_credentials',
        ]);
        $olderAttempt->forceFill(['created_at' => now()->subMinute()])->save();
        LoginAttempt::create([
            'login' => 'newer@example.com',
            'ip_address' => '203.0.113.8',
            'user_agent' => 'Mozilla/5.0 Chrome/124.0.0.0 Safari/537.36 Edg/124.0.2478.67',
            'channel' => 'api',
            'status' => 'success',
        ]);

        $response = app(LoginAttemptController::class)->index();
        $attempts = $response->getData()['loginAttempts'];
        $middleware = app('router')->getRoutes()
            ->getByName('login-attempts.index')
            ->gatherMiddleware();

        $this->assertSame('login-attempts.index', $response->name());
        $this->assertSame('newer@example.com', $attempts->first()->login);
        $this->assertSame('203.0.113.8', $attempts->first()->ip_address);
        $this->assertSame('Microsoft Edge 124.0.2478.67', $attempts->first()->browser);
        $this->assertNotNull($attempts->first()->created_at);
        $this->assertContains('auth', $middleware);
        $this->assertContains('permission:view administrators', $middleware);
    }
}
