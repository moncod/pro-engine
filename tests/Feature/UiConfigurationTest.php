<?php

use App\Domain\ProjectSpec\GenerationConfiguration;
use App\Domain\ProjectSpec\UiConfiguration;
use Illuminate\Validation\ValidationException;

test('layout recommendation records deterministic TOR signals and only a verified preset', function () {
    $ui = app(UiConfiguration::class);
    $configuration = $ui->withRecommendation(
        $ui->defaults('Asset operations'),
        [
            ['name' => 'Administrator', 'permissions' => ['Manage configuration']],
            ['name' => 'Staff', 'permissions' => ['View assigned records']],
        ],
        collect(range(1, 6))->map(fn (int $number): array => ['name' => "Workflow {$number}"])->all(),
        app(GenerationConfiguration::class)->defaults(),
    );

    expect($configuration['recommendation'])->toBe([
        'engine_version' => '1.0.0',
        'surface' => 'web_administration',
        'preset' => ['id' => 'compact-sidebar', 'version' => '1.0.0'],
        'selection_source' => 'recommendation',
        'reason_code' => 'verified_compatible_admin_layout',
        'tor_signals' => ['browser_workflow', 'multiple_roles', 'administrative_work', 'many_workflows'],
        'limitations' => [],
    ]);
    $ui->validate($configuration);
});

test('mobile scope recommends the supported adaptive bottom layout', function () {
    $ui = app(UiConfiguration::class);
    $generation = app(GenerationConfiguration::class)->defaults();
    foreach ($generation['capabilities'] as &$capability) {
        if ($capability['name'] === 'flutter_mobile') {
            $capability['state'] = 'enabled';
        }
    }
    unset($capability);

    $configuration = $ui->withRecommendation($ui->defaults('Mobile operations'), [], [], $generation);

    expect($configuration['recommendation'])->toMatchArray([
        'surface' => 'flutter_mobile',
        'preset' => ['id' => 'adaptive-bottom-navigation', 'version' => '1.0.0'],
        'reason_code' => 'verified_compatible_mobile_layout',
        'limitations' => [],
    ]);
    $ui->validate($configuration);
});

test('layout recommendation rejects client claims for an unverified preset', function () {
    $configuration = app(UiConfiguration::class)->defaults('Unsafe recommendation');
    $configuration['recommendation']['preset'] = ['id' => 'business-sidebar', 'version' => '1.0.0'];

    expect(fn () => app(UiConfiguration::class)->validate($configuration))
        ->toThrow(ValidationException::class, 'recommendation is malformed');
});

test('compact sidebar is an exact supported administration configuration', function () {
    $configuration = app(UiConfiguration::class)->compactSidebarDefaults('Admin operations');

    expect($configuration['layout'])->toBe('compact-sidebar')
        ->and($configuration['navigation']['surface'])->toBe('web_administration')
        ->and($configuration['surfaces']['web_administration'])->toBe([
            'enabled' => true,
            'target' => 'web',
            'preset' => ['id' => 'compact-sidebar', 'version' => '1.0.0'],
        ])
        ->and($configuration['surfaces']['web_portal']['enabled'])->toBeFalse();

    app(UiConfiguration::class)->validate($configuration);
});

test('business sidebar is an exact supported administration configuration', function () {
    $configuration = app(UiConfiguration::class)->businessSidebarDefaults('Business operations');

    expect($configuration['layout'])->toBe('business-sidebar')
        ->and($configuration['navigation']['surface'])->toBe('web_administration')
        ->and($configuration['surfaces']['web_administration'])->toBe([
            'enabled' => true,
            'target' => 'web',
            'preset' => ['id' => 'business-sidebar', 'version' => '1.0.0'],
        ])
        ->and($configuration['surfaces']['web_portal']['enabled'])->toBeFalse();

    app(UiConfiguration::class)->validate($configuration);
});

test('sidebar workspace is an exact supported portal configuration', function () {
    $configuration = app(UiConfiguration::class)->sidebarWorkspaceDefaults('Portal workspace');

    expect($configuration['layout'])->toBe('sidebar-workspace')
        ->and($configuration['navigation']['surface'])->toBe('web_portal')
        ->and($configuration['surfaces']['web_portal'])->toBe([
            'enabled' => true,
            'target' => 'web',
            'preset' => ['id' => 'sidebar-workspace', 'version' => '1.0.0'],
        ])
        ->and($configuration['surfaces']['web_administration']['enabled'])->toBeFalse();

    app(UiConfiguration::class)->validate($configuration);
});

test('supported mobile layouts have exact Flutter-only configurations', function (string $layout) {
    $ui = app(UiConfiguration::class);
    $configuration = $layout === 'adaptive-drawer-navigation'
        ? $ui->adaptiveDrawerNavigationDefaults('Mobile operations')
        : $ui->adaptiveBottomNavigationDefaults('Mobile operations');

    expect($configuration['layout'])->toBe($layout)
        ->and($configuration['navigation']['surface'])->toBe('flutter_mobile')
        ->and($configuration['surfaces']['flutter_mobile'])->toBe([
            'enabled' => true,
            'target' => 'mobile',
            'preset' => ['id' => $layout, 'version' => '1.0.0'],
        ])
        ->and($configuration['surfaces']['web_administration']['enabled'])->toBeFalse()
        ->and($configuration['surfaces']['web_portal']['enabled'])->toBeFalse()
        ->and($configuration['recommendation']['preset']['id'])->toBe($layout);

    $ui->validate($configuration);
})->with(['adaptive-bottom-navigation', 'adaptive-drawer-navigation']);

test('administration portal and mobile surfaces can be selected independently', function () {
    $ui = app(UiConfiguration::class);
    $configuration = $ui->defaults('Composite application');
    $configuration['surfaces']['web_administration'] = [
        'enabled' => true,
        'target' => 'web',
        'preset' => ['id' => 'business-sidebar', 'version' => '1.0.0'],
    ];
    $configuration['surfaces']['flutter_mobile'] = [
        'enabled' => true,
        'target' => 'mobile',
        'preset' => ['id' => 'adaptive-drawer-navigation', 'version' => '1.0.0'],
    ];

    $ui->validate($configuration);

    $configuration['surfaces']['flutter_mobile']['preset']['version'] = 'latest';
    expect(fn () => $ui->validate($configuration))
        ->toThrow(ValidationException::class, 'exact supported preset');
});

test('surface configuration requires an enabled primary layout', function () {
    $ui = app(UiConfiguration::class);
    $configuration = $ui->defaults('Invalid composite');
    foreach ($configuration['surfaces'] as &$surface) {
        $surface['enabled'] = false;
        $surface['preset'] = null;
    }
    unset($surface);

    expect(fn () => $ui->validate($configuration))
        ->toThrow(ValidationException::class, 'primary layout');
});

test('enabled surfaces capabilities and platforms must describe the same generation targets', function () {
    $ui = app(UiConfiguration::class);
    $configuration = $ui->defaults('Composite application');
    $configuration['surfaces']['flutter_mobile'] = [
        'enabled' => true,
        'target' => 'mobile',
        'preset' => ['id' => 'adaptive-drawer-navigation', 'version' => '1.0.0'],
    ];
    $generation = app(GenerationConfiguration::class)->defaults();
    foreach ($generation['capabilities'] as &$capability) {
        if ($capability['name'] === 'flutter_mobile') {
            $capability['state'] = 'enabled';
        }
    }
    unset($capability);
    $generation['architecture']['platforms'] = ['web', 'flutter_mobile'];

    $ui->validateGenerationCompatibility($configuration, $generation);

    $generation['architecture']['platforms'] = ['web'];
    expect(fn () => $ui->validateGenerationCompatibility($configuration, $generation))
        ->toThrow(ValidationException::class, 'platforms must exactly match');
});

test('text branding is normalized separately and must match the compatibility field', function () {
    $ui = app(UiConfiguration::class);
    $legacy = $ui->withDefaults(['brand_name' => '  Existing Brand  '], 'Project name');

    expect($legacy['branding'])->toBe(['name' => '  Existing Brand  ', 'logo' => null]);
    $ui->validate($legacy);

    $legacy['branding']['name'] = 'Different Brand';
    expect(fn () => $ui->validate($legacy))
        ->toThrow(ValidationException::class, 'valid brand name');
});

test('navigation records the exact generated destinations labels and role visibility', function () {
    $ui = app(UiConfiguration::class);
    $configuration = $ui->defaults('Navigation contract');

    expect($configuration['navigation'])->toBe([
        'version' => '1.0.0',
        'surface' => 'web_portal',
        'home_destination' => [
            'id' => 'assets',
            'route' => '/assets',
            'labels' => ['en' => 'Assets', 'km' => 'ទ្រព្យសម្បត្តិ'],
            'visible_to' => ['admin', 'staff'],
        ],
        'primary_items' => [],
        'utility_actions' => [
            ['id' => 'language_switcher', 'visible_to' => ['admin', 'staff']],
            ['id' => 'sign_out', 'visible_to' => ['admin', 'staff']],
        ],
    ]);
    $ui->validate($configuration);

    $configuration['navigation']['home_destination']['labels'] = [
        'en' => 'Equipment & Assets',
        'km' => 'ឧបករណ៍ និងទ្រព្យសម្បត្តិ',
    ];
    $ui->validate($configuration);

    $configuration['navigation']['home_destination']['route'] = '/admin';
    expect(fn () => $ui->validate($configuration))
        ->toThrow(ValidationException::class, 'unsupported destination');
});
