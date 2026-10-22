<?php

namespace App\Domain\Generation;

final class AdaptiveDrawerNavigationLayoutRenderer implements LayoutPresetRenderer
{
    public const ID = 'adaptive-drawer-navigation';

    public const VERSION = '1.0.0';

    public function __construct(private readonly AdaptiveBottomNavigationLayoutRenderer $foundation) {}

    public function id(): string
    {
        return self::ID;
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    public function apply(array $files, bool $restrictedValidation = false): array
    {
        $files = $this->foundation->apply($files, $restrictedValidation);
        $root = base_path(
            'packages/layout-presets/flutter-mobile/adaptive-drawer-navigation/versions/'.self::VERSION.'/src/mobile',
        );
        $overrides = [
            'lib/src/app.dart',
            'lib/src/navigation/adaptive_drawer_shell.dart',
            'test/adaptive_drawer_shell_test.dart',
        ];
        unset(
            $files['mobile/lib/src/navigation/adaptive_bottom_shell.dart'],
            $files['mobile/test/adaptive_bottom_shell_test.dart'],
        );
        foreach ($overrides as $path) {
            $bytes = file_get_contents($root.'/'.$path);
            if ($bytes === false) {
                throw new PresetValidationException(["Versioned drawer source {$path} could not be read."]);
            }
            $files['mobile/'.$path] = $bytes;
        }

        $manifest = json_decode($files['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest)) {
            throw new PresetValidationException(['Generated manifest is malformed.']);
        }
        $layoutPresets = $manifest['layout_presets'] ?? null;
        if (! is_array($layoutPresets)) {
            throw new PresetValidationException(['Generated layout preset list is malformed.']);
        }
        $manifest['layout_presets'] = array_values(array_filter(
            $layoutPresets,
            fn (mixed $preset): bool => ! is_array($preset) || ($preset['surface'] ?? null) !== 'flutter_mobile',
        ));
        $manifest['layout_presets'][] = [
            'surface' => 'flutter_mobile',
            'id' => self::ID,
            'version' => self::VERSION,
            'lifecycle' => $restrictedValidation ? 'validating' : 'supported',
            'validation_scope' => $restrictedValidation ? 'restricted_synthetic' : 'ordinary_approved',
            'evidence' => $restrictedValidation ? 'not_run' : 'passed',
        ];
        unset($files['generation-manifest.json']);
        ksort($files, SORT_STRING);
        $manifest['files'] = collect($files)->map(fn (string $bytes, string $path): array => [
            'path' => $path,
            'sha256' => hash('sha256', $bytes),
        ])->values()->all();
        $files['generation-manifest.json'] = json_encode(
            $manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        )."\n";
        ksort($files, SORT_STRING);

        return $files;
    }
}
