<?php

namespace App\Domain\Generation;

use Illuminate\Contracts\Container\Container;
use RuntimeException;

final class PresetRendererRegistry
{
    public function __construct(private readonly Container $container) {}

    public function resolve(string $id, string $version): PresetRenderer
    {
        $key = $id.'@'.$version;
        $renderers = config('presets.renderers');
        $rendererClass = is_array($renderers) ? ($renderers[$key] ?? null) : null;
        if (! is_string($rendererClass) || $rendererClass === '') {
            throw new RuntimeException("No renderer is registered for preset {$key}.");
        }
        $renderer = $this->container->make($rendererClass);
        if (! $renderer instanceof PresetRenderer) {
            throw new RuntimeException("Renderer for preset {$key} does not implement the preset renderer contract.");
        }
        if ($renderer->id() !== $id || $renderer->version() !== $version) {
            throw new RuntimeException("Renderer identity does not match preset {$key}.");
        }

        return $renderer;
    }
}
