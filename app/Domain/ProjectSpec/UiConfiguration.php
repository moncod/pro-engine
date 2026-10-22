<?php

namespace App\Domain\ProjectSpec;

use Illuminate\Validation\ValidationException;

final class UiConfiguration
{
    private const RECOMMENDATION_SIGNALS = ['browser_workflow', 'multiple_roles', 'administrative_work', 'many_workflows'];

    private const RECOMMENDATION_LIMITATIONS = ['mobile_layout_unavailable'];

    /** @return array<string, mixed> */
    public function defaults(string $brandName): array
    {
        return [
            'configuration_version' => '1.0.0',
            'layout' => 'top-navigation',
            'primary_color' => '#087f5b',
            'brand_name' => $brandName,
            'logo' => null,
            'branding' => [
                'name' => $brandName,
                'logo' => null,
            ],
            'navigation' => $this->navigationDefaults(),
            'appearance' => 'light',
            'density' => 'comfortable',
            'languages' => ['en', 'km'],
            'surfaces' => [
                'web_administration' => ['enabled' => false, 'target' => 'web', 'preset' => null],
                'web_portal' => ['enabled' => true, 'target' => 'web', 'preset' => ['id' => 'top-navigation', 'version' => '1.0.0']],
                'flutter_mobile' => ['enabled' => false, 'target' => 'mobile', 'preset' => null],
            ],
            'recommendation' => [
                'engine_version' => '1.0.0',
                'surface' => 'web_portal',
                'preset' => ['id' => 'top-navigation', 'version' => '1.0.0'],
                'selection_source' => 'recommendation',
                'reason_code' => 'verified_compatible_web_layout',
                'tor_signals' => ['browser_workflow'],
                'limitations' => [],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function compactSidebarDefaults(string $brandName): array
    {
        $configuration = $this->defaults($brandName);
        $configuration['layout'] = 'compact-sidebar';
        $configuration['navigation'] = $this->navigationDefaults(surface: 'web_administration');
        $configuration['surfaces'] = $this->surfaceDefaults('compact-sidebar');

        return $configuration;
    }

    /** @return array<string, mixed> */
    public function businessSidebarDefaults(string $brandName): array
    {
        $configuration = $this->defaults($brandName);
        $configuration['layout'] = 'business-sidebar';
        $configuration['navigation'] = $this->navigationDefaults(surface: 'web_administration');
        $configuration['surfaces'] = $this->surfaceDefaults('business-sidebar');

        return $configuration;
    }

    /** @return array<string, mixed> */
    public function sidebarWorkspaceDefaults(string $brandName): array
    {
        $configuration = $this->defaults($brandName);
        $configuration['layout'] = 'sidebar-workspace';
        $configuration['surfaces'] = $this->surfaceDefaults('sidebar-workspace');

        return $configuration;
    }

    /** @return array<string, mixed> */
    public function adaptiveBottomNavigationDefaults(string $brandName): array
    {
        $configuration = $this->defaults($brandName);
        $configuration['layout'] = 'adaptive-bottom-navigation';
        $configuration['navigation'] = $this->navigationDefaults(surface: 'flutter_mobile');
        $configuration['surfaces'] = [
            'web_administration' => ['enabled' => false, 'target' => 'web', 'preset' => null],
            'web_portal' => ['enabled' => false, 'target' => 'web', 'preset' => null],
            'flutter_mobile' => [
                'enabled' => true,
                'target' => 'mobile',
                'preset' => ['id' => 'adaptive-bottom-navigation', 'version' => '1.0.0'],
            ],
        ];
        $configuration['recommendation'] = [
            'engine_version' => '1.0.0',
            'surface' => 'flutter_mobile',
            'preset' => ['id' => 'adaptive-bottom-navigation', 'version' => '1.0.0'],
            'selection_source' => 'recommendation',
            'reason_code' => 'verified_compatible_mobile_layout',
            'tor_signals' => ['browser_workflow'],
            'limitations' => [],
        ];

        return $configuration;
    }

    /** @return array<string, mixed> */
    public function adaptiveDrawerNavigationDefaults(string $brandName): array
    {
        $configuration = $this->adaptiveBottomNavigationDefaults($brandName);
        $configuration['layout'] = 'adaptive-drawer-navigation';
        $configuration['surfaces']['flutter_mobile']['preset']['id'] = 'adaptive-drawer-navigation';
        $configuration['recommendation']['preset']['id'] = 'adaptive-drawer-navigation';

        return $configuration;
    }

    /**
     * @param  array<string, mixed>  $configuration
     * @param  array<int, array<string, mixed>>  $actors
     * @param  array<int, array<string, mixed>>  $workflows
     * @param  array<string, mixed>  $generationConfiguration
     * @return array<string, mixed>
     */
    public function withRecommendation(array $configuration, array $actors, array $workflows, array $generationConfiguration): array
    {
        $signals = ['browser_workflow'];
        if (count($actors) > 1) {
            $signals[] = 'multiple_roles';
        }
        $actorText = collect($actors)->flatMap(function (array $actor): array {
            $permissions = is_array($actor['permissions'] ?? null) ? $actor['permissions'] : [];

            return [(string) ($actor['name'] ?? ''), ...array_filter($permissions, 'is_string')];
        })->implode(' ');
        if (preg_match('/admin|manage|configuration|setting/i', $actorText)) {
            $signals[] = 'administrative_work';
        }
        if (count($workflows) >= 6) {
            $signals[] = 'many_workflows';
        }
        $capabilities = is_array($generationConfiguration['capabilities'] ?? null)
            ? $generationConfiguration['capabilities'] : [];
        $mobileEnabled = collect($capabilities)->contains(fn ($capability): bool => is_array($capability)
            && ($capability['name'] ?? null) === 'flutter_mobile' && ($capability['state'] ?? null) === 'enabled');

        $administrative = in_array('administrative_work', $signals, true);
        $configuration['recommendation'] = [
            'engine_version' => '1.0.0',
            'surface' => $mobileEnabled ? 'flutter_mobile' : ($administrative ? 'web_administration' : 'web_portal'),
            'preset' => ['id' => $mobileEnabled ? 'adaptive-bottom-navigation' : ($administrative ? 'compact-sidebar' : 'top-navigation'), 'version' => '1.0.0'],
            'selection_source' => 'recommendation',
            'reason_code' => $mobileEnabled ? 'verified_compatible_mobile_layout' : ($administrative ? 'verified_compatible_admin_layout' : 'verified_compatible_web_layout'),
            'tor_signals' => array_values(array_unique($signals)),
            'limitations' => [],
        ];

        return $configuration;
    }

    /** @param array<string, mixed>|null $configuration
     * @return array<string, mixed>
     */
    public function withDefaults(?array $configuration, string $brandName): array
    {
        $configuration ??= [];
        $layout = in_array($configuration['layout'] ?? null, ['compact-sidebar', 'business-sidebar', 'sidebar-workspace', 'adaptive-bottom-navigation', 'adaptive-drawer-navigation'], true)
            ? $configuration['layout'] : 'top-navigation';
        $resolvedBrandName = is_string($configuration['branding']['name'] ?? null)
            ? $configuration['branding']['name']
            : (is_string($configuration['brand_name'] ?? null) ? $configuration['brand_name'] : $brandName);
        $configuration['brand_name'] = $resolvedBrandName;
        $configuration['branding'] = ['name' => $resolvedBrandName, 'logo' => null];
        $configuration['navigation'] ??= $this->navigationDefaults(surface: match ($layout) {
            'top-navigation', 'sidebar-workspace' => 'web_portal',
            'adaptive-bottom-navigation', 'adaptive-drawer-navigation' => 'flutter_mobile',
            default => 'web_administration',
        });

        $defaults = match ($layout) {
            'compact-sidebar' => $this->compactSidebarDefaults($brandName),
            'business-sidebar' => $this->businessSidebarDefaults($brandName),
            'sidebar-workspace' => $this->sidebarWorkspaceDefaults($brandName),
            'adaptive-bottom-navigation' => $this->adaptiveBottomNavigationDefaults($brandName),
            'adaptive-drawer-navigation' => $this->adaptiveDrawerNavigationDefaults($brandName),
            default => $this->defaults($brandName),
        };

        return array_replace($defaults, $configuration);
    }

    /** @param array<string, mixed> $configuration */
    public function validate(array $configuration): void
    {
        $layout = $configuration['layout'] ?? null;
        $expected = match ($layout) {
            'compact-sidebar' => $this->compactSidebarDefaults((string) ($configuration['brand_name'] ?? '')),
            'business-sidebar' => $this->businessSidebarDefaults((string) ($configuration['brand_name'] ?? '')),
            'sidebar-workspace' => $this->sidebarWorkspaceDefaults((string) ($configuration['brand_name'] ?? '')),
            'adaptive-bottom-navigation' => $this->adaptiveBottomNavigationDefaults((string) ($configuration['brand_name'] ?? '')),
            'adaptive-drawer-navigation' => $this->adaptiveDrawerNavigationDefaults((string) ($configuration['brand_name'] ?? '')),
            default => $this->defaults((string) ($configuration['brand_name'] ?? '')),
        };
        foreach (['configuration_version', 'layout', 'primary_color', 'logo', 'appearance', 'density', 'languages'] as $key) {
            if (($configuration[$key] ?? null) !== $expected[$key]) {
                throw ValidationException::withMessages([
                    "ui_configuration.{$key}" => 'The selected UI configuration includes an unsupported generated surface or preset.',
                ]);
            }
        }
        $this->validateSurfaces($configuration['surfaces'] ?? null, $layout);
        $brandName = $configuration['brand_name'] ?? null;
        $branding = $configuration['branding'] ?? null;
        if (! is_string($brandName) || trim($brandName) === '' || mb_strlen($brandName) > 120
            || preg_match('/[\x00-\x1F\x7F]/u', $brandName)
            || ! is_array($branding)
            || array_keys($branding) !== ['name', 'logo']
            || ($branding['name'] ?? null) !== $brandName
            || ! array_key_exists('logo', $branding)
            || $branding['logo'] !== null) {
            throw ValidationException::withMessages(['ui_configuration.brand_name' => 'A valid brand name is required.']);
        }
        $navigation = $configuration['navigation'] ?? null;
        $labels = is_array($navigation) && is_array($navigation['home_destination']['labels'] ?? null)
            ? $navigation['home_destination']['labels'] : null;
        $englishLabel = $labels['en'] ?? null;
        $khmerLabel = $labels['km'] ?? null;
        $navigationSurface = match ($layout) {
            'top-navigation', 'sidebar-workspace' => 'web_portal',
            'adaptive-bottom-navigation', 'adaptive-drawer-navigation' => 'flutter_mobile',
            default => 'web_administration',
        };
        if (! $this->validNavigationLabel($englishLabel)
            || ! $this->validNavigationLabel($khmerLabel)
            || $navigation !== $this->navigationDefaults($englishLabel, $khmerLabel, $navigationSurface)) {
            throw ValidationException::withMessages([
                'ui_configuration.navigation' => 'The navigation configuration includes an unsupported destination, label, order, or role visibility rule.',
            ]);
        }
        $recommendation = $configuration['recommendation'] ?? null;
        if (! is_array($recommendation)
            || ($recommendation['engine_version'] ?? null) !== '1.0.0'
            || ! in_array([
                $recommendation['surface'] ?? null,
                $recommendation['preset'] ?? null,
                $recommendation['reason_code'] ?? null,
            ], [
                ['web_portal', ['id' => 'top-navigation', 'version' => '1.0.0'], 'verified_compatible_web_layout'],
                ['web_administration', ['id' => 'compact-sidebar', 'version' => '1.0.0'], 'verified_compatible_admin_layout'],
                ['flutter_mobile', ['id' => 'adaptive-bottom-navigation', 'version' => '1.0.0'], 'verified_compatible_mobile_layout'],
                ['flutter_mobile', ['id' => 'adaptive-drawer-navigation', 'version' => '1.0.0'], 'verified_compatible_mobile_layout'],
            ], true)
            || ($recommendation['selection_source'] ?? null) !== 'recommendation'
            || ! $this->validStringSubset($recommendation['tor_signals'] ?? null, self::RECOMMENDATION_SIGNALS, false)
            || ! $this->validStringSubset($recommendation['limitations'] ?? null, self::RECOMMENDATION_LIMITATIONS, true)) {
            throw ValidationException::withMessages([
                'ui_configuration.recommendation' => 'The layout recommendation is malformed or references an unsupported preset.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $configuration
     * @param  array<string, mixed>  $generationConfiguration
     */
    public function validateGenerationCompatibility(array $configuration, array $generationConfiguration): void
    {
        $surfaces = $configuration['surfaces'] ?? [];
        $webEnabled = (bool) ($surfaces['web_administration']['enabled'] ?? false)
            || (bool) ($surfaces['web_portal']['enabled'] ?? false);
        $mobileEnabled = (bool) ($surfaces['flutter_mobile']['enabled'] ?? false);
        $platforms = $generationConfiguration['architecture']['platforms'] ?? null;
        $acceptedPlatforms = $webEnabled
            ? [
                ['responsive_web', ...($mobileEnabled ? ['flutter_mobile'] : [])],
                ['web', ...($mobileEnabled ? ['flutter_mobile'] : [])],
            ]
            : [[$mobileEnabled ? 'flutter_mobile' : null]];
        if (! $mobileEnabled && ! $webEnabled) {
            $acceptedPlatforms = [];
        }

        if (! is_array($platforms) || ! in_array($platforms, $acceptedPlatforms, true)) {
            throw ValidationException::withMessages([
                'generation_configuration.architecture.platforms' => 'Approved platforms must exactly match the enabled generated surfaces.',
            ]);
        }

        $decisions = $generationConfiguration['capabilities'] ?? null;
        if (! is_array($decisions)) {
            throw ValidationException::withMessages([
                'generation_configuration.capabilities' => 'Capability decisions must be available for generated-surface validation.',
            ]);
        }
        $states = [];
        foreach ($decisions as $decision) {
            if (is_array($decision) && is_string($decision['name'] ?? null)) {
                $states[$decision['name']] = $decision['state'] ?? null;
            }
        }
        foreach (['web_application' => $webEnabled, 'flutter_mobile' => $mobileEnabled] as $capability => $enabled) {
            if ((($states[$capability] ?? null) === 'enabled') !== $enabled) {
                throw ValidationException::withMessages([
                    "generation_configuration.capabilities.{$capability}" => 'The capability decision must match the enabled generated surfaces.',
                ]);
            }
        }
    }

    /** @param list<string> $allowed */
    private function validStringSubset(mixed $value, array $allowed, bool $emptyAllowed): bool
    {
        return is_array($value) && array_is_list($value)
            && ($emptyAllowed || $value !== [])
            && count($value) === count(array_unique($value))
            && collect($value)->every(fn ($item): bool => is_string($item) && in_array($item, $allowed, true));
    }

    /** @return array<string, mixed> */
    private function navigationDefaults(
        string $englishLabel = 'Assets',
        string $khmerLabel = 'ទ្រព្យសម្បត្តិ',
        string $surface = 'web_portal',
    ): array {
        return [
            'version' => '1.0.0',
            'surface' => $surface,
            'home_destination' => [
                'id' => 'assets',
                'route' => '/assets',
                'labels' => ['en' => $englishLabel, 'km' => $khmerLabel],
                'visible_to' => ['admin', 'staff'],
            ],
            'primary_items' => [],
            'utility_actions' => [
                ['id' => 'language_switcher', 'visible_to' => ['admin', 'staff']],
                ['id' => 'sign_out', 'visible_to' => ['admin', 'staff']],
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function surfaceDefaults(string $layout): array
    {
        return [
            'web_administration' => [
                'enabled' => in_array($layout, ['compact-sidebar', 'business-sidebar'], true),
                'target' => 'web',
                'preset' => in_array($layout, ['compact-sidebar', 'business-sidebar'], true)
                    ? ['id' => $layout, 'version' => '1.0.0'] : null,
            ],
            'web_portal' => [
                'enabled' => in_array($layout, ['top-navigation', 'sidebar-workspace'], true),
                'target' => 'web',
                'preset' => in_array($layout, ['top-navigation', 'sidebar-workspace'], true)
                    ? ['id' => $layout, 'version' => '1.0.0'] : null,
            ],
            'flutter_mobile' => ['enabled' => false, 'target' => 'mobile', 'preset' => null],
        ];
    }

    private function validNavigationLabel(mixed $label): bool
    {
        return is_string($label)
            && $label !== ''
            && trim($label) === $label
            && mb_strlen($label) <= 80
            && ! preg_match('/[\x00-\x1F\x7F]/u', $label);
    }

    private function validateSurfaces(mixed $surfaces, mixed $layout): void
    {
        $allowed = [
            'web_administration' => ['target' => 'web', 'presets' => ['business-sidebar', 'compact-sidebar']],
            'web_portal' => ['target' => 'web', 'presets' => ['top-navigation', 'sidebar-workspace']],
            'flutter_mobile' => ['target' => 'mobile', 'presets' => ['adaptive-bottom-navigation', 'adaptive-drawer-navigation']],
        ];
        if (! is_array($surfaces) || array_keys($surfaces) !== array_keys($allowed)) {
            throw ValidationException::withMessages([
                'ui_configuration.surfaces' => 'Every supported generated surface must be recorded exactly once.',
            ]);
        }

        $enabledLayouts = [];
        foreach ($allowed as $surface => $contract) {
            $selection = $surfaces[$surface] ?? null;
            $preset = is_array($selection) ? ($selection['preset'] ?? null) : null;
            $enabled = is_array($selection) ? ($selection['enabled'] ?? null) : null;
            $validPreset = is_array($preset)
                && array_keys($preset) === ['id', 'version']
                && in_array($preset['id'] ?? null, $contract['presets'], true)
                && ($preset['version'] ?? null) === '1.0.0';
            if (! is_array($selection)
                || array_keys($selection) !== ['enabled', 'target', 'preset']
                || ! is_bool($enabled)
                || ($selection['target'] ?? null) !== $contract['target']
                || ($enabled && ! $validPreset)
                || (! $enabled && $preset !== null)) {
                throw ValidationException::withMessages([
                    "ui_configuration.surfaces.{$surface}" => 'The surface must bind an exact supported preset when enabled and no preset when excluded.',
                ]);
            }
            if ($enabled) {
                $enabledLayouts[] = $preset['id'];
            }
        }
        if ($enabledLayouts === [] || ! is_string($layout) || ! in_array($layout, $enabledLayouts, true)) {
            throw ValidationException::withMessages([
                'ui_configuration.layout' => 'The primary layout must be one of the enabled surface presets.',
            ]);
        }
    }
}
