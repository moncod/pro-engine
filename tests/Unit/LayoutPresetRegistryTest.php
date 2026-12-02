<?php

use App\Domain\Generation\AdaptiveBottomNavigationLayoutRenderer;
use App\Domain\Generation\AdaptiveDrawerNavigationLayoutRenderer;
use App\Domain\Generation\BusinessSidebarLayoutRenderer;
use App\Domain\Generation\CompactSidebarLayoutRenderer;
use App\Domain\Generation\LayoutPresetRegistry;
use App\Domain\Generation\LayoutPresetRendererRegistry;
use App\Domain\Generation\SidebarWorkspaceLayoutRenderer;
use App\Domain\Generation\TopNavigationLayoutRenderer;
use App\Domain\Generation\Tor2BuildStandardV1Preset;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

uses(TestCase::class);

test('business sidebar has a versioned schema-valid supported contract', function () {
    $root = base_path('packages/layout-presets');
    $schema = json_decode((string) file_get_contents($root.'/manifest.schema.json'));
    $manifest = json_decode((string) file_get_contents($root.'/web-administration/business-sidebar/versions/1.0.0/manifest.json'));
    $result = (new Validator)->validate($manifest, $schema);

    expect($result->isValid())->toBeTrue();

    $resolved = app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0');
    expect($resolved['surface'])->toBe('web_administration')
        ->and($resolved['lifecycle'])->toBe('supported')
        ->and($resolved['selection'])->toBe([
            'ordinary_enabled' => true,
            'restricted_validation_only' => false,
        ])
        ->and($resolved['renderer'])->toBe([
            'status' => 'implemented',
            'binding' => BusinessSidebarLayoutRenderer::class,
        ]);
});

test('supported business sidebar can enter ordinary generation', function () {
    $registry = app(LayoutPresetRegistry::class);
    $manifest = $registry->resolve('web_administration', 'business-sidebar', '1.0.0');

    expect($registry->restrictedValidationAllowed($manifest))->toBeFalse()
        ->and($registry->ordinarySelectionAllowed($manifest))->toBeTrue()
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'web_administration', 'business-sidebar', '1.0.0', false,
        ))->toBeInstanceOf(BusinessSidebarLayoutRenderer::class);
});

test('layout registry requires exact immutable bindings', function () {
    $registry = app(LayoutPresetRegistry::class);

    expect($registry->all())->toHaveCount(6)
        ->and(fn () => $registry->resolve('web_administration', 'business-sidebar', 'latest'))
        ->toThrow(RuntimeException::class, 'Unknown layout preset');
});

test('adaptive drawer navigation has a schema-valid supported ordinary contract', function () {
    $root = base_path('packages/layout-presets');
    $schema = json_decode((string) file_get_contents($root.'/manifest.schema.json'));
    $manifest = json_decode((string) file_get_contents(
        $root.'/flutter-mobile/adaptive-drawer-navigation/versions/1.0.0/manifest.json',
    ));
    $registry = app(LayoutPresetRegistry::class);
    $resolved = $registry->resolve('flutter_mobile', 'adaptive-drawer-navigation', '1.0.0');

    expect((new Validator)->validate($manifest, $schema)->isValid())->toBeTrue()
        ->and($resolved['lifecycle'])->toBe('supported')
        ->and($resolved['selection'])->toBe([
            'ordinary_enabled' => true,
            'restricted_validation_only' => false,
        ])
        ->and($resolved['evidence']['status'])->toBe('passed')
        ->and($registry->ordinarySelectionAllowed($resolved))->toBeTrue()
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'flutter_mobile', 'adaptive-drawer-navigation', '1.0.0', false,
        ))->toBeInstanceOf(AdaptiveDrawerNavigationLayoutRenderer::class);
});

test('adaptive bottom navigation has a schema-valid supported ordinary contract', function () {
    $root = base_path('packages/layout-presets');
    $schema = json_decode((string) file_get_contents($root.'/manifest.schema.json'));
    $manifest = json_decode((string) file_get_contents(
        $root.'/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0/manifest.json',
    ));
    $registry = app(LayoutPresetRegistry::class);
    $resolved = $registry->resolve('flutter_mobile', 'adaptive-bottom-navigation', '1.0.0');

    expect((new Validator)->validate($manifest, $schema)->isValid())->toBeTrue()
        ->and($resolved['lifecycle'])->toBe('supported')
        ->and($resolved['selection'])->toBe([
            'ordinary_enabled' => true,
            'restricted_validation_only' => false,
        ])
        ->and($resolved['evidence']['status'])->toBe('passed')
        ->and($registry->ordinarySelectionAllowed($resolved))->toBeTrue()
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'flutter_mobile', 'adaptive-bottom-navigation', '1.0.0', false,
        ))->toBeInstanceOf(AdaptiveBottomNavigationLayoutRenderer::class);
});

test('restricted adaptive bottom renderer installs a locked bilingual Flutter source tree deterministically', function () {
    $fixture = json_decode((string) file_get_contents(
        base_path('packages/presets/business-web/versions/1.0.0/fixtures/general-web-approved.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $base = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $renderer = app(LayoutPresetRendererRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-bottom-navigation', '1.0.0', true,
    );
    $first = $renderer->apply($base, true);
    $second = $renderer->apply($base, true);
    $ordinary = $renderer->apply($base, false);
    $manifest = json_decode($first['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
    $ordinaryManifest = json_decode($ordinary['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);

    expect($base)->not->toHaveKey('backend/app/Http/Controllers/Api/V1/MobileSessionController.php')
        ->and($renderer)->toBeInstanceOf(AdaptiveBottomNavigationLayoutRenderer::class)
        ->and($first)->toBe($second)
        ->and($first)->toHaveKeys([
            'backend/app/Http/Controllers/Api/V1/MobileSessionController.php',
            'backend/tests/Feature/MobileAuthenticationTest.php',
            'mobile/pubspec.yaml',
            'mobile/pubspec.lock',
            'mobile/lib/main.dart',
            'mobile/lib/src/app.dart',
            'mobile/lib/src/api/api_client.dart',
            'mobile/lib/src/l10n/app_localizations.dart',
            'mobile/lib/src/navigation/adaptive_bottom_shell.dart',
            'mobile/lib/src/offline/sqlcipher_offline_store.dart',
            'mobile/lib/src/offline/sync_engine.dart',
            'mobile/test/adaptive_bottom_shell_test.dart',
            'mobile/test/sync_engine_test.dart',
            'mobile/openapi.json',
        ])
        ->and(array_keys($first))->not->toContain('mobile/.dart_tool/package_config.json')
        ->and($first['mobile/openapi.json'])->toBe($first['backend/openapi.json'])
        ->and($first['backend/routes/api.php'])->toContain(
            '/v1/mobile/session',
            "Route::prefix('v1/mobile')",
            "Route::get('/devices'",
        )
        ->and($first['backend/database/migrations/2026_01_01_000002_create_authorization_and_audit_tables.php'])
        ->toContain('device_id_hash', 'device_name')
        ->and($first['mobile/lib/src/l10n/app_localizations.dart'])
        ->toContain("'en'", "'km'", 'ទិន្នន័យគំរូសិប្បនិម្មិត')
        ->and($manifest['layout_presets'])->toContain([
            'surface' => 'flutter_mobile',
            'id' => 'adaptive-bottom-navigation',
            'version' => '1.0.0',
            'lifecycle' => 'validating',
            'validation_scope' => 'restricted_synthetic',
            'evidence' => 'not_run',
        ])
        ->and($ordinaryManifest['layout_presets'])->toContain([
            'surface' => 'flutter_mobile',
            'id' => 'adaptive-bottom-navigation',
            'version' => '1.0.0',
            'lifecycle' => 'supported',
            'validation_scope' => 'ordinary_approved',
            'evidence' => 'passed',
        ]);
});

test('adaptive drawer renderer installs deterministic restricted and ordinary behavior', function () {
    $fixture = json_decode((string) file_get_contents(
        base_path('packages/presets/business-web/versions/1.0.0/fixtures/general-web-approved.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $base = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $renderer = app(LayoutPresetRendererRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-drawer-navigation', '1.0.0', true,
    );
    $first = $renderer->apply($base, true);
    $second = $renderer->apply($base, true);
    $ordinary = $renderer->apply($base, false);
    $manifest = json_decode($first['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
    $ordinaryManifest = json_decode($ordinary['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);

    expect($renderer)->toBeInstanceOf(AdaptiveDrawerNavigationLayoutRenderer::class)
        ->and($first)->toBe($second)
        ->and($first)->toHaveKeys([
            'mobile/lib/src/navigation/adaptive_drawer_shell.dart',
            'mobile/test/adaptive_drawer_shell_test.dart',
            'mobile/lib/src/offline/sqlcipher_offline_store.dart',
            'backend/app/Http/Controllers/Api/V1/MobileSessionController.php',
        ])
        ->and($first)->not->toHaveKeys([
            'mobile/lib/src/navigation/adaptive_bottom_shell.dart',
            'mobile/test/adaptive_bottom_shell_test.dart',
        ])
        ->and($first['mobile/lib/src/app.dart'])->toContain('AdaptiveDrawerShell')
        ->and($manifest['layout_presets'])->toContain([
            'surface' => 'flutter_mobile',
            'id' => 'adaptive-drawer-navigation',
            'version' => '1.0.0',
            'lifecycle' => 'validating',
            'validation_scope' => 'restricted_synthetic',
            'evidence' => 'not_run',
        ])
        ->and($ordinaryManifest['layout_presets'])->toContain([
            'surface' => 'flutter_mobile',
            'id' => 'adaptive-drawer-navigation',
            'version' => '1.0.0',
            'lifecycle' => 'supported',
            'validation_scope' => 'ordinary_approved',
            'evidence' => 'passed',
        ]);
});

test('restricted adaptive drawer foundation evidence contributes to the supported preset', function () {
    $root = base_path('packages/layout-presets/flutter-mobile/adaptive-drawer-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-generated-drawer.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-drawer-navigation', '1.0.0',
    );

    expect($evidence)->toMatchArray([
        'layout_preset' => 'adaptive-drawer-navigation@1.0.0',
        'scope' => 'restricted_generated_flutter_drawer_foundation',
        'status' => 'passed',
        'artifact_revision' => '35587b03b2df3cef73eedc3e95456cfabf7cda4ab5c95e69b59acf6cb5f23ffd',
        'artifact' => [
            'materialized_files' => 187,
            'manifest_listed_files' => 186,
            'mobile_files' => 91,
            'analysis' => 'passed',
            'tests_passed' => 10,
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted adaptive drawer archive evidence contributes to the supported preset', function () {
    $root = base_path('packages/layout-presets/flutter-mobile/adaptive-drawer-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-independent-archive.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-drawer-navigation', '1.0.0',
    );

    expect($evidence['artifact_revision'])->toBe('35587b03b2df3cef73eedc3e95456cfabf7cda4ab5c95e69b59acf6cb5f23ffd')
        ->and($evidence['source_archive'])->toMatchArray([
            'sha256' => 'ddc6cc742465b0d82038764ad7bd81d1ba0b10b9ecc7931011604258a93af6d3',
            'bytes' => 284798,
            'materialized_files' => 187,
            'independent_extract' => true,
            'locked_install' => 'passed',
        ])
        ->and($evidence['backend']['tests'])->toBe(16)
        ->and($evidence['backend']['assertions'])->toBe(119)
        ->and($evidence['web']['production_build'])->toBe('passed')
        ->and($evidence['mobile']['tests'])->toBe(10)
        ->and($evidence['mobile']['android_debug_apk_sha256'])->toBe('9784c77f28c32ee7cff9dbfe9b859732b168c9007d3d72c92c96b9683176715e')
        ->and($evidence['mobile']['ios_simulator_runner_sha256'])->toBe('03f4cc031e0f3aa8d768f7693450b3bff1b77f43e32a2dfb2a28ccb1685f32f7')
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('adaptive drawer ordinary project export evidence binds the promoted preset', function () {
    $root = base_path('packages/layout-presets/flutter-mobile/adaptive-drawer-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/ordinary-project-export.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-drawer-navigation', '1.0.0',
    );

    expect($evidence)->toMatchArray([
        'layout_preset' => 'adaptive-drawer-navigation@1.0.0',
        'scope' => 'maintained_ordinary_project_generation_and_export',
        'status' => 'passed',
    ])
        ->and($evidence['candidate_artifact_revision'])->toBe($manifest['evidence']['artifact_revision'])
        ->and($evidence['verification'])->toMatchArray([
            'generation_mode' => 'ordinary',
            'approved_binding' => 'flutter_mobile/adaptive-drawer-navigation@1.0.0',
            'base_archive' => 'passed',
            'portable_export' => 'passed',
            'export_status' => 'verified',
            'manifest_binding' => 'matched',
            'versioned_shell_bytes' => 'matched',
            'shared_openapi_contract' => 'matched',
        ])
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('adaptive bottom offline sync evidence contributes to the supported preset', function () {
    $root = base_path('packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-offline-sync.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-bottom-navigation', '1.0.0',
    );

    expect($evidence)->toMatchArray([
        'layout_preset' => 'adaptive-bottom-navigation@1.0.0',
        'scope' => 'restricted_generated_mobile_offline_sync',
        'status' => 'passed',
        'artifact_revision' => 'be1371e20872f945a993db61eb92988880fbe68b19ca4118c9509f4828e3e604',
        'artifact' => [
            'materialized_files' => 187,
            'manifest_listed_files' => 186,
            'mobile_files' => 91,
        ],
        'verification' => [
            'encrypted_database' => 'sqflite_sqlcipher@3.4.1 locked',
            'database_key' => '32 random bytes in platform secure storage',
            'analysis' => 'passed',
            'all_widget_and_unit_tests' => 10,
            'sync_tests' => 4,
            'android_native_build' => 'passed',
            'ios_native_build' => 'passed',
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('adaptive bottom independent archive evidence contributes to the supported preset', function () {
    $root = base_path('packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-independent-archive.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-bottom-navigation', '1.0.0',
    );

    expect($evidence)->toMatchArray([
        'layout_preset' => 'adaptive-bottom-navigation@1.0.0',
        'scope' => 'restricted_independent_source_archive_install',
        'status' => 'passed',
        'artifact_revision' => 'be1371e20872f945a993db61eb92988880fbe68b19ca4118c9509f4828e3e604',
        'source_archive' => [
            'sha256' => '9f52077b5affcae91f4f1c10dc02cabc82395529aad5a849c630ad60f323a44f',
            'bytes' => 284793,
            'materialized_files' => 187,
            'safe_entries' => true,
            'independent_extract' => true,
            'locked_install' => 'passed',
        ],
        'backend' => ['postgresql_migrate_and_seed' => 'passed', 'tests' => 16, 'assertions' => 119, 'pint' => 'passed', 'phpstan' => 'passed'],
        'web' => ['typecheck' => 'passed', 'tests' => 1, 'production_build' => 'passed', 'npm_audit_vulnerabilities' => 0],
        'mobile' => [
            'analysis' => 'passed',
            'tests' => 10,
            'android_debug_apk_sha256' => '11d961bd67f6c61673cd4b0af4ad4a4829004108e9356d9775dc93b11362aeb5',
            'android_debug_apk_bytes' => 167683553,
            'ios_simulator_runner_sha256' => '03f4cc031e0f3aa8d768f7693450b3bff1b77f43e32a2dfb2a28ccb1685f32f7',
            'ios_simulator_runner_bytes' => 106136,
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('adaptive bottom ordinary project export evidence binds the promoted preset', function () {
    $root = base_path('packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/ordinary-project-export.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-bottom-navigation', '1.0.0',
    );

    expect($evidence)->toMatchArray([
        'layout_preset' => 'adaptive-bottom-navigation@1.0.0',
        'scope' => 'maintained_ordinary_project_generation_and_export',
        'status' => 'passed',
    ])
        ->and($evidence['candidate_artifact_revision'])->toBe($manifest['evidence']['artifact_revision'])
        ->and($evidence['verification'])->toMatchArray([
            'generation_mode' => 'ordinary',
            'approved_binding' => 'flutter_mobile/adaptive-bottom-navigation@1.0.0',
            'base_archive' => 'passed',
            'portable_export' => 'passed',
            'export_status' => 'verified',
            'manifest_binding' => 'matched',
            'versioned_shell_bytes' => 'matched',
            'shared_openapi_contract' => 'matched',
        ])
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('adaptive bottom generated Flutter evidence contributes to the supported preset', function () {
    $root = base_path('packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-generated-mobile.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-bottom-navigation', '1.0.0',
    );

    expect($evidence)->toMatchArray([
        'layout_preset' => 'adaptive-bottom-navigation@1.0.0',
        'scope' => 'restricted_generated_flutter_foundation',
        'status' => 'passed',
        'artifact_revision' => '16323ee743bd6464336aaa17e0b0db9e124cf78608119f7870dce70f41bef20c',
        'artifact' => [
            'materialized_files' => 181,
            'manifest_listed_files' => 180,
            'mobile_files' => 85,
            'locked_dependencies' => true,
            'shared_openapi_contract' => true,
            'analysis' => 'passed',
            'tests_passed' => 6,
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('adaptive bottom Android and iOS build evidence contributes to the supported preset', function () {
    $root = base_path('packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-platform-builds.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-bottom-navigation', '1.0.0',
    );

    expect($evidence)->toMatchArray([
        'layout_preset' => 'adaptive-bottom-navigation@1.0.0',
        'scope' => 'restricted_generated_flutter_platform_builds',
        'status' => 'passed',
        'artifact_revision' => '16323ee743bd6464336aaa17e0b0db9e124cf78608119f7870dce70f41bef20c',
        'verification' => [
            'analysis' => 'passed',
            'widget_tests' => ['passed' => 6, 'failed' => 0],
            'android' => [
                'target' => 'debug APK',
                'status' => 'passed',
                'sha256' => 'e2bfa8728079ecffb46331b6d110255464da01463ab16b0798986f46640de6c0',
                'bytes' => 153059196,
            ],
            'ios' => [
                'target' => 'unsigned debug simulator application',
                'status' => 'passed',
                'runner_sha256' => '03f4cc031e0f3aa8d768f7693450b3bff1b77f43e32a2dfb2a28ccb1685f32f7',
                'runner_bytes' => 106136,
                'code_signing' => 'not_applicable_simulator',
            ],
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('adaptive bottom mobile authentication evidence contributes to the supported preset', function () {
    $root = base_path('packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-mobile-authentication.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve(
        'flutter_mobile', 'adaptive-bottom-navigation', '1.0.0',
    );

    expect($evidence)->toMatchArray([
        'layout_preset' => 'adaptive-bottom-navigation@1.0.0',
        'scope' => 'restricted_generated_mobile_authentication',
        'status' => 'passed',
        'artifact_revision' => '16323ee743bd6464336aaa17e0b0db9e124cf78608119f7870dce70f41bef20c',
        'backend' => [
            'focused_tests' => 5,
            'focused_assertions' => 39,
            'full_tests' => 16,
            'full_assertions' => 119,
            'database' => 'isolated PostgreSQL 17',
            'openapi_mobile_paths' => 3,
        ],
        'flutter' => [
            'secure_storage' => 'flutter_secure_storage@9.2.4 locked',
            'analysis' => 'passed',
            'session_tests' => 3,
            'all_widget_and_unit_tests' => 6,
            'android_native_build' => 'passed',
            'ios_native_build' => 'passed',
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('sidebar workspace has an immutable schema-valid supported ordinary contract', function () {
    $root = base_path('packages/layout-presets');
    $schema = json_decode((string) file_get_contents($root.'/manifest.schema.json'));
    $manifest = json_decode((string) file_get_contents(
        $root.'/web-portal/sidebar-workspace/versions/1.0.0/manifest.json',
    ));
    $result = (new Validator)->validate($manifest, $schema);
    $registry = app(LayoutPresetRegistry::class);
    $resolved = $registry->resolve('web_portal', 'sidebar-workspace', '1.0.0');

    expect($result->isValid())->toBeTrue()
        ->and($resolved)->toMatchArray([
            'id' => 'sidebar-workspace',
            'version' => '1.0.0',
            'surface' => 'web_portal',
            'target' => 'web',
            'lifecycle' => 'supported',
            'selection' => [
                'ordinary_enabled' => true,
                'restricted_validation_only' => false,
            ],
            'renderer' => ['status' => 'implemented', 'binding' => SidebarWorkspaceLayoutRenderer::class],
            'evidence' => [
                'status' => 'passed',
                'artifact_revision' => '7ec819873cb2802e15f50dd92b4bc933220133f532ac2e540757e703a27ba779',
                'verified_at' => '2026-10-21T13:44:59+07:00',
            ],
        ])
        ->and($registry->restrictedValidationAllowed($resolved))->toBeFalse()
        ->and($registry->ordinarySelectionAllowed($resolved))->toBeTrue()
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'web_portal', 'sidebar-workspace', '1.0.0', false,
        ))->toBeInstanceOf(SidebarWorkspaceLayoutRenderer::class)
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'web_portal', 'sidebar-workspace', '1.0.0', true,
        ))->toBeInstanceOf(SidebarWorkspaceLayoutRenderer::class);
});

test('sidebar workspace includes typed semantic tokens and an accessible adaptive shell', function () {
    $root = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0');
    $tokens = (string) file_get_contents($root.'/src/tokens.ts');
    $styles = (string) file_get_contents($root.'/src/tokens.css');
    $shell = (string) file_get_contents($root.'/src/SidebarWorkspaceShell.vue');
    $navigation = (string) file_get_contents($root.'/src/navigation.ts');
    $exports = (string) file_get_contents($root.'/src/index.ts');

    expect($tokens)
        ->toContain('sidebarWorkspaceTokens', 'sidebarCompact', 'sidebarExpanded')
        ->and($styles)
        ->toContain('--sw-color-brand', '--sw-size-sidebar-compact', '--sw-size-sidebar-expanded')
        ->and($shell)
        ->toContain("import './tokens.css'")
        ->toContain('aria-current', 'aria-controls', 'skip-link', 'drawer-trigger', 'desktop-expand')
        ->toContain("'update:expanded'", "'update:drawerOpen'")
        ->toContain("props.language === 'km'", 'destination.visible !== false')
        ->toContain('@media (max-width: 47.99rem)', '@media (prefers-reduced-motion: reduce)')
        ->and($navigation)
        ->toContain('roles.some((role)', "currentUrl.startsWith('/assets')")
        ->and($exports)
        ->toContain('SidebarWorkspaceShell', 'sidebarWorkspaceTokens', 'SidebarWorkspaceGroup');
});

test('restricted sidebar workspace renderer installs the exact shell deterministically', function () {
    $fixture = json_decode((string) file_get_contents(
        base_path('packages/presets/business-web/versions/1.0.0/fixtures/general-web-approved.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $base = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $renderer = app(LayoutPresetRendererRegistry::class)->resolve(
        'web_portal', 'sidebar-workspace', '1.0.0', true,
    );
    $first = $renderer->apply($base, true);
    $second = $renderer->apply($base, true);
    $versionRoot = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0/src');
    $manifest = json_decode($first['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);

    expect($first)->toBe($second)
        ->and($first['web/src/layout-presets/sidebar-workspace/SidebarWorkspaceShell.vue'])
        ->toBe((string) file_get_contents($versionRoot.'/SidebarWorkspaceShell.vue'))
        ->and($first['web/src/layouts/AppLayout.vue'])
        ->toContain('SidebarWorkspaceShell', 'buildSidebarWorkspaceNavigation', "router.post('/logout')")
        ->and($first['backend/app/Http/Middleware/HandleInertiaRequests.php'])
        ->toContain("'roles' => \$request->user()->getRoleNames()->values()->all()")
        ->and($first['backend/tests/Feature/SidebarWorkspaceNavigationTest.php'])
        ->toContain("where('auth.user', null)", "Role::findOrCreate('staff', 'web')", "'active' => true")
        ->and($manifest['layout_preset'])->toBe([
            'surface' => 'web_portal',
            'id' => 'sidebar-workspace',
            'version' => '1.0.0',
            'lifecycle' => 'validating',
            'validation_scope' => 'restricted_synthetic',
            'evidence' => 'not_run',
        ])
        ->and($renderer->apply($base)['generation-manifest.json'])
        ->toContain('"lifecycle": "supported"', '"validation_scope": "ordinary"', '"evidence": "passed"');
});

test('restricted sidebar workspace generated web evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-generated-web.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'sidebar-workspace', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'sidebar-workspace@1.0.0',
        'scope' => 'restricted_generated_web',
        'status' => 'passed',
        'artifact_revision' => '7ec819873cb2802e15f50dd92b4bc933220133f532ac2e540757e703a27ba779',
        'artifact' => [
            'materialized_files' => 101,
            'manifest_listed_files' => 100,
            'typecheck' => 'passed',
            'tests_passed' => 1,
            'production_build' => 'passed',
            'modules_transformed' => 662,
        ],
    ])
        ->and($evidence['fixture']['component_tests_passed'])->toBe(12)
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted sidebar workspace browser evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-browser.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'sidebar-workspace', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'sidebar-workspace@1.0.0',
        'scope' => 'restricted_synthetic_fixture',
        'status' => 'passed',
        'artifact_revision' => '7ec819873cb2802e15f50dd92b4bc933220133f532ac2e540757e703a27ba779',
        'tests' => ['passed' => 3, 'failed' => 0],
    ])
        ->and($evidence['viewports'])->toHaveCount(3)
        ->and($evidence['visual_inspection']['status'])->toBe('passed')
        ->and($evidence['visual_inspection']['screenshots'])->toBe(['desktop.png', 'tablet.png', 'phone.png'])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted sidebar workspace backend integration evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-backend-integration.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'sidebar-workspace', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'sidebar-workspace@1.0.0',
        'scope' => 'restricted_generated_backend',
        'status' => 'passed',
        'artifact_revision' => '7ec819873cb2802e15f50dd92b4bc933220133f532ac2e540757e703a27ba779',
        'test_file_sha256' => '64bee90e18562bc44c0d0fb39cc2c870e4706e45c173049174c049d1c71a2d39',
        'tests' => ['passed' => 2, 'failed' => 0, 'assertions' => 20, 'warnings' => 0],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted sidebar workspace backend full-suite evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-backend-suite.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'sidebar-workspace', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'sidebar-workspace@1.0.0',
        'scope' => 'restricted_generated_backend_full_suite',
        'status' => 'passed',
        'artifact_revision' => '7ec819873cb2802e15f50dd92b4bc933220133f532ac2e540757e703a27ba779',
        'tests' => ['passed' => 13, 'failed' => 0, 'assertions' => 100, 'warnings' => 0],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted sidebar workspace regeneration evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-regeneration.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'sidebar-workspace', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'sidebar-workspace@1.0.0',
        'scope' => 'restricted_synthetic_regeneration',
        'status' => 'passed',
        'artifact' => [
            'independent_generations' => 2,
            'files_per_generation' => 101,
            'comparison' => 'relative_path_and_sha256',
            'mismatches' => 0,
            'generation_manifest_sha256' => '7ec819873cb2802e15f50dd92b4bc933220133f532ac2e540757e703a27ba779',
            'dotfiles_included' => true,
        ],
        'preservation' => [
            'scenario' => 'nested pre-existing manual file',
            'result' => 'generation_rejected_without_mutation',
            'files_before' => 1,
            'files_after' => 1,
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted sidebar workspace source archive evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-source-archive.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'sidebar-workspace', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'sidebar-workspace@1.0.0',
        'scope' => 'restricted_synthetic_source_archive',
        'status' => 'passed',
        'artifact_revision' => '7ec819873cb2802e15f50dd92b4bc933220133f532ac2e540757e703a27ba779',
        'archive' => [
            'sha256' => '344a0924ae578f7b76caa97b997dc99dd836f0edddb8ba30a1faaa6cb0d91406',
            'bytes' => 152936,
            'files' => 101,
            'manifest_listed_files' => 100,
            'copy_hash_matched' => true,
            'zip_integrity' => 'passed',
            'unsafe_paths' => 0,
            'extracted_tree_mismatches' => 0,
            'manifest_hash_mismatches' => 0,
        ],
        'verification' => [
            'backend' => ['tests_passed' => 13, 'assertions' => 100, 'warnings' => 0],
            'web' => [
                'typecheck' => 'passed',
                'tests_passed' => 1,
                'production_build' => 'passed',
                'modules_transformed' => 662,
                'audit_vulnerabilities' => 0,
            ],
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('sidebar workspace ordinary project export evidence binds the promoted preset', function () {
    $root = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/ordinary-project-export.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'sidebar-workspace', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'sidebar-workspace@1.0.0',
        'scope' => 'maintained_ordinary_project_generation_and_export',
        'status' => 'passed',
    ])
        ->and($evidence['candidate_artifact_revision'])->toBe($manifest['evidence']['artifact_revision'])
        ->and($evidence['verification'])->toMatchArray([
            'generation_mode' => 'ordinary',
            'approved_binding' => 'web_portal/sidebar-workspace@1.0.0',
            'base_archive' => 'passed',
            'portable_export' => 'passed',
            'export_status' => 'verified',
            'manifest_binding' => 'matched',
            'versioned_shell_bytes' => 'matched',
        ])
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('compact sidebar has an immutable schema-valid supported ordinary contract', function () {
    $root = base_path('packages/layout-presets');
    $schema = json_decode((string) file_get_contents($root.'/manifest.schema.json'));
    $manifest = json_decode((string) file_get_contents($root.'/web-administration/compact-sidebar/versions/1.0.0/manifest.json'));
    $result = (new Validator)->validate($manifest, $schema);
    $registry = app(LayoutPresetRegistry::class);
    $resolved = $registry->resolve('web_administration', 'compact-sidebar', '1.0.0');

    expect($result->isValid())->toBeTrue()
        ->and($resolved)->toMatchArray([
            'id' => 'compact-sidebar',
            'version' => '1.0.0',
            'surface' => 'web_administration',
            'target' => 'web',
            'lifecycle' => 'supported',
            'selection' => [
                'ordinary_enabled' => true,
                'restricted_validation_only' => false,
            ],
            'renderer' => [
                'status' => 'implemented',
                'binding' => CompactSidebarLayoutRenderer::class,
            ],
            'evidence' => [
                'status' => 'passed',
                'artifact_revision' => '1e0a754634e27341e9159d3e660d4aaed9ee9c59e0422a417d5b60ddedbee3f2',
                'verified_at' => '2026-10-21T13:45:00+07:00',
            ],
        ])
        ->and($registry->restrictedValidationAllowed($resolved))->toBeFalse()
        ->and($registry->ordinarySelectionAllowed($resolved))->toBeTrue()
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'web_administration',
            'compact-sidebar',
            '1.0.0',
        ))->toBeInstanceOf(CompactSidebarLayoutRenderer::class)
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'web_administration',
            'compact-sidebar',
            '1.0.0',
            false,
        ))->toBeInstanceOf(CompactSidebarLayoutRenderer::class);
});

test('compact sidebar includes typed semantic tokens and an accessible adaptive shell', function () {
    $root = base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0');
    $tokens = (string) file_get_contents($root.'/src/tokens.ts');
    $styles = (string) file_get_contents($root.'/src/tokens.css');
    $shell = (string) file_get_contents($root.'/src/CompactSidebarShell.vue');
    $navigation = (string) file_get_contents($root.'/src/navigation.ts');
    $exports = (string) file_get_contents($root.'/src/index.ts');

    expect($tokens)
        ->toContain('compactSidebarTokens', 'sidebarCompact', 'sidebarExpanded')
        ->and($styles)
        ->toContain('--cs-color-brand', '--cs-size-sidebar-compact', '--cs-size-sidebar-expanded')
        ->and($shell)
        ->toContain("import './tokens.css'")
        ->toContain('aria-current', 'aria-controls', 'skip-link', 'drawer-trigger', 'desktop-expand')
        ->toContain("'update:expanded'", "'update:drawerOpen'")
        ->toContain("props.language === 'km'", 'destination.visible !== false')
        ->toContain('@media (max-width: 47.99rem)', '@media (prefers-reduced-motion: reduce)')
        ->and($navigation)
        ->toContain('roles.some((role)', "currentUrl.startsWith('/assets')")
        ->and($exports)
        ->toContain('CompactSidebarShell', 'compactSidebarTokens', 'CompactSidebarGroup');

    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'compact-sidebar', '1.0.0');
    expect($manifest['renderer'])->toBe(['status' => 'implemented', 'binding' => CompactSidebarLayoutRenderer::class])
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted compact sidebar renderer installs the exact shell deterministically', function () {
    $fixture = json_decode((string) file_get_contents(
        base_path('packages/presets/business-web/versions/1.0.0/fixtures/general-web-approved.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $base = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $renderer = app(LayoutPresetRendererRegistry::class)->resolve(
        'web_administration',
        'compact-sidebar',
        '1.0.0',
    );
    $first = $renderer->apply($base, true);
    $second = $renderer->apply($base, true);
    $versionRoot = base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0/src');
    $manifest = json_decode($first['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);

    expect($first)->toBe($second)
        ->and($first['web/src/layout-presets/compact-sidebar/CompactSidebarShell.vue'])
        ->toBe((string) file_get_contents($versionRoot.'/CompactSidebarShell.vue'))
        ->and($first['web/src/layouts/AppLayout.vue'])
        ->toContain('CompactSidebarShell', 'buildCompactSidebarNavigation', "router.post('/logout')")
        ->and($first['backend/app/Http/Middleware/HandleInertiaRequests.php'])
        ->toContain("'roles' => \$request->user()->getRoleNames()->values()->all()")
        ->and($first['backend/tests/Feature/CompactSidebarNavigationTest.php'])
        ->toContain("where('auth.user', null)", "Role::findOrCreate('staff', 'web')", "'active' => true")
        ->and($manifest['layout_preset'])->toBe([
            'surface' => 'web_administration',
            'id' => 'compact-sidebar',
            'version' => '1.0.0',
            'lifecycle' => 'validating',
            'validation_scope' => 'restricted_synthetic',
            'evidence' => 'not_run',
        ]);
});

test('restricted compact sidebar generated web evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-generated-web.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'compact-sidebar', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'compact-sidebar@1.0.0',
        'scope' => 'restricted_generated_web',
        'status' => 'passed',
        'artifact_revision' => '1e0a754634e27341e9159d3e660d4aaed9ee9c59e0422a417d5b60ddedbee3f2',
    ])
        ->and($evidence['artifact'])->toBe([
            'materialized_files' => 101,
            'manifest_listed_files' => 100,
            'typecheck' => 'passed',
            'tests_passed' => 1,
            'production_build' => 'passed',
            'modules_transformed' => 662,
        ])
        ->and($evidence['fixture']['component_tests_passed'])->toBe(12)
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted compact sidebar browser evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-browser.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'compact-sidebar', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'compact-sidebar@1.0.0',
        'scope' => 'restricted_synthetic_fixture',
        'status' => 'passed',
        'artifact_revision' => '1e0a754634e27341e9159d3e660d4aaed9ee9c59e0422a417d5b60ddedbee3f2',
        'tests' => ['passed' => 3, 'failed' => 0],
    ])
        ->and($evidence['viewports'])->toHaveCount(3)
        ->and($evidence['visual_inspection']['status'])->toBe('passed')
        ->and($evidence['visual_inspection']['screenshots'])->toBe(['desktop.png', 'tablet.png', 'phone.png'])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted compact sidebar backend integration evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-backend-integration.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'compact-sidebar', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'compact-sidebar@1.0.0',
        'scope' => 'restricted_generated_backend',
        'status' => 'passed',
        'artifact_revision' => '1e0a754634e27341e9159d3e660d4aaed9ee9c59e0422a417d5b60ddedbee3f2',
        'test_file_sha256' => 'd758b1faa59c0bcbb93e48cd3316ec01fa0ee92dcded5c555447140180008a63',
        'tests' => ['passed' => 2, 'failed' => 0, 'assertions' => 20, 'warnings' => 0],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted compact sidebar backend full-suite evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-backend-suite.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'compact-sidebar', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'compact-sidebar@1.0.0',
        'scope' => 'restricted_generated_backend_full_suite',
        'status' => 'passed',
        'artifact_revision' => '1e0a754634e27341e9159d3e660d4aaed9ee9c59e0422a417d5b60ddedbee3f2',
        'tests' => ['passed' => 13, 'failed' => 0, 'assertions' => 100, 'warnings' => 0],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted compact sidebar regeneration evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-regeneration.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'compact-sidebar', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'compact-sidebar@1.0.0',
        'scope' => 'restricted_synthetic_regeneration',
        'status' => 'passed',
        'artifact' => [
            'independent_generations' => 2,
            'files_per_generation' => 101,
            'comparison' => 'relative_path_and_sha256',
            'mismatches' => 0,
            'generation_manifest_sha256' => '1e0a754634e27341e9159d3e660d4aaed9ee9c59e0422a417d5b60ddedbee3f2',
            'dotfiles_included' => true,
        ],
        'preservation' => [
            'scenario' => 'nested pre-existing manual file',
            'result' => 'generation_rejected_without_mutation',
            'files_before' => 1,
            'files_after' => 1,
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted compact sidebar source archive evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-source-archive.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'compact-sidebar', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'compact-sidebar@1.0.0',
        'scope' => 'restricted_synthetic_source_archive',
        'status' => 'passed',
        'artifact_revision' => '1e0a754634e27341e9159d3e660d4aaed9ee9c59e0422a417d5b60ddedbee3f2',
        'archive' => [
            'sha256' => '839125c539201680c86df8b8ebd07b645afc8e6a6b1cbe205b33d6d3477b907b',
            'bytes' => 152871,
            'files' => 101,
            'manifest_listed_files' => 100,
            'copy_hash_matched' => true,
            'zip_integrity' => 'passed',
            'unsafe_paths' => 0,
            'extracted_tree_mismatches' => 0,
            'manifest_hash_mismatches' => 0,
        ],
        'verification' => [
            'backend' => ['tests_passed' => 13, 'assertions' => 100, 'warnings' => 0],
            'web' => [
                'typecheck' => 'passed',
                'tests_passed' => 1,
                'production_build' => 'passed',
                'modules_transformed' => 662,
                'audit_vulnerabilities' => 0,
            ],
        ],
    ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('compact sidebar ordinary project export evidence binds the promoted preset', function () {
    $root = base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/ordinary-project-export.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'compact-sidebar', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'compact-sidebar@1.0.0',
        'scope' => 'maintained_ordinary_project_generation_and_export',
        'status' => 'passed',
    ])
        ->and($evidence['candidate_artifact_revision'])->toBe($manifest['evidence']['artifact_revision'])
        ->and($evidence['verification'])->toMatchArray([
            'generation_mode' => 'ordinary',
            'approved_binding' => 'web_administration/compact-sidebar@1.0.0',
            'base_archive' => 'passed',
            'portable_export' => 'passed',
            'export_status' => 'verified',
            'manifest_binding' => 'matched',
            'versioned_shell_bytes' => 'matched',
        ])
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('top navigation has a schema-valid supported ordinary contract', function () {
    $root = base_path('packages/layout-presets');
    $schema = json_decode((string) file_get_contents($root.'/manifest.schema.json'));
    $manifest = json_decode((string) file_get_contents($root.'/web-portal/top-navigation/versions/1.0.0/manifest.json'));
    $result = (new Validator)->validate($manifest, $schema);
    $registry = app(LayoutPresetRegistry::class);
    $resolved = $registry->resolve('web_portal', 'top-navigation', '1.0.0');

    expect($result->isValid())->toBeTrue()
        ->and($resolved['lifecycle'])->toBe('supported')
        ->and($resolved['selection'])->toBe([
            'ordinary_enabled' => true,
            'restricted_validation_only' => false,
        ])
        ->and($resolved['renderer'])->toBe([
            'status' => 'implemented',
            'binding' => TopNavigationLayoutRenderer::class,
        ])
        ->and($resolved['navigation'])->toBe([
            'mode' => 'top_navigation',
            'desktop_behavior' => 'horizontal',
            'narrow_behavior' => 'menu_drawer',
            'preserve_destination_state' => true,
        ])
        ->and($registry->restrictedValidationAllowed($resolved))->toBeFalse()
        ->and($registry->ordinarySelectionAllowed($resolved))->toBeTrue()
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'web_portal',
            'top-navigation',
            '1.0.0',
        ))->toBeInstanceOf(TopNavigationLayoutRenderer::class)
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'web_portal',
            'top-navigation',
            '1.0.0',
            false,
        ))->toBeInstanceOf(TopNavigationLayoutRenderer::class);
});

test('top navigation includes typed semantic tokens and an accessible adaptive shell', function () {
    $root = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0');
    $tokens = (string) file_get_contents($root.'/src/tokens.ts');
    $styles = (string) file_get_contents($root.'/src/tokens.css');
    $shell = (string) file_get_contents($root.'/src/TopNavigationShell.vue');
    $exports = (string) file_get_contents($root.'/src/index.ts');

    expect($tokens)
        ->toContain('topNavigationTokens', 'contentMax', 'drawer')
        ->and($styles)
        ->toContain('--tn-color-brand', '--tn-size-header', '--tn-size-drawer')
        ->and($shell)
        ->toContain("import './tokens.css'")
        ->toContain('aria-current', 'aria-controls', 'skip-link', 'menu-trigger')
        ->toContain("'update:menuOpen'")
        ->toContain('@media (max-width: 63.99rem)', '@media (prefers-reduced-motion: reduce)')
        ->toContain('overflow-x: clip')
        ->toContain("props.language === 'km'", 'destination.visible !== false')
        ->and($exports)
        ->toContain('TopNavigationShell', 'topNavigationTokens', 'TopNavigationDestination');

    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'top-navigation', '1.0.0');
    expect(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue()
        ->and($manifest['renderer']['status'])->toBe('implemented');
});

test('restricted top navigation fixture covers bilingual synthetic page patterns', function () {
    $root = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0');
    $fixture = (string) file_get_contents($root.'/fixtures/synthetic-preview/App.vue');
    $navigation = (string) file_get_contents($root.'/fixtures/synthetic-preview/fixture.ts');
    $builder = (string) file_get_contents($root.'/src/navigation.ts');

    expect($fixture)
        ->toContain('TopNavigationShell', 'top-navigation@1.0.0')
        ->toContain('Synthetic data — restricted validation only')
        ->toContain('ទិន្នន័យគំរូសិប្បនិម្មិត')
        ->toContain("page === 'dashboard'", "page === 'list'", "page === 'form'")
        ->and($navigation)
        ->toContain("'dashboard'", "'list'", "'form'", "'detail'")
        ->and($builder)
        ->toContain("permissions.includes('requests.view')", 'visible: context.authenticated');

    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'top-navigation', '1.0.0');
    expect(app(LayoutPresetRegistry::class)->restrictedValidationAllowed($manifest))->toBeFalse()
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue()
        ->and($manifest['renderer']['status'])->toBe('implemented');
});

test('top navigation renderer installs the exact shell deterministically in both modes', function () {
    $fixture = json_decode((string) file_get_contents(
        base_path('packages/presets/business-web/versions/1.0.0/fixtures/general-web-approved.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $base = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $renderer = app(LayoutPresetRendererRegistry::class)->resolve(
        'web_portal',
        'top-navigation',
        '1.0.0',
    );
    $first = $renderer->apply($base, true);
    $second = $renderer->apply($base, true);
    $versionRoot = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0/src');
    $manifest = json_decode($first['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);

    expect($first)->toBe($second)
        ->and($first['web/src/layout-presets/top-navigation/TopNavigationShell.vue'])
        ->toBe((string) file_get_contents($versionRoot.'/TopNavigationShell.vue'))
        ->and($first['web/src/layouts/AppLayout.vue'])
        ->toContain('TopNavigationShell', 'buildTopNavigation', "router.post('/logout')")
        ->and($first['backend/app/Http/Middleware/HandleInertiaRequests.php'])
        ->toContain("getAllPermissions()->pluck('name')->values()->all()")
        ->and($first['backend/tests/Feature/TopNavigationTest.php'])
        ->toContain("where('auth.user', null)", "Permission::findOrCreate('assets.view', 'web')", "'active' => true")
        ->and($manifest['layout_preset'])->toBe([
            'surface' => 'web_portal',
            'id' => 'top-navigation',
            'version' => '1.0.0',
            'lifecycle' => 'supported',
            'validation_scope' => 'restricted_synthetic',
            'evidence' => 'passed',
        ])
        ->and(app(LayoutPresetRendererRegistry::class)->resolve(
            'web_portal',
            'top-navigation',
            '1.0.0',
            false,
        ))->toBeInstanceOf(TopNavigationLayoutRenderer::class);

    $ordinaryManifest = json_decode($renderer->apply($base, false)['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
    expect($ordinaryManifest['layout_preset'])->toBe([
        'surface' => 'web_portal',
        'id' => 'top-navigation',
        'version' => '1.0.0',
        'lifecycle' => 'supported',
        'validation_scope' => 'ordinary',
        'evidence' => 'passed',
    ]);
});

test('top navigation generated web evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-generated-web.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'top-navigation', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_generated_web')
        ->and($evidence['artifact_revision'])->toBe(
            'd3ad08ed769efe5180e008c4b4b585313934a910fe419c4987016db0f3089d0e',
        )
        ->and($evidence['artifact'])->toMatchArray([
            'materialized_files' => 101,
            'manifest_listed_files' => 100,
            'typecheck' => 'passed',
            'tests_passed' => 1,
            'production_build' => 'passed',
            'modules_transformed' => 662,
        ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('top navigation browser evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-browser.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'top-navigation', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_synthetic_fixture')
        ->and($evidence['tests'])->toBe(['passed' => 3, 'failed' => 0])
        ->and($evidence['viewports'])->toHaveCount(3)
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('top navigation regeneration evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-regeneration.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'top-navigation', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_synthetic_regeneration')
        ->and($evidence['artifact'])->toMatchArray([
            'independent_generations' => 2,
            'files_per_generation' => 101,
            'comparison' => 'relative_path_and_sha256',
            'mismatches' => 0,
            'dotfiles_included' => true,
        ])
        ->and($evidence['preservation']['result'])->toBe('generation_rejected_without_mutation')
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('top navigation backend integration evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-backend-integration.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'top-navigation', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_generated_backend')
        ->and($evidence['artifact_revision'])->toBe(
            'd3ad08ed769efe5180e008c4b4b585313934a910fe419c4987016db0f3089d0e',
        )
        ->and($evidence['tests'])->toBe([
            'passed' => 2,
            'failed' => 0,
            'assertions' => 20,
            'warnings' => 0,
        ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('top navigation backend full-suite evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-backend-suite.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'top-navigation', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_generated_backend_full_suite')
        ->and($evidence['artifact_revision'])->toBe(
            'd3ad08ed769efe5180e008c4b4b585313934a910fe419c4987016db0f3089d0e',
        )
        ->and($evidence['tests'])->toBe([
            'passed' => 13,
            'failed' => 0,
            'assertions' => 100,
            'warnings' => 0,
        ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('top navigation source archive evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-source-archive.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'top-navigation', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_synthetic_source_archive')
        ->and($evidence['artifact_revision'])->toBe(
            'd3ad08ed769efe5180e008c4b4b585313934a910fe419c4987016db0f3089d0e',
        )
        ->and($evidence['archive'])->toMatchArray([
            'files' => 101,
            'manifest_listed_files' => 100,
            'copy_hash_matched' => true,
            'zip_integrity' => 'passed',
            'unsafe_paths' => 0,
            'extracted_tree_mismatches' => 0,
            'manifest_hash_mismatches' => 0,
        ])
        ->and($evidence['verification']['backend'])->toBe([
            'tests_passed' => 13,
            'assertions' => 100,
            'warnings' => 0,
        ])
        ->and($evidence['verification']['web'])->toMatchArray([
            'typecheck' => 'passed',
            'tests_passed' => 1,
            'production_build' => 'passed',
            'modules_transformed' => 662,
            'audit_vulnerabilities' => 0,
        ])
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('top navigation ordinary project export evidence binds the promoted preset', function () {
    $root = base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/ordinary-project-export.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_portal', 'top-navigation', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'top-navigation@1.0.0',
        'scope' => 'maintained_ordinary_project_generation_and_export',
        'status' => 'passed',
    ])
        ->and($evidence['candidate_artifact_revision'])->toBe($manifest['evidence']['artifact_revision'])
        ->and($evidence['verification'])->toMatchArray([
            'generation_mode' => 'ordinary',
            'approved_binding' => 'web_portal/top-navigation@1.0.0',
            'base_archive' => 'passed',
            'portable_export' => 'passed',
            'export_status' => 'verified',
            'manifest_binding' => 'matched',
            'versioned_shell_bytes' => 'matched',
        ])
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('business sidebar includes typed semantic tokens and an accessible adaptive shell', function () {
    $root = base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0');
    $tokens = (string) file_get_contents($root.'/src/tokens.ts');
    $styles = (string) file_get_contents($root.'/src/tokens.css');
    $shell = (string) file_get_contents($root.'/src/BusinessSidebarShell.vue');
    $exports = (string) file_get_contents($root.'/src/index.ts');

    expect($tokens)
        ->toContain('businessSidebarTokens', 'sidebarExpanded', 'sidebarCollapsed')
        ->and($styles)
        ->toContain('--bs-color-brand', '--bs-size-sidebar-expanded', '--bs-size-sidebar-collapsed')
        ->and($shell)
        ->toContain("import './tokens.css'")
        ->toContain('aria-current', 'skip-link', 'drawer-trigger', 'desktop-collapse')
        ->toContain("'update:collapsed'", "'update:drawerOpen'")
        ->toContain('@media (max-width: 47.99rem)', '@media (prefers-reduced-motion: reduce)')
        ->and($exports)
        ->toContain('BusinessSidebarShell', 'businessSidebarTokens', 'BusinessSidebarGroup');

    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0');
    expect(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue()
        ->and($manifest['renderer']['status'])->toBe('implemented');
});

test('restricted renderer installs the exact versioned shell into a synthetic generated tree', function () {
    $fixture = json_decode((string) file_get_contents(
        base_path('packages/presets/business-web/versions/1.0.0/fixtures/general-web-approved.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $base = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $renderer = app(LayoutPresetRendererRegistry::class)->resolve(
        'web_administration',
        'business-sidebar',
        '1.0.0',
    );
    $first = $renderer->apply($base, true);
    $second = $renderer->apply($base, true);
    $versionRoot = base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0/src');
    $manifest = json_decode($first['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);

    expect($first)->toBe($second)
        ->and($first['web/src/layout-presets/business-sidebar/BusinessSidebarShell.vue'])
        ->toBe((string) file_get_contents($versionRoot.'/BusinessSidebarShell.vue'))
        ->and($first['web/src/layouts/AppLayout.vue'])
        ->toContain('BusinessSidebarShell', 'buildBusinessSidebarNavigation', "router.post('/logout')")
        ->and($first['backend/app/Http/Middleware/HandleInertiaRequests.php'])
        ->toContain("'roles' => \$request->user()->getRoleNames()->values()->all()")
        ->and($first['backend/tests/Feature/BusinessSidebarNavigationTest.php'])
        ->toContain(
            "where('auth.user', null)",
            "Permission::findOrCreate('assets.view', 'web')",
            "where('auth.user.roles', ['staff'])",
            "'active' => true",
        )
        ->and($manifest['layout_preset'])->toBe([
            'surface' => 'web_administration',
            'id' => 'business-sidebar',
            'version' => '1.0.0',
            'lifecycle' => 'validating',
            'validation_scope' => 'restricted_synthetic',
            'evidence' => 'not_run',
        ])
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed(
            app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0'),
        ))->toBeTrue();
});

test('restricted business sidebar fixture covers bilingual synthetic page patterns', function () {
    $root = base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0/fixtures/synthetic-preview');
    $fixture = (string) file_get_contents($root.'/App.vue');
    $navigation = (string) file_get_contents($root.'/fixture.ts');

    expect($fixture)
        ->toContain('BusinessSidebarShell', 'business-sidebar@1.0.0')
        ->toContain('Synthetic data — restricted validation only')
        ->toContain('ទិន្នន័យគំរូសិប្បនិម្មិត')
        ->toContain("page === 'dashboard'", "page === 'list'", "page === 'form'")
        ->and($navigation)
        ->toContain("'dashboard'", "'list'", "'form'", "'detail'")
        ->toContain('visible: false');

    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0');
    expect(app(LayoutPresetRegistry::class)->restrictedValidationAllowed($manifest))->toBeFalse()
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted business sidebar browser evidence contributes to supported promotion', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0/evidence/restricted-browser.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_synthetic_fixture')
        ->and($evidence['tests'])->toBe(['passed' => 3, 'failed' => 0])
        ->and($evidence['viewports'])->toHaveCount(3)
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted business sidebar regeneration evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-regeneration.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_synthetic_regeneration')
        ->and($evidence['artifact'])->toMatchArray([
            'independent_generations' => 2,
            'files_per_generation' => 101,
            'comparison' => 'relative_path_and_sha256',
            'mismatches' => 0,
            'dotfiles_included' => true,
        ])
        ->and($evidence['preservation']['result'])->toBe('generation_rejected_without_mutation')
        ->and($manifest['limitations'])->not->toContain(
            'No generated build, bilingual visual, responsive, authorization, or regeneration evidence exists.',
        )
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted business sidebar generated backend evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-backend-integration.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_generated_backend')
        ->and($evidence['artifact_revision'])->toBe(
            '6c81b99cd09f01ffbe911010a45a3be39a3b971638cad5e30952d1d91c4e6639',
        )
        ->and($evidence['tests'])->toBe([
            'passed' => 2,
            'failed' => 0,
            'assertions' => 20,
            'warnings' => 0,
        ])
        ->and($manifest['limitations'])->not->toContain(
            'Restricted evidence covers generated build, bilingual responsive browser behavior, navigation authorization policy, and deterministic clean-output regeneration; isolated generated-backend integration remains not run because the local Composer process exits with code 139.',
        )
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted business sidebar generated backend full-suite evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-backend-suite.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_generated_backend_full_suite')
        ->and($evidence['artifact_revision'])->toBe(
            '6c81b99cd09f01ffbe911010a45a3be39a3b971638cad5e30952d1d91c4e6639',
        )
        ->and($evidence['tests'])->toBe([
            'passed' => 13,
            'failed' => 0,
            'assertions' => 100,
            'warnings' => 0,
        ])
        ->and($manifest['limitations'])->not->toContain(
            'Restricted evidence covers generated build, bilingual responsive browser behavior, navigation authorization, and deterministic clean-output regeneration; the full generated backend suite and independently downloaded source archive remain not run.',
        )
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('restricted business sidebar source archive evidence contributes to supported promotion', function () {
    $root = base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/restricted-source-archive.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0');

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['scope'])->toBe('restricted_synthetic_source_archive')
        ->and($evidence['artifact_revision'])->toBe(
            '6c81b99cd09f01ffbe911010a45a3be39a3b971638cad5e30952d1d91c4e6639',
        )
        ->and($evidence['archive'])->toMatchArray([
            'files' => 101,
            'manifest_listed_files' => 100,
            'copy_hash_matched' => true,
            'zip_integrity' => 'passed',
            'unsafe_paths' => 0,
        ])
        ->and($evidence['verification']['backend'])->toBe([
            'tests_passed' => 13,
            'assertions' => 100,
            'warnings' => 0,
        ])
        ->and($evidence['verification']['web'])->toBe([
            'typecheck' => 'passed',
            'tests_passed' => 1,
            'production_build' => 'passed',
            'modules_transformed' => 662,
        ])
        ->and($manifest['limitations'])->not->toContain(
            'Restricted evidence covers generated build, the full PostgreSQL backend suite, bilingual responsive browser behavior, navigation authorization, and deterministic clean-output regeneration; an independently downloaded and installed source archive remains not run.',
        )
        ->and($manifest['evidence']['status'])->toBe('passed')
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});

test('business sidebar ordinary project export evidence binds the promoted preset', function () {
    $root = base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0');
    $evidence = json_decode((string) file_get_contents(
        $root.'/evidence/ordinary-project-export.json',
    ), true, 512, JSON_THROW_ON_ERROR);
    $manifest = app(LayoutPresetRegistry::class)->resolve('web_administration', 'business-sidebar', '1.0.0');

    expect($evidence)->toMatchArray([
        'layout_preset' => 'business-sidebar@1.0.0',
        'scope' => 'maintained_ordinary_project_generation_and_export',
        'status' => 'passed',
    ])
        ->and($evidence['candidate_artifact_revision'])->toBe($manifest['evidence']['artifact_revision'])
        ->and($evidence['verification'])->toMatchArray([
            'generation_mode' => 'ordinary',
            'approved_binding' => 'web_administration/business-sidebar@1.0.0',
            'base_archive' => 'passed',
            'portable_export' => 'passed',
            'export_status' => 'verified',
            'manifest_binding' => 'matched',
            'versioned_shell_bytes' => 'matched',
        ])
        ->and($manifest['lifecycle'])->toBe('supported')
        ->and(app(LayoutPresetRegistry::class)->ordinarySelectionAllowed($manifest))->toBeTrue();
});
