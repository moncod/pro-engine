<?php

use App\Models\Province;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function operationsUser(string $role, bool $withPermission): User
{
    $province = Province::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operations fixture']);
    $user = User::query()->create([
        'name' => ucfirst($role).' Operator',
        'email' => $role.'@example.test',
        'password' => 'correct-password',
        'province_id' => $province->id,
        'active' => true,
        'mfa_confirmed_at' => now(),
    ]);
    $roleModel = Role::findOrCreate($role, 'web');
    if ($withPermission) {
        $roleModel->givePermissionTo(Permission::findOrCreate('operations.view', 'web'));
    }
    $user->assignRole($roleModel);

    return $user;
}

test('horizon and pulse use the selected redis and postgresql operational stack', function () {
    expect(config('queue.default'))->toBe('redis')
        ->and(config('database.redis.client'))->toBe('predis')
        ->and(config('pulse.storage.driver'))->toBe('database')
        ->and(config('pulse.storage.database.connection'))->toBe('pgsql')
        ->and(config('horizon.defaults.supervisor-1.tries'))->toBe(3)
        ->and(config('horizon.defaults.supervisor-1.timeout'))->toBe(90)
        ->and(config('horizon.defaults.supervisor-1.maxTime'))->toBe(3600)
        ->and(Schema::hasTable('pulse_entries'))->toBeTrue()
        ->and(Schema::hasTable('pulse_aggregates'))->toBeTrue()
        ->and(Schema::hasTable('pulse_values'))->toBeTrue();
});

test('operational dashboards require the dedicated permission', function () {
    $admin = operationsUser('admin', true);
    $staff = operationsUser('staff', false);

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('viewPulse'))->toBeTrue()
        ->and(Gate::forUser($staff)->denies('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($staff)->denies('viewPulse'))->toBeTrue();
});

test('scheduler records horizon metrics and purges expired pulse data', function () {
    Artisan::call('schedule:list');
    $schedule = Artisan::output();

    expect($schedule)->toContain('horizon:snapshot')
        ->and($schedule)->toContain('pulse:purge');
});
