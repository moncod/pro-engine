<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\Totp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

final class MobileSessionController extends Controller
{
    public function store(Request $request, Totp $totp): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'device_id' => ['required', 'uuid'],
            'device_name' => ['required', 'string', 'min:1', 'max:120'],
            'mfa_code' => ['nullable', 'string', 'size:6'],
        ]);
        $normalizedEmail = mb_strtolower($validated['email']);
        $user = User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();
        if (! $user || ! $user->active || ! Hash::check($validated['password'], $user->password)) {
            activity('security')->withProperties([
                'email_hash' => hash('sha256', $normalizedEmail),
                'ip_hash' => hash('sha256', (string) $request->ip()),
                'channel' => 'mobile',
            ])->log('auth.mobile_login_failed');
            throw ValidationException::withMessages(['email' => 'The supplied credentials are invalid.']);
        }
        if ($user->mfa_confirmed_at !== null && (! is_string($validated['mfa_code'] ?? null)
            || ! is_string($user->mfa_secret)
            || ! $totp->verify($user->mfa_secret, $validated['mfa_code']))) {
            throw ValidationException::withMessages(['mfa_code' => 'A valid authenticator code is required.']);
        }

        $deviceHash = hash('sha256', $validated['device_id']);
        $user->tokens()->where('device_id_hash', $deviceHash)->delete();
        $expiresAt = now()->addDays(30);
        $issued = $user->createToken('mobile-device', ['mobile'], $expiresAt);
        $issued->accessToken->forceFill([
            'device_id_hash' => $deviceHash,
            'device_name' => trim($validated['device_name']),
        ])->save();
        activity('security')->causedBy($user)->withProperties([
            'token_id' => $issued->accessToken->getKey(),
            'device_id_hash' => $deviceHash,
        ])->log('auth.mobile_token_issued');

        return response()->json(['data' => [
            'token' => $issued->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
        ]], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $currentTokenId = $this->requireMobileToken($request)->getKey();
        $devices = $request->user()->tokens()->whereNotNull('device_id_hash')->latest('id')->get()
            ->map(fn (PersonalAccessToken $token): array => [
                'id' => $token->getKey(),
                'name' => $token->getAttribute('device_name'),
                'current' => $currentTokenId === $token->getKey(),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
            ])->values();

        return response()->json(['data' => $devices]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $token = $this->requireMobileToken($request);
        $tokenId = $token->getKey();
        $token->delete();
        activity('security')->causedBy($request->user())->withProperties(['token_id' => $tokenId])
            ->log('auth.mobile_logout');

        return response()->json(['data' => ['revoked' => true]]);
    }

    public function revoke(Request $request, PersonalAccessToken $token): JsonResponse
    {
        $this->requireMobileToken($request);
        if ((string) $token->tokenable_id !== (string) $request->user()->getKey()
            || $token->tokenable_type !== get_class($request->user())
            || $token->getAttribute('device_id_hash') === null) {
            abort(404);
        }
        $tokenId = $token->getKey();
        $token->delete();
        activity('security')->causedBy($request->user())->withProperties(['token_id' => $tokenId])
            ->log('auth.mobile_device_revoked');

        return response()->json(['data' => ['revoked' => true]]);
    }

    private function requireMobileToken(Request $request): PersonalAccessToken
    {
        $token = $request->user()?->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken && $token->can('mobile'), 403);

        return $token;
    }
}
