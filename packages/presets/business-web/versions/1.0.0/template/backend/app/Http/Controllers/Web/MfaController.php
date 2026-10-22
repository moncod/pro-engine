<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class MfaController extends Controller
{
    public function setup(Request $request, Totp $totp): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->mfa_confirmed_at !== null) {
            return redirect()->route('assets.index');
        }
        $secret = $request->session()->get('mfa_enrollment_secret');
        if (! is_string($secret)) {
            $secret = $totp->secret();
            $request->session()->put('mfa_enrollment_secret', $secret);
        }

        return Inertia::render('Auth/MfaSetup', [
            'secret' => $secret,
            'provisioningUri' => $totp->provisioningUri((string) config('app.name'), $user->email, $secret),
        ]);
    }

    public function confirm(Request $request, Totp $totp): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $secret = $request->session()->get('mfa_enrollment_secret');
        if (! is_string($secret) || ! $totp->verify($secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
        }
        $plainCodes = collect(range(1, 8))->map(fn (): string => strtoupper(bin2hex(random_bytes(5))))->all();
        $user = $request->user();
        $user->forceFill([
            'mfa_secret' => $secret,
            'mfa_recovery_codes' => array_map(fn (string $code): string => Hash::make($code), $plainCodes),
            'mfa_confirmed_at' => now(),
        ])->save();
        $request->session()->forget('mfa_enrollment_secret');
        activity('security')->causedBy($user)->log('auth.mfa_enabled');

        return redirect()->route('mfa.recovery-codes')->with('mfa_recovery_codes', $plainCodes);
    }

    public function recoveryCodes(Request $request): Response|RedirectResponse
    {
        $codes = $request->session()->get('mfa_recovery_codes');
        if (! is_array($codes)) {
            return redirect()->route('assets.index');
        }

        return Inertia::render('Auth/MfaRecoveryCodes', ['codes' => array_values($codes)]);
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has('mfa_pending_user_id')) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/MfaChallenge');
    }

    public function verify(Request $request, Totp $totp): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $user = User::query()->whereKey($request->session()->get('mfa_pending_user_id'))->where('active', true)->first();
        if ($user === null || $user->mfa_confirmed_at === null || ! is_string($user->mfa_secret)) {
            $request->session()->forget('mfa_pending_user_id');
            throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
        }
        $code = strtoupper(str_replace(['-', ' '], '', $data['code']));
        $valid = $totp->verify($user->mfa_secret, $code);
        if (! $valid) {
            $storedRecoveryCodes = $user->getAttribute('mfa_recovery_codes');
            $recoveryCodes = is_array($storedRecoveryCodes) ? $storedRecoveryCodes : [];
            foreach ($recoveryCodes as $index => $hash) {
                if (Hash::check($code, $hash)) {
                    unset($recoveryCodes[$index]);
                    $user->forceFill(['mfa_recovery_codes' => array_values($recoveryCodes)])->save();
                    $valid = true;
                    activity('security')->causedBy($user)->log('auth.mfa_recovery_used');
                    break;
                }
            }
        }
        if (! $valid) {
            activity('security')->causedBy($user)->log('auth.mfa_challenge_failed');
            throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
        }
        Auth::guard('web')->login($user);
        $request->session()->forget('mfa_pending_user_id');
        $request->session()->regenerate();
        activity('security')->causedBy($user)->log('auth.mfa_challenge_succeeded');

        return redirect()->intended(route('assets.index'));
    }
}
