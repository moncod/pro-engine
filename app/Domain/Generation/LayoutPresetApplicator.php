<?php

namespace App\Domain\Generation;

use Illuminate\Validation\ValidationException;

final class LayoutPresetApplicator
{
    public function __construct(private readonly LayoutPresetRendererRegistry $renderers) {}

    /**
     * @param  array<string, string>  $files
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function apply(array $files, array $input, bool $restrictedValidation): array
    {
        $surfaces = $input['ui_configuration']['surfaces'] ?? null;
        if (! is_array($surfaces)) {
            throw ValidationException::withMessages(['ui_configuration.surfaces' => 'Approved layout surfaces are missing or malformed.']);
        }

        $enabled = collect($surfaces)
            ->filter(fn (mixed $surface): bool => is_array($surface) && ($surface['enabled'] ?? false) === true)
            ->sortKeys();
        if ($enabled->isEmpty()) {
            throw ValidationException::withMessages(['ui_configuration.surfaces' => 'At least one generated surface must be enabled.']);
        }
        $compositeWeb = $enabled->has('web_administration') && $enabled->has('web_portal');

        $bindings = [];
        $usesLayoutList = false;
        foreach ($enabled as $surface => $selection) {
            $preset = $selection['preset'] ?? null;
            if (! is_string($surface) || ! is_array($preset)
                || ! is_string($preset['id'] ?? null) || ! is_string($preset['version'] ?? null)) {
                throw ValidationException::withMessages(['ui_configuration.surfaces' => 'Every enabled surface must bind an exact layout preset version.']);
            }
            $files = $this->renderers
                ->resolve($surface, $preset['id'], $preset['version'], $restrictedValidation)
                ->apply($files, $restrictedValidation);
            $manifest = json_decode($files['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($manifest)) {
                throw new PresetValidationException(['Generated layout manifest is malformed.']);
            }
            $usesLayoutList = $usesLayoutList || is_array($manifest['layout_presets'] ?? null);
            $candidates = array_values(array_filter([
                $manifest['layout_preset'] ?? null,
                ...(is_array($manifest['layout_presets'] ?? null) ? $manifest['layout_presets'] : []),
            ], 'is_array'));
            foreach ($candidates as $binding) {
                if (is_string($binding['surface'] ?? null)) {
                    $bindings[$binding['surface']] = $binding;
                }
            }
            if ($compositeWeb && in_array($surface, ['web_administration', 'web_portal'], true)) {
                $files['web/src/layouts/'.($surface === 'web_administration'
                    ? 'AdministrationLayout.vue' : 'PortalLayout.vue')] = $files['web/src/layouts/AppLayout.vue'];
            }
        }

        if ($compositeWeb) {
            $files['web/src/layouts/AppLayout.vue'] = $this->compositeWebLayout();
            foreach ($files as $path => $bytes) {
                if (str_starts_with($path, 'backend/tests/Feature/')
                    && str_ends_with($path, 'NavigationTest.php')
                    && ! str_ends_with($bytes, "\n")) {
                    $files[$path] = $bytes."\n";
                }
            }
        }
        $manifest = json_decode($files['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest)) {
            throw new PresetValidationException(['Generated layout manifest is malformed.']);
        }
        if (count($bindings) > 1 || $usesLayoutList) {
            ksort($bindings);
            $manifest['layout_presets'] = array_values($bindings);
            unset($manifest['layout_preset']);
        } else {
            $manifest['layout_preset'] = array_values($bindings)[0] ?? null;
            unset($manifest['layout_presets']);
        }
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

    private function compositeWebLayout(): string
    {
        return <<<'VUE'
<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AdministrationLayout from './AdministrationLayout.vue';
import PortalLayout from './PortalLayout.vue';

defineOptions({ name: 'CompositeSurfaceLayout' });
const page = usePage();
const layout = computed(() => page.url.startsWith('/admin') ? AdministrationLayout : PortalLayout);
</script>

<template>
    <component :is="layout">
        <slot />
    </component>
</template>
VUE;
    }
}
