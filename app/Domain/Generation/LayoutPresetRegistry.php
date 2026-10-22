<?php

namespace App\Domain\Generation;

use RuntimeException;

final class LayoutPresetRegistry
{
    /** @return array<string, mixed> */
    public function resolve(string $surface, string $id, string $version): array
    {
        $key = $surface.'/'.$id.'@'.$version;
        $manifests = config('layout_presets.manifests');
        $relativePath = is_array($manifests) ? ($manifests[$key] ?? null) : null;
        if (! is_string($relativePath) || $relativePath === '') {
            throw new RuntimeException("Unknown layout preset {$key}.");
        }

        $bytes = file_get_contents(base_path($relativePath));
        if ($bytes === false) {
            throw new RuntimeException("Layout preset {$key} could not be read.");
        }

        $manifest = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || ! $this->valid($manifest, $surface, $id, $version)) {
            throw new RuntimeException("Layout preset {$key} is malformed.");
        }

        return $manifest;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $manifests = config('layout_presets.manifests');
        if (! is_array($manifests)) {
            throw new RuntimeException('The layout preset registry is malformed.');
        }

        $resolved = [];
        foreach (array_keys($manifests) as $key) {
            if (! is_string($key) || preg_match('/^([^\/]+)\/([^@]+)@(.+)$/', $key, $matches) !== 1) {
                throw new RuntimeException("Invalid layout preset registry key {$key}.");
            }
            $resolved[] = $this->resolve($matches[1], $matches[2], $matches[3]);
        }

        usort($resolved, fn (array $left, array $right): int => [
            $left['surface'],
            $left['id'],
            $left['version'],
        ] <=> [
            $right['surface'],
            $right['id'],
            $right['version'],
        ]);

        return $resolved;
    }

    /** @param array<string, mixed> $manifest */
    public function ordinarySelectionAllowed(array $manifest): bool
    {
        return ($manifest['lifecycle'] ?? null) === 'supported'
            && ($manifest['selection']['ordinary_enabled'] ?? false) === true
            && ($manifest['selection']['restricted_validation_only'] ?? true) === false
            && ($manifest['renderer']['status'] ?? null) === 'implemented'
            && is_string($manifest['renderer']['binding'] ?? null)
            && ($manifest['renderer']['binding'] ?? '') !== ''
            && ($manifest['evidence']['status'] ?? null) === 'passed'
            && is_string($manifest['evidence']['artifact_revision'] ?? null)
            && ($manifest['evidence']['artifact_revision'] ?? '') !== ''
            && is_string($manifest['evidence']['verified_at'] ?? null)
            && ($manifest['evidence']['verified_at'] ?? '') !== '';
    }

    /** @param array<string, mixed> $manifest */
    public function restrictedValidationAllowed(array $manifest): bool
    {
        return in_array($manifest['lifecycle'] ?? null, ['draft', 'validating'], true)
            && ($manifest['selection']['ordinary_enabled'] ?? true) === false
            && ($manifest['selection']['restricted_validation_only'] ?? false) === true;
    }

    /** @param array<string, mixed> $manifest */
    private function valid(array $manifest, string $surface, string $id, string $version): bool
    {
        if (($manifest['surface'] ?? null) !== $surface
            || ($manifest['id'] ?? null) !== $id
            || ($manifest['version'] ?? null) !== $version
            || ! in_array($manifest['lifecycle'] ?? null, ['draft', 'validating', 'supported', 'deprecated'], true)
            || ! $this->targetMatchesSurface($manifest['surface'], $manifest['target'] ?? null)
            || ! is_array($manifest['selection'] ?? null)
            || ! is_bool($manifest['selection']['ordinary_enabled'] ?? null)
            || ! is_bool($manifest['selection']['restricted_validation_only'] ?? null)
            || ! is_array($manifest['renderer'] ?? null)
            || ! in_array($manifest['renderer']['status'] ?? null, ['not_implemented', 'implemented'], true)
            || ! array_key_exists('binding', $manifest['renderer'])
            || ! is_array($manifest['compatibility'] ?? null)
            || ! is_array($manifest['languages'] ?? null)
            || ! is_array($manifest['page_patterns'] ?? null)
            || ! is_array($manifest['intended_viewports'] ?? null)
            || ! is_array($manifest['navigation'] ?? null)
            || ! is_array($manifest['evidence'] ?? null)
            || ! in_array($manifest['evidence']['status'] ?? null, ['not_run', 'passed', 'failed'], true)) {
            return false;
        }

        if (($manifest['renderer']['status'] === 'not_implemented' && $manifest['renderer']['binding'] !== null)
            || ($manifest['renderer']['status'] === 'implemented'
                && (! is_string($manifest['renderer']['binding']) || $manifest['renderer']['binding'] === ''))) {
            return false;
        }

        if ($manifest['selection']['ordinary_enabled']) {
            return $this->ordinarySelectionAllowed($manifest);
        }

        if (in_array($manifest['lifecycle'], ['draft', 'validating'], true)) {
            return $this->restrictedValidationAllowed($manifest);
        }

        return $manifest['selection']['restricted_validation_only'] === false;
    }

    private function targetMatchesSurface(string $surface, mixed $target): bool
    {
        return match ($surface) {
            'web_administration', 'web_portal' => $target === 'web',
            'flutter_mobile' => $target === 'mobile',
            default => false,
        };
    }
}
