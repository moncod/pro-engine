<?php

namespace App\Domain\Generation;

use Illuminate\Contracts\Container\Container;
use RuntimeException;

final class LayoutPresetRendererRegistry
{
    public function __construct(
        private readonly Container $container,
        private readonly LayoutPresetRegistry $presets,
    ) {}

    public function resolve(string $surface, string $id, string $version, bool $restrictedValidation = true): LayoutPresetRenderer
    {
        $manifest = $this->presets->resolve($surface, $id, $version);
        $allowed = $restrictedValidation
            ? ($this->presets->restrictedValidationAllowed($manifest) || $this->presets->ordinarySelectionAllowed($manifest))
            : $this->presets->ordinarySelectionAllowed($manifest);
        if (! $allowed) {
            $mode = $restrictedValidation ? 'restricted validation' : 'ordinary generation';
            throw new RuntimeException("Layout preset {$id}@{$version} is not available for {$mode}.");
        }

        $key = $surface.'/'.$id.'@'.$version;
        $renderers = config('layout_presets.renderers');
        $rendererClass = is_array($renderers) ? ($renderers[$key] ?? null) : null;
        if (! is_string($rendererClass) || $rendererClass === '') {
            throw new RuntimeException("No layout renderer is registered for {$key}.");
        }
        $renderer = $this->container->make($rendererClass);
        if (! $renderer instanceof LayoutPresetRenderer) {
            throw new RuntimeException("Layout renderer for {$key} does not implement the renderer contract.");
        }
        if ($renderer->id() !== $id || $renderer->version() !== $version
            || ($manifest['renderer']['binding'] ?? null) !== $rendererClass) {
            throw new RuntimeException("Layout renderer identity does not match {$key}.");
        }

        return $renderer;
    }
}
