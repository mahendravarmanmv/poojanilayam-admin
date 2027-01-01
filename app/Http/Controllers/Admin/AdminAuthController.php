<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class AdminAuthController extends Controller
{
    /**
     * Show the admin login form.
     */
    public function showLoginForm()
    {
        if (Auth::check() && $this->hasAdminPrivileges(Auth::user())) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    /**
     * Handle the admin login attempt.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Five wrong passwords for one email from one place: wait a minute.
        $key = 'admin-login:' . sha1(strtolower($credentials['email']) . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors([
                'email' => 'Too many tries. Please wait ' . RateLimiter::availableIn($key) . ' seconds and try again.',
            ])->onlyInput('email');
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::clear($key);
            $user = Auth::user();

            if ($this->hasAdminPrivileges($user)) {
                $request->session()->regenerate();
                return redirect()->intended(route('admin.dashboard'));
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'Access denied. Your account does not have administrative privileges.',
            ])->onlyInput('email');
        }

        RateLimiter::hit($key);

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    /**
     * Handle admin logout.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    /**
     * Verify whether the authenticated user has administrative roles.
     */
    protected function hasAdminPrivileges($user): bool
    {
        if (!$user || ($user->status !== null && $user->status !== 'active')) {
            return false;
        }

        // Checks whether the user has 'admin' or 'super_admin' assigned in the roles table
        return $user->roles()
            ->whereIn('slug', ['admin', 'super_admin', 'manager'])
            ->exists();
    }
}