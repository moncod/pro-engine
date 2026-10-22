<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

test('layout fixture materialization is default deny', function () {
    config(['presets.maintainer_validation.enabled' => false]);
    $output = sys_get_temp_dir().'/tor2build-layout-denied-'.str()->uuid();

    expect(Artisan::call('layout-preset:render-fixture', [
        'output' => $output,
        '--restricted-validation' => true,
    ]))->toBe(1)
        ->and(File::exists($output))->toBeFalse();
});

test('restricted layout fixture materializes an exact generated web tree in temp', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $output = sys_get_temp_dir().'/tor2build-layout-'.str()->uuid();

    try {
        expect(Artisan::call('layout-preset:render-fixture', [
            'output' => $output,
            '--restricted-validation' => true,
        ]))->toBe(0)
            ->and(File::exists($output.'/web/package-lock.json'))->toBeTrue()
            ->and(File::get($output.'/web/src/layout-presets/business-sidebar/BusinessSidebarShell.vue'))
            ->toBe(File::get(base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0/src/BusinessSidebarShell.vue')))
            ->and(File::get($output.'/web/src/layouts/AppLayout.vue'))
            ->toContain('BusinessSidebarShell');
        $manifest = json_decode(File::get($output.'/generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        expect($manifest['layout_preset']['validation_scope'])->toBe('restricted_synthetic')
            ->and($manifest['layout_preset']['evidence'])->toBe('not_run');
    } finally {
        File::deleteDirectory($output);
    }
});

test('restricted top navigation fixture materializes an exact generated web tree in temp', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $output = sys_get_temp_dir().'/tor2build-top-navigation-'.str()->uuid();

    try {
        expect(Artisan::call('layout-preset:render-fixture', [
            'output' => $output,
            '--surface' => 'web_portal',
            '--layout' => 'top-navigation',
            '--restricted-validation' => true,
        ]))->toBe(0)
            ->and(File::exists($output.'/web/package-lock.json'))->toBeTrue()
            ->and(File::get($output.'/web/src/layout-presets/top-navigation/TopNavigationShell.vue'))
            ->toBe(File::get(base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0/src/TopNavigationShell.vue')))
            ->and(File::get($output.'/web/src/layouts/AppLayout.vue'))
            ->toContain('TopNavigationShell');
        $manifest = json_decode(File::get($output.'/generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        expect($manifest['layout_preset'])->toMatchArray([
            'surface' => 'web_portal',
            'id' => 'top-navigation',
            'version' => '1.0.0',
            'lifecycle' => 'supported',
            'validation_scope' => 'restricted_synthetic',
            'evidence' => 'passed',
        ]);
    } finally {
        File::deleteDirectory($output);
    }
});

test('restricted composite fixture materializes all independently selected surfaces', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $output = sys_get_temp_dir().'/tor2build-composite-'.str()->uuid();

    try {
        expect(Artisan::call('layout-preset:render-fixture', [
            'output' => $output,
            '--composite' => true,
            '--restricted-validation' => true,
        ]))->toBe(0)
            ->and(File::get($output.'/web/src/layouts/AppLayout.vue'))
            ->toContain('CompositeSurfaceLayout')
            ->and(File::get($output.'/web/src/layouts/AdministrationLayout.vue'))
            ->toContain('BusinessSidebarShell')
            ->and(File::get($output.'/web/src/layouts/PortalLayout.vue'))
            ->toContain('TopNavigationShell')
            ->and(File::exists($output.'/mobile/lib/src/navigation/adaptive_drawer_shell.dart'))->toBeTrue();
        $manifest = json_decode(File::get($output.'/generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        expect(array_column($manifest['layout_presets'], 'id'))->toBe([
            'adaptive-drawer-navigation',
            'business-sidebar',
            'top-navigation',
        ]);
    } finally {
        File::deleteDirectory($output);
    }
});

test('restricted compact sidebar fixture materializes an exact deterministic generated tree', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $firstOutput = sys_get_temp_dir().'/tor2build-compact-sidebar-first-'.str()->uuid();
    $secondOutput = sys_get_temp_dir().'/tor2build-compact-sidebar-second-'.str()->uuid();

    try {
        foreach ([$firstOutput, $secondOutput] as $output) {
            expect(Artisan::call('layout-preset:render-fixture', [
                'output' => $output,
                '--layout' => 'compact-sidebar',
                '--restricted-validation' => true,
            ]))->toBe(0);
        }

        expect(File::get($firstOutput.'/web/src/layout-presets/compact-sidebar/CompactSidebarShell.vue'))
            ->toBe(File::get(base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0/src/CompactSidebarShell.vue')))
            ->and(File::get($firstOutput.'/web/src/layouts/AppLayout.vue'))
            ->toContain('CompactSidebarShell', 'buildCompactSidebarNavigation');
        $manifest = json_decode(File::get($firstOutput.'/generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        expect($manifest['layout_preset'])->toBe([
            'surface' => 'web_administration',
            'id' => 'compact-sidebar',
            'version' => '1.0.0',
            'lifecycle' => 'validating',
            'validation_scope' => 'restricted_synthetic',
            'evidence' => 'not_run',
        ]);

        $snapshot = function (string $root): array {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            );

            return collect(iterator_to_array($files))
                ->filter(fn (SplFileInfo $file): bool => $file->isFile())
                ->mapWithKeys(fn (SplFileInfo $file): array => [
                    substr($file->getPathname(), strlen($root) + 1) => hash_file('sha256', $file->getPathname()),
                ])
                ->sortKeys()
                ->all();
        };
        expect($snapshot($firstOutput))->toBe($snapshot($secondOutput))->toHaveCount(101);
    } finally {
        File::deleteDirectory($firstOutput);
        File::deleteDirectory($secondOutput);
    }
});

test('restricted sidebar workspace fixture materializes an exact deterministic generated tree', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $firstOutput = sys_get_temp_dir().'/tor2build-sidebar-workspace-first-'.str()->uuid();
    $secondOutput = sys_get_temp_dir().'/tor2build-sidebar-workspace-second-'.str()->uuid();

    try {
        foreach ([$firstOutput, $secondOutput] as $output) {
            expect(Artisan::call('layout-preset:render-fixture', [
                'output' => $output,
                '--surface' => 'web_portal',
                '--layout' => 'sidebar-workspace',
                '--restricted-validation' => true,
            ]))->toBe(0);
        }

        expect(File::get($firstOutput.'/web/src/layout-presets/sidebar-workspace/SidebarWorkspaceShell.vue'))
            ->toBe(File::get(base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0/src/SidebarWorkspaceShell.vue')))
            ->and(File::get($firstOutput.'/web/src/layouts/AppLayout.vue'))
            ->toContain('SidebarWorkspaceShell', 'buildSidebarWorkspaceNavigation');
        $manifest = json_decode(File::get($firstOutput.'/generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        expect($manifest['layout_preset'])->toBe([
            'surface' => 'web_portal',
            'id' => 'sidebar-workspace',
            'version' => '1.0.0',
            'lifecycle' => 'validating',
            'validation_scope' => 'restricted_synthetic',
            'evidence' => 'not_run',
        ]);

        $snapshot = function (string $root): array {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            );

            return collect(iterator_to_array($files))
                ->filter(fn (SplFileInfo $file): bool => $file->isFile())
                ->mapWithKeys(fn (SplFileInfo $file): array => [
                    substr($file->getPathname(), strlen($root) + 1) => hash_file('sha256', $file->getPathname()),
                ])
                ->sortKeys()
                ->all();
        };
        expect($snapshot($firstOutput))->toBe($snapshot($secondOutput))->toHaveCount(101);
    } finally {
        File::deleteDirectory($firstOutput);
        File::deleteDirectory($secondOutput);
    }
});

test('restricted layout fixture regeneration is byte identical', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $firstOutput = sys_get_temp_dir().'/tor2build-layout-first-'.str()->uuid();
    $secondOutput = sys_get_temp_dir().'/tor2build-layout-second-'.str()->uuid();

    try {
        foreach ([$firstOutput, $secondOutput] as $output) {
            expect(Artisan::call('layout-preset:render-fixture', [
                'output' => $output,
                '--restricted-validation' => true,
            ]))->toBe(0);
        }

        $snapshot = function (string $root): array {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            );

            return collect(iterator_to_array($files))
                ->filter(fn (SplFileInfo $file): bool => $file->isFile())
                ->mapWithKeys(fn (SplFileInfo $file): array => [
                    substr($file->getPathname(), strlen($root) + 1) => hash_file('sha256', $file->getPathname()),
                ])
                ->sortKeys()
                ->all();
        };

        expect($snapshot($firstOutput))
            ->toBe($snapshot($secondOutput))
            ->toHaveCount(101);
    } finally {
        File::deleteDirectory($firstOutput);
        File::deleteDirectory($secondOutput);
    }
});

test('restricted top navigation regeneration is byte identical', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $firstOutput = sys_get_temp_dir().'/tor2build-top-navigation-first-'.str()->uuid();
    $secondOutput = sys_get_temp_dir().'/tor2build-top-navigation-second-'.str()->uuid();

    try {
        foreach ([$firstOutput, $secondOutput] as $output) {
            expect(Artisan::call('layout-preset:render-fixture', [
                'output' => $output,
                '--surface' => 'web_portal',
                '--layout' => 'top-navigation',
                '--restricted-validation' => true,
            ]))->toBe(0);
        }

        $snapshot = function (string $root): array {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            );

            return collect(iterator_to_array($files))
                ->filter(fn (SplFileInfo $file): bool => $file->isFile())
                ->mapWithKeys(fn (SplFileInfo $file): array => [
                    substr($file->getPathname(), strlen($root) + 1) => hash_file('sha256', $file->getPathname()),
                ])
                ->sortKeys()
                ->all();
        };

        expect($snapshot($firstOutput))
            ->toBe($snapshot($secondOutput))
            ->toHaveCount(101);
    } finally {
        File::deleteDirectory($firstOutput);
        File::deleteDirectory($secondOutput);
    }
});

test('restricted layout fixture refuses nested existing content without changing it', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $output = sys_get_temp_dir().'/tor2build-layout-preserve-'.str()->uuid();
    $manualFile = $output.'/manual/keep.txt';
    File::ensureDirectoryExists(dirname($manualFile));
    File::put($manualFile, 'preserve this manual edit');

    try {
        expect(fn () => Artisan::call('layout-preset:render-fixture', [
            'output' => $output,
            '--restricted-validation' => true,
        ]))->toThrow(RuntimeException::class, 'must be empty')
            ->and(File::get($manualFile))->toBe('preserve this manual edit')
            ->and(File::allFiles($output))->toHaveCount(1);
    } finally {
        File::deleteDirectory($output);
    }
});

test('restricted top navigation refuses nested existing content without changing it', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $output = sys_get_temp_dir().'/tor2build-top-navigation-preserve-'.str()->uuid();
    $manualFile = $output.'/manual/keep.txt';
    File::ensureDirectoryExists(dirname($manualFile));
    File::put($manualFile, 'preserve this top navigation manual edit');

    try {
        expect(fn () => Artisan::call('layout-preset:render-fixture', [
            'output' => $output,
            '--surface' => 'web_portal',
            '--layout' => 'top-navigation',
            '--restricted-validation' => true,
        ]))->toThrow(RuntimeException::class, 'must be empty')
            ->and(File::get($manualFile))->toBe('preserve this top navigation manual edit')
            ->and(File::allFiles($output))->toHaveCount(1);
    } finally {
        File::deleteDirectory($output);
    }
});

test('restricted compact sidebar refuses nested existing content without changing it', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $output = sys_get_temp_dir().'/tor2build-compact-sidebar-preserve-'.str()->uuid();
    $manualFile = $output.'/manual/keep.txt';
    File::ensureDirectoryExists(dirname($manualFile));
    File::put($manualFile, 'preserve this compact sidebar manual edit');

    try {
        expect(fn () => Artisan::call('layout-preset:render-fixture', [
            'output' => $output,
            '--layout' => 'compact-sidebar',
            '--restricted-validation' => true,
        ]))->toThrow(RuntimeException::class, 'must be empty')
            ->and(File::get($manualFile))->toBe('preserve this compact sidebar manual edit')
            ->and(File::allFiles($output))->toHaveCount(1);
    } finally {
        File::deleteDirectory($output);
    }
});

test('restricted sidebar workspace refuses nested existing content without changing it', function () {
    config(['presets.maintainer_validation.enabled' => true]);
    $output = sys_get_temp_dir().'/tor2build-sidebar-workspace-preserve-'.str()->uuid();
    $manualFile = $output.'/manual/keep.txt';
    File::ensureDirectoryExists(dirname($manualFile));
    File::put($manualFile, 'preserve this sidebar workspace manual edit');

    try {
        expect(fn () => Artisan::call('layout-preset:render-fixture', [
            'output' => $output,
            '--surface' => 'web_portal',
            '--layout' => 'sidebar-workspace',
            '--restricted-validation' => true,
        ]))->toThrow(RuntimeException::class, 'must be empty')
            ->and(File::get($manualFile))->toBe('preserve this sidebar workspace manual edit')
            ->and(File::allFiles($output))->toHaveCount(1);
    } finally {
        File::deleteDirectory($output);
    }
});
