<?php

namespace App\Domain\Generation;

use RuntimeException;

final class PresetRegistry
{
    /** @return array<string, mixed> */
    public function default(): array
    {
        $default = config('presets.default');
        if (! is_array($default) || ! is_string($default['id'] ?? null) || ! is_string($default['version'] ?? null)) {
            throw new RuntimeException('The default preset binding is malformed.');
        }

        $preset = $this->resolve($default['id'], $default['version']);
        if (! $this->ordinaryGenerationAllowed($preset)) {
            throw new RuntimeException('The default preset is not supported with passing P10 verification.');
        }

        return $preset;
    }

    /** @return array<string, mixed> */
    public function resolve(string $id, string $version): array
    {
        $key = $id.'@'.$version;
        $paths = config('presets.manifests');
        $relativePath = is_array($paths) ? ($paths[$key] ?? null) : null;
        if (! is_string($relativePath) || $relativePath === '') {
            throw new RuntimeException("Unknown preset binding {$key}.");
        }
        $bytes = file_get_contents(base_path($relativePath));
        if ($bytes === false) {
            throw new RuntimeException("Preset manifest {$key} could not be read.");
        }
        $manifest = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest)
            || ($manifest['id'] ?? null) !== $id
            || ($manifest['version'] ?? null) !== $version
            || ! in_array($manifest['lifecycle'] ?? null, ['draft', 'validating', 'supported', 'deprecated'], true)
            || ! is_array($manifest['live_verification'] ?? null)
            || ! is_bool($manifest['live_verification']['ordinary_generation_enabled'] ?? null)) {
            throw new RuntimeException("Preset manifest {$key} is malformed.");
        }

        return $manifest;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $paths = config('presets.manifests');
        if (! is_array($paths)) {
            throw new RuntimeException('The preset registry is malformed.');
        }

        return array_values(collect(array_keys($paths))->map(function (string $key): array {
            $parts = explode('@', $key, 2);
            if (count($parts) !== 2) {
                throw new RuntimeException("Invalid preset registry key {$key}.");
            }

            return $this->resolve($parts[0], $parts[1]);
        })->sortBy(fn (array $manifest): string => $manifest['id'].'@'.$manifest['version'])->all());
    }

    /** @param array<string, mixed> $manifest */
    public function ordinaryGenerationAllowed(array $manifest): bool
    {
        return ($manifest['lifecycle'] ?? null) === 'supported'
            && ($manifest['live_verification']['status'] ?? null) === 'passed'
            && ($manifest['live_verification']['ordinary_generation_enabled'] ?? false) === true;
    }
}
