<?php

use App\Domain\Generation\BusinessWebPreset;
use App\Domain\Generation\PresetValidationException;
use App\Domain\ProjectSpec\CanonicalJson;
use Opis\JsonSchema\Validator;

function presetFixture(): array
{
    return json_decode(file_get_contents(dirname(__DIR__, 2).'/packages/presets/business-web/fixtures/iam-lite-approved.json'), true, 512, JSON_THROW_ON_ERROR);
}

test('business web preset renders identical reviewed input deterministically', function () {
    $preset = new BusinessWebPreset;
    $first = $preset->render(presetFixture(), true);
    $second = $preset->render(presetFixture(), true);

    expect($first)->toBe($second)
        ->and(array_keys($first))->toBe(collect(array_keys($first))->sort()->values()->all())
        ->and($first)->toHaveKeys([
            'backend/composer.json', 'backend/openapi.json', 'backend/tests/Feature/AssetAccessTest.php',
            'backend/composer.lock', 'backend/app/Http/Controllers/AssetController.php',
            'web/package.json', 'web/package-lock.json', 'web/src/api/client.ts', 'web/src/views/AssetsView.vue', 'generation-manifest.json',
        ]);
    $manifest = json_decode($first['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
    $openApi = json_decode($first['backend/openapi.json'], true, 512, JSON_THROW_ON_ERROR);
    expect($manifest['live_verification'])->toBe('passed')
        ->and($manifest['source_template_sha256'])->toMatch('/^[a-f0-9]{64}$/')
        ->and($manifest['maintainer_validation'])->toBeTrue()
        ->and($manifest['snapshot_id'])->toBe(presetFixture()['snapshot_id'])
        ->and($manifest['ui_configuration'])->toBe(presetFixture()['ui_configuration'])
        ->and($manifest['openapi_sha256'])->toBe(hash('sha256', CanonicalJson::encode($openApi)));
    expect($first['backend/app/Http/Controllers/AssetController.php'])->toContain("where('province_id'")
        ->and($first['backend/tests/Feature/AssetAccessTest.php'])->toContain('assertNotFound')
        ->and($first['web/src/views/AssetsView.vue'])->toContain('role="alert"')
        ->and($first['web/src/App.vue'])->toContain('IAM Lite Asset Register')
        ->and($first['web/src/App.vue'])->not->toContain('PROJECT_NAME')
        ->and(collect(array_keys($first))->filter(fn (string $path) => str_contains($path, '..') || str_starts_with($path, '/')))->toBeEmpty()
        ->and(implode("\n", $first))->not->toContain('WorkspaceAuthorizer')
        ->not->toContain('OPENAI_API_KEY')->not->toContain('DOCUMENT_WORKER_TOKEN');
    foreach (array_keys($openApi['components']['schemas']['Asset']['properties']) as $property) {
        expect($first['web/src/api/client.ts'])->toContain($property);
    }
});

test('preset rejects UI configuration that the maintained template cannot reproduce', function () {
    $fixture = presetFixture();
    $fixture['fixture'] = null;
    $fixture['ui_configuration']['appearance'] = 'dark';

    expect(fn () => (new BusinessWebPreset)->render($fixture))
        ->toThrow(PresetValidationException::class, 'Unsupported or unsafe UI configuration');
});

test('synthetic fixture is unavailable to ordinary generation', function () {
    expect(fn () => (new BusinessWebPreset)->render(presetFixture()))
        ->toThrow(PresetValidationException::class, 'maintainer validation');
});

test('preset rejects unsafe identifiers unsupported technology and missing dependencies', function () {
    $fixture = presetFixture();
    $fixture['fixture'] = null;
    $fixture['modules'] = ['assets', 'flutter'];
    $fixture['entities'][1]['table'] = '../control_plane';
    $fixture['entities'][1]['fields'][0]['relation']['target'] = 'MissingProvince';
    $fixture['requirements'][0]['code'] = 'DROP TABLE';

    expect(fn () => (new BusinessWebPreset)->render($fixture))
        ->toThrow(PresetValidationException::class, 'Unsupported module flutter');
});

test('manifest enables ordinary generation after isolated P10 verification', function () {
    $root = dirname(__DIR__, 2).'/packages/presets/business-web';
    $manifest = json_decode(file_get_contents($root.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $schema = json_decode(file_get_contents($root.'/manifest.schema.json'));
    $validation = (new Validator)->validate(json_decode(json_encode($manifest, JSON_THROW_ON_ERROR)), $schema);
    expect($manifest['id'])->toBe(BusinessWebPreset::ID)
        ->and($manifest['version'])->toBe(BusinessWebPreset::VERSION)
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and($manifest['live_verification']['ordinary_generation_enabled'])->toBeTrue()
        ->and($manifest['live_verification']['maintainer_fixture_only'])->toBeFalse()
        ->and($manifest['live_verification']['status'])->toBe('passed')
        ->and($validation->isValid())->toBeTrue();
});
