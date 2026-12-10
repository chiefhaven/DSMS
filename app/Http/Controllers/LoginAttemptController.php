<?php

namespace App\Http\Controllers;

use App\Models\LoginAttempt;

class LoginAttemptController extends Controller
{
    public function index()
    {
        $loginAttempts = LoginAttempt::query()
            ->latest()
            ->paginate(50);

        return view('login-attempts.index', compact('loginAttempts'));
    }
}
