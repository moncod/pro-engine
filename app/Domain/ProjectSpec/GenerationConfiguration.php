<?php

namespace App\Domain\ProjectSpec;

use App\Domain\Generation\BusinessWebPreset;
use App\Domain\Generation\StandardProfileRegistry;
use App\Domain\Generation\Tor2BuildStandardV1Preset;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class GenerationConfiguration
{
    public const CAPABILITIES = [
        'web_application', 'flutter_mobile', 'monetary_operations', 'accounting_ledger',
        'savings_lending', 'lig_tenancy', 'offline_sync', 'maps_gis', 'advanced_search',
        'reports_exports', 'file_media',
    ];

    public function __construct(
        private readonly StandardProfileRegistry $profiles,
        private readonly FinancialPolicy $financialPolicies,
    ) {}

    /** @param array<string, mixed> $configuration */
    public function integrityHash(array $configuration): string
    {
        return hash('sha256', CanonicalJson::encode($configuration));
    }

    /** @return array<string, mixed> */
    public function defaults(?string $presetVersion = null): array
    {
        $legacy = $presetVersion === BusinessWebPreset::VERSION;
        $defaultProfile = $legacy
            ? ['id' => 'business-clean-legacy', 'version' => BusinessWebPreset::VERSION]
            : collect($this->profiles->default())->only(['id', 'version'])->all();

        return [
            'standard_profile' => $defaultProfile,
            'capabilities' => collect(self::CAPABILITIES)->map(fn (string $capability): array => [
                'name' => $capability,
                'state' => $capability === 'web_application' ? 'enabled' : 'not_applicable',
                'reason' => $capability === 'web_application'
                    ? ($legacy
                        ? 'Responsive web output retained for the explicitly bound legacy Business Clean preset.'
                        : 'Default responsive web output selected for TOR2Build Standard v1.')
                    : 'The approved scope does not currently require this capability.',
                'requirement_references' => [],
            ])->all(),
            'architecture' => [
                'style' => 'modular_monolith',
                'platforms' => ['responsive_web'],
            ],
            'toolchain' => [
                'php' => '8.4.1',
                'laravel' => '13.37.0',
                'node' => '24.11.0',
                'vue' => $legacy ? '3.5.22' : '3.5.44',
                'typescript' => '5.9.3',
                'postgresql' => '17.6',
                'redis' => '8.2',
            ],
            'ui_preset' => ['id' => 'business-clean', 'version' => $legacy ? BusinessWebPreset::VERSION : Tor2BuildStandardV1Preset::VERSION],
            'languages' => ['interface' => ['en', 'km'], 'documents' => ['en', 'km']],
            'business_timezone' => 'Asia/Phnom_Penh',
            'authorization' => ['permission_model' => 'province_scoped', 'data_scope' => 'province'],
            'financial_policy' => null,
            'synchronization_policy' => null,
            'required_documentation' => ['srs', 'architecture', 'erd', 'openapi', 'deployment', 'user_guide', 'test_results', 'conformance'],
            'required_exports' => ['source_zip', 'markdown', 'docx', 'pdf'],
            'approved_deviations' => [],
            'exclusions' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $configuration
     * @param  array<int, array<string, mixed>>  $requirements
     */
    public function validate(array $configuration, array $requirements): void
    {
        $profileBinding = $configuration['standard_profile'] ?? null;
        if (! is_array($profileBinding) || ! is_string($profileBinding['id'] ?? null) || ! is_string($profileBinding['version'] ?? null)) {
            throw ValidationException::withMessages(['generation_configuration.standard_profile' => 'An exact standard profile identifier and version are required.']);
        }
        try {
            $profile = $this->profiles->resolve($profileBinding['id'], $profileBinding['version']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['generation_configuration.standard_profile' => $exception->getMessage()]);
        }
        if (! $this->profiles->ordinarySelectionAllowed($profile)) {
            throw ValidationException::withMessages([
                'generation_configuration.standard_profile' => 'Only supported standard profile versions may be selected for a new or revised specification.',
            ]);
        }
        $decisions = $configuration['capabilities'] ?? null;
        if (! is_array($decisions) || ! array_is_list($decisions)) {
            throw ValidationException::withMessages(['generation_configuration.capabilities' => 'Capability decisions must be a list.']);
        }
        $codes = collect($requirements)->pluck('code')->filter(fn (mixed $code): bool => is_string($code))->all();
        $seen = [];
        foreach ($decisions as $decision) {
            $name = is_array($decision) ? ($decision['name'] ?? null) : null;
            $state = is_array($decision) ? ($decision['state'] ?? null) : null;
            $reason = is_array($decision) ? ($decision['reason'] ?? null) : null;
            $references = is_array($decision) ? ($decision['requirement_references'] ?? null) : null;
            if (! is_string($name) || ! in_array($name, self::CAPABILITIES, true) || isset($seen[$name])) {
                throw ValidationException::withMessages(['generation_configuration.capabilities' => 'Every known capability must have exactly one decision.']);
            }
            $seen[$name] = true;
            if (! in_array($state, ['enabled', 'not_applicable', 'unsupported', 'blocked'], true)
                || ! is_string($reason) || trim($reason) === '' || ! is_array($references)) {
                throw ValidationException::withMessages(["generation_configuration.capabilities.{$name}" => 'Capability state or references are malformed.']);
            }
            $profileCapability = $profile['capabilities'][$name] ?? null;
            if (! is_array($profileCapability)) {
                throw ValidationException::withMessages(["generation_configuration.capabilities.{$name}" => 'The selected standard profile does not declare this capability.']);
            }
            if ($state === 'enabled' && ($profileCapability['support'] ?? null) !== 'supported') {
                throw ValidationException::withMessages(["generation_configuration.capabilities.{$name}" => 'This capability cannot be enabled because the exact standard profile version is not supported for it. Record it as blocked or unsupported, or select a verified profile.']);
            }
            foreach ($references as $reference) {
                if (! is_string($reference) || ! in_array($reference, $codes, true)) {
                    throw ValidationException::withMessages(["generation_configuration.capabilities.{$name}" => 'Capability references must identify approved requirements.']);
                }
            }
            if ($references !== [] && $state === 'not_applicable') {
                throw ValidationException::withMessages(["generation_configuration.capabilities.{$name}" => 'A capability referenced by approved requirements cannot be marked not applicable.']);
            }
        }
        if (array_diff(self::CAPABILITIES, array_keys($seen)) !== []) {
            throw ValidationException::withMessages(['generation_configuration.capabilities' => 'Every standard capability requires an explicit decision.']);
        }
        $financialPolicy = $configuration['financial_policy'] ?? null;
        if ($financialPolicy !== null) {
            if (! is_array($financialPolicy)) {
                throw ValidationException::withMessages(['generation_configuration.financial_policy' => 'Financial policy must be an object or null.']);
            }
            $this->financialPolicies->validate($financialPolicy, (string) ($configuration['business_timezone'] ?? ''));
        }
        $monetaryState = collect($decisions)->firstWhere('name', 'monetary_operations')['state'] ?? null;
        $ledgerState = collect($decisions)->firstWhere('name', 'accounting_ledger')['state'] ?? null;
        if (in_array('enabled', [$monetaryState, $ledgerState], true) && $financialPolicy === null) {
            throw ValidationException::withMessages([
                'generation_configuration.financial_policy' => 'Enabled financial capabilities require an approved exact-money policy.',
            ]);
        }
    }

    /** @param array<string, mixed> $configuration */
    public function assertPresetBinding(array $configuration, string $presetId, string $presetVersion): void
    {
        if ($presetId !== BusinessWebPreset::ID) {
            throw ValidationException::withMessages([
                'generation_configuration.standard_profile' => 'The selected preset does not have a registered standard profile binding.',
            ]);
        }

        $expected = $this->defaults($presetVersion)['standard_profile'];
        if (($configuration['standard_profile'] ?? null) !== $expected) {
            throw ValidationException::withMessages([
                'generation_configuration.standard_profile' => 'The exact standard profile identifier and version must match the selected preset version.',
            ]);
        }

        if ($presetVersion === BusinessWebPreset::VERSION) {
            $this->assertLegacyPresetCompatibility($configuration);
        }
    }

    /** @param array<string, mixed> $configuration */
    public function assertLegacyPresetCompatibility(array $configuration): void
    {
        $decisions = $configuration['capabilities'] ?? null;
        if (! is_array($decisions)) {
            throw ValidationException::withMessages(['generation_configuration.capabilities' => 'Capability decisions are malformed.']);
        }
        foreach ($decisions as $decision) {
            if (! is_array($decision) || (($decision['state'] ?? null) === 'enabled' && ($decision['name'] ?? null) !== 'web_application')) {
                throw ValidationException::withMessages([
                    'generation_configuration.capabilities' => 'The selected legacy preset cannot generate one or more enabled capabilities. Select a verified compatible profile or resolve the capability decision.',
                ]);
            }
        }
    }
}
