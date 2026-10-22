<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AuthController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $credentials['active'] = true;
        if (! Auth::attempt($credentials, false)) {
            activity('security')->withProperties([
                'email_sha256' => hash('sha256', mb_strtolower($credentials['email'])),
                'ip_sha256' => hash('sha256', (string) $request->ip()),
            ])->log('auth.login_failed');
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        $request->session()->regenerate();
        $user = $request->user();
        activity('security')->causedBy($user)->withProperties([
            'ip_sha256' => hash('sha256', (string) $request->ip()),
        ])->log('auth.login_succeeded');
        if ($user->mfa_confirmed_at !== null) {
            $request->session()->put('mfa_pending_user_id', $user->id);
            Auth::guard('web')->logout();

            return redirect()->route('mfa.challenge');
        }

        return redirect()->intended(route('assets.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user !== null) {
            activity('security')->causedBy($user)->log('auth.logout');
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
