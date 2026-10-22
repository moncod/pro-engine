<?php

use App\Models\Province;
use App\Models\User;
use App\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function mobileUser(bool $active = true): User
{
    $province = Province::query()->create([
        'code' => $active ? 'MOBILE' : 'DISABLED',
        'name' => 'Mobile authentication fixture',
    ]);

    return User::query()->create([
        'name' => 'Mobile User',
        'email' => $active ? 'mobile@example.test' : 'disabled-mobile@example.test',
        'password' => 'correct-password',
        'province_id' => $province->id,
        'active' => $active,
    ]);
}

function issueMobileToken(User $user, ?string $deviceId = null, array $extra = []): string
{
    return test()->postJson('/api/v1/mobile/session', array_merge([
        'email' => $user->email,
        'password' => 'correct-password',
        'device_id' => $deviceId ?? (string) Str::uuid(),
        'device_name' => 'Test phone',
    ], $extra))->assertCreated()->json('data.token');
}

test('active user receives one expiring device-bound mobile token without leaking credentials', function () {
    $user = mobileUser();
    $deviceId = (string) Str::uuid();
    $response = $this->postJson('/api/v1/mobile/session', [
        'email' => $user->email,
        'password' => 'correct-password',
        'device_id' => $deviceId,
        'device_name' => 'Field iPhone',
    ])->assertCreated()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonMissing(['password' => 'correct-password']);

    $plainTextToken = $response->json('data.token');
    expect($plainTextToken)->toBeString()->toContain('|')
        ->and($user->tokens()->count())->toBe(1);
    $token = $user->tokens()->sole();
    expect($token->device_id_hash)->toBe(hash('sha256', $deviceId))
        ->and($token->device_name)->toBe('Field iPhone')
        ->and($token->expires_at)->not->toBeNull()
        ->and($token->can('mobile'))->toBeTrue()
        ->and(DB::table('activity_log')->where('description', 'auth.mobile_token_issued')->exists())->toBeTrue();

    $this->withToken($plainTextToken)->getJson('/api/v1/user')->assertOk();
});

test('invalid or inactive credentials are rejected and audits contain only an email hash', function () {
    $user = mobileUser(false);
    $this->postJson('/api/v1/mobile/session', [
        'email' => $user->email,
        'password' => 'correct-password',
        'device_id' => (string) Str::uuid(),
        'device_name' => 'Disabled phone',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    $audit = DB::table('activity_log')->where('description', 'auth.mobile_login_failed')->sole();
    expect($audit->properties)->not->toContain($user->email)
        ->and($audit->properties)->toContain(hash('sha256', $user->email));
});

test('issuing the same device again revokes the old token and logout revokes the current token', function () {
    $user = mobileUser();
    $deviceId = (string) Str::uuid();
    $first = issueMobileToken($user, $deviceId);
    $second = issueMobileToken($user, $deviceId);
    expect($user->tokens()->count())->toBe(1);

    $this->withToken($first)->getJson('/api/v1/user')->assertUnauthorized();
    $this->withToken($second)->deleteJson('/api/v1/mobile/session')
        ->assertOk()->assertJsonPath('data.revoked', true);
    $this->app['auth']->forgetGuards();
    $this->withToken($second)->getJson('/api/v1/user')->assertUnauthorized();
    expect($user->tokens()->count())->toBe(0)
        ->and(DB::table('activity_log')->where('description', 'auth.mobile_logout')->exists())->toBeTrue();
});

test('a mobile user can list own devices and revoke another device but not another user token', function () {
    $user = mobileUser();
    $first = issueMobileToken($user);
    $second = issueMobileToken($user);
    $secondId = $user->tokens()->latest('id')->value('id');
    $otherProvince = Province::query()->create(['code' => 'OTHER', 'name' => 'Other province']);
    $other = User::query()->create([
        'name' => 'Other User',
        'email' => 'other@example.test',
        'password' => 'correct-password',
        'province_id' => $otherProvince->id,
        'active' => true,
    ]);
    $otherToken = $other->createToken('mobile-device', ['mobile'], now()->addDay())->accessToken;
    $otherToken->forceFill(['device_id_hash' => hash('sha256', 'other'), 'device_name' => 'Other'])->save();

    $this->withToken($first)->getJson('/api/v1/mobile/devices')
        ->assertOk()->assertJsonCount(2, 'data');
    $this->withToken($first)->deleteJson("/api/v1/mobile/devices/{$otherToken->id}")->assertNotFound();
    $this->withToken($first)->deleteJson("/api/v1/mobile/devices/{$secondId}")
        ->assertOk()->assertJsonPath('data.revoked', true);
    $this->app['auth']->forgetGuards();
    $this->withToken($second)->getJson('/api/v1/user')->assertUnauthorized();
});

test('an enrolled user must provide a current authenticator code before token issuance', function () {
    $user = mobileUser();
    $secret = app(Totp::class)->secret();
    $user->forceFill(['mfa_secret' => $secret, 'mfa_confirmed_at' => now()])->save();
    $payload = [
        'email' => $user->email,
        'password' => 'correct-password',
        'device_id' => (string) Str::uuid(),
        'device_name' => 'Protected phone',
    ];
    $this->postJson('/api/v1/mobile/session', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('mfa_code');

    $payload['mfa_code'] = app(Totp::class)->code($secret, intdiv(now()->timestamp, 30));
    $this->postJson('/api/v1/mobile/session', $payload)->assertCreated();
});
