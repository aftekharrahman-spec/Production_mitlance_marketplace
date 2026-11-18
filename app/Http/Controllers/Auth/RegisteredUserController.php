<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Users\RegisterMember;
use App\Enums\AccountMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/register');
    }

    public function store(RegisterRequest $request, RegisterMember $registerMember): RedirectResponse
    {
        $user = $registerMember->handle(
            attributes: $request->safe()->only(['name', 'username', 'email', 'password']),
            intent: AccountMode::from($request->validated('intent')),
        );

        if (! $user->hasVerifiedEmail()) {
            event(new Registered($user));
        }

        Auth::login($user);

        return to_route('dashboard');
    }
}
