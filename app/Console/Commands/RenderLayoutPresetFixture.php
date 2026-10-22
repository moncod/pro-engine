<?php

namespace App\Console\Commands;

use App\Domain\Generation\LayoutPresetApplicator;
use App\Domain\Generation\LayoutPresetRendererRegistry;
use App\Domain\Generation\PresetRendererRegistry;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class RenderLayoutPresetFixture extends Command
{
    protected $signature = 'layout-preset:render-fixture
        {output : Empty directory below the system temporary directory}
        {--preset=business-web-laravel-vue-pg : Exact application preset identifier}
        {--preset-version=1.0.0 : Exact application preset version}
        {--surface=web_administration : Exact layout surface}
        {--layout=business-sidebar : Exact layout preset identifier}
        {--layout-version=1.0.0 : Exact layout preset version}
        {--fixture=general-web-approved : Registered synthetic fixture}
        {--composite : Render verified administration, portal, and mobile surfaces together}
        {--restricted-validation : Required acknowledgement}';

    protected $description = 'Materialize a restricted synthetic application/layout fixture without promoting it';

    public function handle(
        PresetRendererRegistry $applications,
        LayoutPresetRendererRegistry $layouts,
        LayoutPresetApplicator $applicator,
        Filesystem $filesystem,
    ): int {
        if (! config('presets.maintainer_validation.enabled') || ! $this->option('restricted-validation')) {
            $this->error('Restricted maintainer validation is disabled or was not acknowledged.');

            return self::FAILURE;
        }

        $options = collect(['preset', 'preset-version', 'surface', 'layout', 'layout-version', 'fixture'])
            ->mapWithKeys(fn (string $key): array => [$key => $this->stringOption($key)]);
        $binding = $options['preset'].'@'.$options['preset-version'];
        $fixtures = config('presets.validation_fixtures');
        $fixturePath = is_array($fixtures) && is_array($fixtures[$binding] ?? null)
            ? ($fixtures[$binding][$options['fixture']] ?? null)
            : null;
        if (! is_string($fixturePath) || $fixturePath === '') {
            throw new RuntimeException("Unknown synthetic fixture {$options['fixture']} for {$binding}.");
        }
        $input = json_decode((string) file_get_contents(base_path($fixturePath)), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($input)) {
            throw new RuntimeException('Synthetic fixture root must be an object.');
        }

        $composite = (bool) $this->option('composite');
        if ($composite) {
            $input['ui_configuration']['layout'] = 'top-navigation';
            $input['ui_configuration']['navigation']['surface'] = 'web_portal';
            $input['ui_configuration']['surfaces'] = [
                'web_administration' => ['enabled' => true, 'target' => 'web', 'preset' => ['id' => 'business-sidebar', 'version' => '1.0.0']],
                'web_portal' => ['enabled' => true, 'target' => 'web', 'preset' => ['id' => 'top-navigation', 'version' => '1.0.0']],
                'flutter_mobile' => ['enabled' => true, 'target' => 'mobile', 'preset' => ['id' => 'adaptive-drawer-navigation', 'version' => '1.0.0']],
            ];
        }

        $output = $this->safeOutputDirectory($this->stringArgument('output'), $filesystem);
        $base = $applications->resolve($options['preset'], $options['preset-version'])->render($input, true);
        $files = $composite
            ? $applicator->apply($base, $input, true)
            : $layouts->resolve($options['surface'], $options['layout'], $options['layout-version'])->apply($base, true);
        foreach ($files as $path => $bytes) {
            if (! preg_match('#^[A-Za-z0-9_.@-]+(?:/[A-Za-z0-9_.@-]+)*$#', $path) || str_contains($path, '..')) {
                throw new RuntimeException("Unsafe generated output path {$path}.");
            }
            $destination = $output.'/'.$path;
            $filesystem->ensureDirectoryExists(dirname($destination));
            $filesystem->put($destination, $bytes);
        }

        $label = $composite ? 'composite surfaces' : "{$options['layout']}@{$options['layout-version']}";
        $this->info("Materialized {$label} restricted fixture: ".count($files)." files in {$output}.");

        return self::SUCCESS;
    }

    private function stringOption(string $key): string
    {
        $value = $this->option($key);
        if (! is_string($value) || $value === '') {
            throw new RuntimeException("A non-empty --{$key} option is required.");
        }

        return $value;
    }

    private function stringArgument(string $key): string
    {
        $value = $this->argument($key);
        if (! is_string($value) || $value === '') {
            throw new RuntimeException("A non-empty {$key} argument is required.");
        }

        return $value;
    }

    private function safeOutputDirectory(string $requested, Filesystem $filesystem): string
    {
        $parent = realpath(dirname($requested));
        $temporaryRoots = array_values(array_unique(array_filter([
            realpath(sys_get_temp_dir()),
            realpath('/tmp'),
        ])));
        if ($parent === false || basename($requested) === ''
            || ! collect($temporaryRoots)->contains(
                fn (string $root): bool => $parent === $root || str_starts_with($parent, $root.DIRECTORY_SEPARATOR),
            )) {
            throw new RuntimeException('Fixture output must be below the system temporary directory.');
        }
        if ($filesystem->exists($requested) && (
            $filesystem->allFiles($requested) !== []
            || $filesystem->directories($requested) !== []
        )) {
            throw new RuntimeException('Fixture output directory must be empty.');
        }
        $filesystem->ensureDirectoryExists($requested);

        return (string) realpath($requested);
    }
}
