<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        $authSettings = PlatformSetting::safeAuthSettings();

        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
            'error' => $request->session()->get('error'),
            'googleOAuthEnabled' => $authSettings['google_oauth_ready'],
            'demoAccounts' => app()->isLocal() ? [
                ['role' => 'Super Admin', 'email' => 'superadmin@hirely.test', 'badge' => 'Full Control'],
                ['role' => 'Admin', 'email' => 'admin@hirely.test', 'badge' => 'Moderation'],
                ['role' => 'Support', 'email' => 'support@hirely.test', 'badge' => 'Help Desk'],
                ['role' => 'Seller', 'email' => 'seller@hirely.test', 'badge' => 'Freelancer'],
                ['role' => 'Buyer', 'email' => 'buyer@hirely.test', 'badge' => 'Client'],
            ] : [],
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        return redirect()->intended(route($request->user()->homeRoute(), absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
