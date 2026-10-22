<?php

namespace App\Domain\Generation;

use App\Models\PresetValidationRun;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class MaintainerPresetValidation
{
    public function __construct(private readonly PresetRendererRegistry $renderers) {}

    public function renderFixture(
        User $actor,
        string $fixture = 'iam-lite-approved',
        string $presetId = BusinessWebPreset::ID,
        string $presetVersion = BusinessWebPreset::VERSION,
    ): PresetValidationRun {
        $policy = config('presets.maintainer_validation');
        if (! $policy['enabled'] || ! in_array((string) $actor->id, $policy['user_ids'], true)) {
            throw new AuthorizationException('Maintainer preset validation is disabled or the actor is not allowlisted.');
        }
        $binding = $presetId.'@'.$presetVersion;
        $fixtures = config('presets.validation_fixtures');
        $fixturePath = is_array($fixtures) && is_array($fixtures[$binding] ?? null)
            ? ($fixtures[$binding][$fixture] ?? null)
            : null;
        if (! is_string($fixturePath) || $fixturePath === '') {
            throw new PresetValidationException(["Unknown maintainer fixture {$fixture} for {$binding}."]);
        }
        $fixtureBytes = file_get_contents(base_path($fixturePath));
        if ($fixtureBytes === false) {
            throw new RuntimeException('Maintainer fixture could not be read.');
        }
        $input = json_decode($fixtureBytes, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($input)) {
            throw new RuntimeException('Maintainer fixture root must be an object.');
        }
        $renderer = $this->renderers->resolve($presetId, $presetVersion);
        $files = $renderer->render($input, true);
        $used = array_sum(array_map('strlen', $files));
        $budget = (int) $policy['max_output_bytes'];
        if ($used > $budget) {
            throw new RuntimeException("Preset output exceeds the {$budget}-byte maintainer budget.");
        }

        return DB::transaction(function () use ($actor, $fixture, $files, $used, $budget, $renderer): PresetValidationRun {
            $treeHash = hash('sha256', implode('', array_map(fn (string $bytes, string $path): string => $path."\0".hash('sha256', $bytes), $files, array_keys($files))));
            $run = PresetValidationRun::query()->create(['initiated_by' => $actor->id, 'preset_id' => $renderer->id(),
                'preset_version' => $renderer->version(), 'fixture' => $fixture, 'status' => 'rendered_not_executed',
                'budget_bytes' => $budget, 'used_bytes' => $used, 'file_count' => count($files), 'tree_hash' => $treeHash,
                'event_log' => [['event' => 'maintainer_fixture_rendered', 'at' => now()->toIso8601String(), 'execution' => 'not_run']]]);
            foreach ($files as $path => $bytes) {
                Storage::disk('private')->put("preset-validations/{$run->id}/tree/{$path}", $bytes);
            }

            return $run;
        });
    }
}
