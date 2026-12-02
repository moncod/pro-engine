<?php

use App\Domain\Generation\Tor2BuildStandardV1Preset;

test('v1 text branding is reproduced safely in generated TypeScript JSON and documents', function () {
    $fixture = json_decode(file_get_contents(
        dirname(__DIR__, 2).'/packages/presets/business-web/versions/1.0.0/fixtures/general-web-approved.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $brandName = "Children's R&D";
    $fixture['project']['name'] = $brandName;
    $fixture['ui_configuration']['brand_name'] = $brandName;
    $fixture['ui_configuration']['branding']['name'] = $brandName;
    $fixture['ui_configuration']['navigation']['home_destination']['labels'] = [
        'en' => "Equipment's & Assets",
        'km' => 'ឧបករណ៍ និងទ្រព្យសម្បត្តិ',
    ];

    $files = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $bruno = json_decode($files['bruno/bruno.json'], true, 512, JSON_THROW_ON_ERROR);
    $manifest = json_decode($files['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);

    expect($files['web/src/i18n/messages.ts'])
        ->toContain("name: 'Children\\'s R&D'")
        ->toContain("title: 'Equipment\\'s & Assets'")
        ->toContain("title: 'ឧបករណ៍ និងទ្រព្យសម្បត្តិ'")
        ->not->toContain('&#039;', '&amp;')
        ->and($bruno['name'])->toBe("Children's R&D API")
        ->and($files['docs/en/handover.md'])->toStartWith("# Children's R&D handover")
        ->and($files['docs/km/handover.md'])->toStartWith("# ឯកសារប្រគល់ Children's R&D")
        ->and($manifest['ui_configuration']['branding'])->toBe([
            'name' => $brandName,
            'logo' => null,
        ])
        ->and($manifest['ui_configuration']['navigation']['home_destination']['labels'])->toBe([
            'en' => "Equipment's & Assets",
            'km' => 'ឧបករណ៍ និងទ្រព្យសម្បត្តិ',
        ])
        ->and($manifest['ui_configuration']['navigation']['utility_actions'])->toBe([
            ['id' => 'language_switcher', 'visible_to' => ['admin', 'staff']],
            ['id' => 'sign_out', 'visible_to' => ['admin', 'staff']],
        ])
        ->and($files['backend/config/pulse.php'])
        ->toContain("env('PULSE_DB_CONNECTION', env('DB_CONNECTION', 'pgsql'))")
        ->and($files['backend/config/queue.php'])
        ->toContain("'redis' => [", "'driver' => 'redis'")
        ->and($files['backend/.env.example'])
        ->toContain('QUEUE_CONNECTION=redis', 'REDIS_HOST=redis')
        ->and($files['backend/phpunit.xml'])
        ->toContain('name="QUEUE_CONNECTION" value="redis" force="true"')
        ->and($files['backend/tests/Feature/AssetAccessTest.php'])
        ->toContain("'active' => true")
        ->and($files['backend/resources/views/app.blade.php'])
        ->toContain("public_path('build/.vite/manifest.json')")
        ->not->toContain("base_path('../web/dist/.vite/manifest.json')")
        ->and($files['backend/routes/api.php'])
        ->toContain("name('api.')")
        ->and($files['web/src/layouts/AppLayout.vue'])
        ->toContain('() => page.props.locale', "locale.value = value === 'km' ? 'km' : 'en'");
});
