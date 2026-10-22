<?php

use App\Models\Province;
use App\Models\User;
use App\Security\Totp;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function webUser(bool $active = true): User
{
    $province = Province::query()->create(['code' => $active ? 'ACTIVE' : 'INACTIVE', 'name' => 'Authentication fixture']);

    return User::query()->create([
        'name' => 'Authentication User',
        'email' => $active ? 'active@example.test' : 'inactive@example.test',
        'password' => 'correct-password',
        'province_id' => $province->id,
        'active' => $active,
    ]);
}

test('database session tables and queue tables are present', function () {
    expect(Schema::hasTable('sessions'))->toBeTrue()
        ->and(Schema::hasTable('jobs'))->toBeTrue()
        ->and(Schema::hasTable('job_batches'))->toBeTrue()
        ->and(Schema::hasTable('failed_jobs'))->toBeTrue();
});

test('active user can log in and logout with database sessions and redacted security audit', function () {
    config(['session.driver' => 'database']);
    $user = webUser();

    $this->post('/login', ['email' => $user->email, 'password' => 'correct-password'])
        ->assertRedirect(route('assets.index'));
    $this->assertAuthenticatedAs($user);
    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(DB::table('activity_log')->where('description', 'auth.login_succeeded')->exists())->toBeTrue();

    $this->post('/logout')->assertRedirect(route('login'));
    $this->assertGuest();
    expect(DB::table('activity_log')->where('description', 'auth.logout')->exists())->toBeTrue();
});

test('inactive user cannot log in and failed audit does not store the email address', function () {
    $user = webUser(false);

    $this->post('/login', ['email' => $user->email, 'password' => 'correct-password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $audit = DB::table('activity_log')->where('description', 'auth.login_failed')->sole();
    expect($audit->properties)->not->toContain($user->email)
        ->and($audit->properties)->toContain(hash('sha256', $user->email));
});

test('privileged user must enroll and complete a totp challenge before accessing the application', function () {
    CarbonImmutable::setTestNow('2026-10-20 10:00:00 UTC');
    $user = webUser();
    $user->assignRole(Role::findOrCreate('admin', 'web'));

    $this->actingAs($user)->get('/assets')->assertRedirect(route('mfa.setup'));
    $this->get(route('mfa.setup'))->assertOk();
    $secret = session('mfa_enrollment_secret');
    expect($secret)->toBeString()->not->toBeEmpty();
    $code = app(Totp::class)->code($secret, intdiv(now()->timestamp, 30));

    $this->post(route('mfa.confirm'), ['code' => $code])->assertRedirect(route('mfa.recovery-codes'));
    $user->refresh();
    expect($user->mfa_confirmed_at)->not->toBeNull()
        ->and($user->mfa_secret)->toBe($secret)
        ->and($user->mfa_recovery_codes)->toHaveCount(8)
        ->and(DB::table('activity_log')->where('description', 'auth.mfa_enabled')->exists())->toBeTrue();

    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'correct-password'])
        ->assertRedirect(route('mfa.challenge'));
    $this->assertGuest();

    $this->post(route('mfa.challenge'), ['code' => $code])->assertRedirect(route('assets.index'));
    $this->assertAuthenticatedAs($user);
    expect(DB::table('activity_log')->where('description', 'auth.mfa_challenge_succeeded')->exists())->toBeTrue();
});

test('mfa recovery code is single use and invalid challenges stay unauthenticated', function () {
    $user = webUser();
    $user->forceFill([
        'mfa_secret' => app(Totp::class)->secret(),
        'mfa_recovery_codes' => [Hash::make('RECOVERY123')],
        'mfa_confirmed_at' => now(),
    ])->save();

    $this->post('/login', ['email' => $user->email, 'password' => 'correct-password']);
    $this->post(route('mfa.challenge'), ['code' => 'wrong-code'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post(route('mfa.challenge'), ['code' => 'recovery-123'])->assertRedirect(route('assets.index'));
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->mfa_recovery_codes)->toBe([]);

    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'correct-password']);
    $this->post(route('mfa.challenge'), ['code' => 'RECOVERY123'])->assertSessionHasErrors('code');
    $this->assertGuest();
});
