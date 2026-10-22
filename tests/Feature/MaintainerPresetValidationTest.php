<?php

use App\Domain\Generation\MaintainerPresetValidation;
use App\Models\PresetValidationRun;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('private'));

test('maintainer fixture rendering is default deny', function () {
    $user = User::factory()->create();
    config(['presets.maintainer_validation.enabled' => false, 'presets.maintainer_validation.user_ids' => [(string) $user->id]]);
    expect(fn () => app(MaintainerPresetValidation::class)->renderFixture($user))->toThrow(AuthorizationException::class);
});

test('allowlisted maintainer rendering records separate budget and audit without executing packages', function () {
    $user = User::factory()->create();
    config(['presets.maintainer_validation.enabled' => true, 'presets.maintainer_validation.user_ids' => [(string) $user->id], 'presets.maintainer_validation.max_output_bytes' => 2_000_000]);
    $run = app(MaintainerPresetValidation::class)->renderFixture($user);
    expect($run->status)->toBe('rendered_not_executed')->and($run->used_bytes)->toBeLessThanOrEqual($run->budget_bytes)
        ->and($run->event_log[0]['execution'])->toBe('not_run')->and($run->file_count)->toBeGreaterThan(20);
    Storage::disk('private')->assertExists("preset-validations/{$run->id}/tree/backend/composer.lock");
    Storage::disk('private')->assertExists("preset-validations/{$run->id}/tree/web/package-lock.json");
    expect(PresetValidationRun::query()->count())->toBe(1);
});

test('allowlisted maintainer can still render a restricted synthetic fixture for supported v1 evidence', function () {
    $user = User::factory()->create();
    config(['presets.maintainer_validation.enabled' => true, 'presets.maintainer_validation.user_ids' => [(string) $user->id], 'presets.maintainer_validation.max_output_bytes' => 2_000_000]);

    $run = app(MaintainerPresetValidation::class)->renderFixture(
        $user,
        'general-web-approved',
        'business-web-laravel-vue-pg',
        '1.0.0',
    );

    expect($run->preset_version)->toBe('1.0.0')
        ->and($run->status)->toBe('rendered_not_executed')
        ->and($run->event_log[0]['execution'])->toBe('not_run');
    $manifest = json_decode(Storage::disk('private')->get("preset-validations/{$run->id}/tree/generation-manifest.json"), true, 512, JSON_THROW_ON_ERROR);
    expect($manifest['standard_profile'])->toBe(['id' => 'tor2build-standard', 'version' => '1.0.0'])
        ->and($manifest['profile_lifecycle'])->toBe('supported')
        ->and($manifest['live_verification'])->toBe('passed')
        ->and($manifest['ui_configuration']['branding'])->toBe([
            'name' => 'IAM Lite Asset Register',
            'logo' => null,
        ])
        ->and($manifest['ui_configuration']['navigation']['home_destination'])->toBe([
            'id' => 'assets',
            'route' => '/assets',
            'labels' => ['en' => 'Assets', 'km' => 'ទ្រព្យសម្បត្តិ'],
            'visible_to' => ['admin', 'staff'],
        ])
        ->and($manifest['provisional_template_basis'])->toBeNull();
    expect(Storage::disk('private')->get("preset-validations/{$run->id}/tree/backend/routes/web.php"))
        ->toContain('Route::resource')
        ->and(Storage::disk('private')->get("preset-validations/{$run->id}/tree/web/src/app.ts"))
        ->toContain('createInertiaApp', 'createI18n', 'createPinia')
        ->and(Storage::disk('private')->get("preset-validations/{$run->id}/tree/web/src/layouts/AppLayout.vue"))
        ->toContain('href="/assets"', 'switchLocale', 'href="/logout"', 'v-if="page.props.auth?.user"')
        ->and(Storage::disk('private')->get("preset-validations/{$run->id}/tree/web/src/i18n/messages.ts"))
        ->toContain("name: 'IAM Lite Asset Register'", "title: 'Assets'", "title: 'ទ្រព្យសម្បត្តិ'")
        ->and(Storage::disk('private')->get("preset-validations/{$run->id}/tree/docs/km/handover.md"))
        ->toContain('# ឯកសារប្រគល់ IAM Lite Asset Register');
});

test('maintainer CLI uses a non-conflicting preset version option and renders the requested profile', function () {
    $user = User::factory()->create();
    config(['presets.maintainer_validation.enabled' => true, 'presets.maintainer_validation.user_ids' => [(string) $user->id], 'presets.maintainer_validation.max_output_bytes' => 2_000_000]);

    $status = Artisan::call('preset:render-fixture', [
        '--actor' => (string) $user->id,
        '--preset' => 'business-web-laravel-vue-pg',
        '--preset-version' => '1.0.0',
        '--fixture' => 'general-web-approved',
    ]);

    expect($status)->toBe(0)
        ->and(Artisan::output())->toContain('business-web-laravel-vue-pg@1.0.0')
        ->and(PresetValidationRun::query()->where('preset_version', '1.0.0')->exists())->toBeTrue();
});
