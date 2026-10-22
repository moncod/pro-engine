<?php

use App\Domain\Generation\PresetRegistry;
use App\Domain\Generation\PresetRendererRegistry;
use RuntimeException;

test('registry resolves the exact supported default without floating versions', function () {
    $registry = app(PresetRegistry::class);
    $preset = $registry->default();

    expect($preset['id'])->toBe('business-web-laravel-vue-pg')
        ->and($preset['version'])->toBe('1.0.0')
        ->and($preset['lifecycle'])->toBe('supported')
        ->and($registry->ordinaryGenerationAllowed($preset))->toBeTrue();
});

test('registry rejects unregistered versions instead of silently migrating a project', function () {
    expect(fn () => app(PresetRegistry::class)->resolve('business-web-laravel-vue-pg', 'latest'))
        ->toThrow(RuntimeException::class, 'Unknown preset binding');
});

test('non-supported preset lifecycle is never eligible for ordinary generation', function () {
    $manifest = app(PresetRegistry::class)->resolve('business-web-laravel-vue-pg', '1.0.0');
    $manifest['lifecycle'] = 'validating';

    expect(app(PresetRegistry::class)->ordinaryGenerationAllowed($manifest))->toBeFalse();
});

test('renderer registry binds execution to the exact immutable preset version', function () {
    $renderer = app(PresetRendererRegistry::class)->resolve('business-web-laravel-vue-pg', '0.1.2');

    expect($renderer->id())->toBe('business-web-laravel-vue-pg')
        ->and($renderer->version())->toBe('0.1.2')
        ->and(fn () => app(PresetRendererRegistry::class)->resolve('business-web-laravel-vue-pg', '9.9.9'))
        ->toThrow(RuntimeException::class, 'No renderer is registered');
});

test('verified v1 is registered for ordinary generation while retaining an exact renderer binding', function () {
    $registry = app(PresetRegistry::class);
    $preset = $registry->resolve('business-web-laravel-vue-pg', '1.0.0');
    $renderer = app(PresetRendererRegistry::class)->resolve('business-web-laravel-vue-pg', '1.0.0');

    expect($preset['lifecycle'])->toBe('supported')
        ->and($registry->ordinaryGenerationAllowed($preset))->toBeTrue()
        ->and($renderer->version())->toBe('1.0.0');
});
