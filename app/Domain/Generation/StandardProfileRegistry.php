<?php

namespace App\Domain\Generation;

use DateTimeImmutable;
use RuntimeException;

final class StandardProfileRegistry
{
    /** @return array<string, mixed> */
    public function default(): array
    {
        $binding = config('standard_profiles.default');
        if (! is_array($binding) || ! is_string($binding['id'] ?? null) || ! is_string($binding['version'] ?? null)) {
            throw new RuntimeException('The default standard profile binding is malformed.');
        }

        $profile = $this->resolve($binding['id'], $binding['version']);
        if (! $this->defaultSelectionAllowed($profile)) {
            throw new RuntimeException('The default standard profile is not supported with passing promotion evidence.');
        }

        return $profile;
    }

    /** @return array<string, mixed> */
    public function resolve(string $id, string $version): array
    {
        $key = $id.'@'.$version;
        $profiles = config('standard_profiles.profiles');
        $path = is_array($profiles) ? ($profiles[$key] ?? null) : null;
        if (! is_string($path) || $path === '') {
            throw new RuntimeException("Unknown standard profile {$key}.");
        }
        $bytes = file_get_contents(base_path($path));
        if ($bytes === false) {
            throw new RuntimeException("Standard profile {$key} could not be read.");
        }
        $profile = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($profile)
            || ($profile['id'] ?? null) !== $id
            || ($profile['version'] ?? null) !== $version
            || ! in_array($profile['lifecycle'] ?? null, ['draft', 'validating', 'supported', 'deprecated'], true)
            || ! is_array($profile['capabilities'] ?? null)) {
            throw new RuntimeException("Standard profile {$key} is malformed.");
        }
        foreach ($profile['capabilities'] as $name => $capability) {
            if (! is_string($name) || ! is_array($capability)
                || ! in_array($capability['support'] ?? null, ['supported', 'validating', 'unsupported', 'deprecated'], true)
                || ! is_string($capability['reason'] ?? null) || trim($capability['reason']) === '') {
                throw new RuntimeException("Standard profile {$key} has a malformed capability matrix.");
            }
        }
        if (array_key_exists('release', $profile) && ! $this->releaseMetadataValid($profile)) {
            throw new RuntimeException("Standard profile {$key} has malformed or stale release metadata.");
        }

        return $profile;
    }

    /** @param array<string, mixed> $profile */
    public function ordinarySelectionAllowed(array $profile): bool
    {
        return ($profile['lifecycle'] ?? null) === 'supported';
    }

    /** @param array<string, mixed> $profile */
    public function defaultSelectionAllowed(array $profile): bool
    {
        return $this->ordinarySelectionAllowed($profile)
            && ($profile['eligible_as_default'] ?? false) === true
            && ($profile['evidence']['status'] ?? null) === 'passed'
            && is_string($profile['evidence']['artifact_revision'] ?? null)
            && ($profile['evidence']['artifact_revision'] ?? '') !== ''
            && is_string($profile['evidence']['verified_at'] ?? null)
            && ($profile['evidence']['verified_at'] ?? '') !== ''
            && $this->releaseMetadataValid($profile);
    }

    /** @param array<string, mixed> $profile */
    public function releaseMetadataValid(array $profile): bool
    {
        $release = $profile['release'] ?? null;
        $evidence = $profile['evidence'] ?? null;
        if (! is_array($release) || ! is_array($evidence)
            || ! is_string($release['published_at'] ?? null)
            || ! is_int($release['evidence_max_age_days'] ?? null)
            || $release['evidence_max_age_days'] < 1 || $release['evidence_max_age_days'] > 365
            || ! is_array($release['preset'] ?? null)
            || ! is_string($release['preset']['id'] ?? null)
            || ! is_string($release['preset']['version'] ?? null)
            || ! is_array($release['toolchain'] ?? null) || $release['toolchain'] === []
            || ! is_array($release['artifacts'] ?? null) || ! array_is_list($release['artifacts'])) {
            return false;
        }
        foreach ($release['toolchain'] as $name => $version) {
            if (! is_string($name) || $name === '' || ! is_string($version) || trim($version) === '') {
                return false;
            }
        }
        try {
            $publishedAt = new DateTimeImmutable($release['published_at']);
            $verifiedAt = new DateTimeImmutable((string) ($evidence['verified_at'] ?? ''));
            $expiresAt = $verifiedAt->modify('+'.$release['evidence_max_age_days'].' days');
        } catch (\Exception) {
            return false;
        }
        $now = new DateTimeImmutable('now');
        if ($publishedAt < $verifiedAt || $verifiedAt > $now->modify('+5 minutes') || $expiresAt < $now) {
            return false;
        }
        $requiredRoles = ['preset_manifest', 'composer_lock', 'npm_lock', 'dependency_inventory', 'license_inventory', 'promotion_evidence'];
        $seen = [];
        $artifactPaths = [];
        foreach ($release['artifacts'] as $artifact) {
            if (! is_array($artifact)
                || ! is_string($artifact['role'] ?? null) || ! in_array($artifact['role'], $requiredRoles, true) || isset($seen[$artifact['role']])
                || ! is_string($artifact['path'] ?? null) || $artifact['path'] === '' || str_starts_with($artifact['path'], '/')
                || str_contains($artifact['path'], '..') || ! preg_match('/^[a-f0-9]{64}$/', $artifact['sha256'] ?? '')) {
                return false;
            }
            $absolutePath = base_path($artifact['path']);
            if (! is_file($absolutePath) || hash_file('sha256', $absolutePath) !== $artifact['sha256']) {
                return false;
            }
            $seen[$artifact['role']] = true;
            $artifactPaths[$artifact['role']] = $absolutePath;
        }

        if (array_diff($requiredRoles, array_keys($seen)) !== []) {
            return false;
        }
        $manifestPath = $artifactPaths['preset_manifest'] ?? null;
        $promotionPath = $artifactPaths['promotion_evidence'] ?? null;
        if (! is_string($manifestPath) || ! is_string($promotionPath)) {
            return false;
        }
        try {
            $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
            $promotion = json_decode((string) file_get_contents($promotionPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        return is_array($manifest) && is_array($promotion)
            && ($manifest['id'] ?? null) === $release['preset']['id']
            && ($manifest['version'] ?? null) === $release['preset']['version']
            && ($manifest['stack'] ?? null) === $release['toolchain']
            && ($promotion['standard_profile'] ?? null) === ($profile['id'] ?? '').'@'.($profile['version'] ?? '')
            && ($promotion['artifact_revision'] ?? null) === ($evidence['artifact_revision'] ?? null)
            && ($promotion['verified_at'] ?? null) === ($evidence['verified_at'] ?? null);
    }
}
