<?php

use App\Domain\Generation\StandardProfileRegistry;
use App\Domain\ProjectSpec\GenerationConfiguration;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;

test('registry resolves the exact evidenced default profile without floating versions', function () {
    $registry = app(StandardProfileRegistry::class);
    $profile = $registry->default();

    expect($profile['id'])->toBe('tor2build-standard')
        ->and($profile['version'])->toBe('1.0.0')
        ->and($profile['lifecycle'])->toBe('supported')
        ->and($profile['release']['preset'])->toBe(['id' => 'business-web-laravel-vue-pg', 'version' => '1.0.0'])
        ->and($registry->releaseMetadataValid($profile))->toBeTrue()
        ->and($registry->ordinarySelectionAllowed($profile))->toBeTrue()
        ->and($registry->defaultSelectionAllowed($profile))->toBeTrue();
});

test('default selection rejects stale or changed release evidence and dependency artifacts', function () {
    $registry = app(StandardProfileRegistry::class);
    $profile = $registry->resolve('tor2build-standard', '1.0.0');

    $stale = $profile;
    $stale['evidence']['verified_at'] = '2020-01-01T00:00:00Z';
    expect($registry->releaseMetadataValid($stale))->toBeFalse()
        ->and($registry->defaultSelectionAllowed($stale))->toBeFalse();

    $changed = $profile;
    $changed['release']['artifacts'][1]['sha256'] = str_repeat('0', 64);
    expect($registry->releaseMetadataValid($changed))->toBeFalse()
        ->and($registry->defaultSelectionAllowed($changed))->toBeFalse();
});

test('a supported historical profile remains resolvable but cannot become the default without promotion evidence', function () {
    $registry = app(StandardProfileRegistry::class);
    $legacy = $registry->resolve('business-clean-legacy', '0.1.2');

    expect($registry->ordinarySelectionAllowed($legacy))->toBeTrue()
        ->and($registry->defaultSelectionAllowed($legacy))->toBeFalse();

    config(['standard_profiles.default' => ['id' => 'business-clean-legacy', 'version' => '0.1.2']]);
    expect(fn () => $registry->default())
        ->toThrow(RuntimeException::class, 'not supported with passing promotion evidence');
});

test('validating profiles remain exactly resolvable for restricted validation but are rejected by ordinary specification review', function () {
    $relativePath = 'storage/framework/testing/validating-standard-profile.json';
    $absolutePath = base_path($relativePath);
    File::ensureDirectoryExists(dirname($absolutePath));
    $profile = json_decode(File::get(base_path('packages/standards/tor2build-v1/profile.json')), true, 512, JSON_THROW_ON_ERROR);
    $profile['id'] = 'synthetic-validating-profile';
    $profile['version'] = '0.0.1';
    $profile['lifecycle'] = 'validating';
    $profile['eligible_as_default'] = false;
    $profile['evidence'] = ['status' => 'not_run', 'artifact_revision' => null, 'verified_at' => null];
    unset($profile['release']);
    File::put($absolutePath, json_encode($profile, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

    try {
        $profiles = config('standard_profiles.profiles');
        $profiles['synthetic-validating-profile@0.0.1'] = $relativePath;
        config(['standard_profiles.profiles' => $profiles]);

        $registry = app(StandardProfileRegistry::class);
        $resolved = $registry->resolve('synthetic-validating-profile', '0.0.1');
        expect($resolved['lifecycle'])->toBe('validating')
            ->and($registry->ordinarySelectionAllowed($resolved))->toBeFalse()
            ->and($registry->defaultSelectionAllowed($resolved))->toBeFalse();

        $configuration = app(GenerationConfiguration::class)->defaults('1.0.0');
        $configuration['standard_profile'] = ['id' => 'synthetic-validating-profile', 'version' => '0.0.1'];
        expect(fn () => app(GenerationConfiguration::class)->validate($configuration, []))
            ->toThrow(ValidationException::class, 'Only supported standard profile versions may be selected');
    } finally {
        File::delete($absolutePath);
    }
});
