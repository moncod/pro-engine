<?php

namespace App\Console\Commands;

use App\Domain\Generation\MaintainerPresetValidation;
use App\Models\User;
use Illuminate\Console\Command;

final class RenderPresetFixture extends Command
{
    protected $signature = 'preset:render-fixture
        {--actor= : Allowlisted user ID}
        {--preset=business-web-laravel-vue-pg : Exact preset identifier}
        {--preset-version=0.1.2 : Exact preset version}
        {--fixture=iam-lite-approved : Registered synthetic fixture}';

    protected $description = 'Render an unverified synthetic preset fixture without executing generated code';

    public function handle(MaintainerPresetValidation $validation): int
    {
        $actorId = $this->option('actor');
        $presetId = $this->option('preset');
        $presetVersion = $this->option('preset-version');
        $fixture = $this->option('fixture');
        if (! is_string($actorId) || $actorId === '' || ! ctype_digit($actorId)
            || ! is_string($presetId) || $presetId === ''
            || ! is_string($presetVersion) || ! preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $presetVersion)
            || ! is_string($fixture) || $fixture === '') {
            $this->error('A valid --actor, --preset, --preset-version, and --fixture are required.');

            return self::FAILURE;
        }
        $actor = User::query()->whereKey((int) $actorId)->firstOrFail();
        $run = $validation->renderFixture($actor, $fixture, $presetId, $presetVersion);
        $this->info("Rendered {$run->preset_id}@{$run->preset_version}: {$run->file_count} files ({$run->used_bytes} bytes); execution NOT RUN; run {$run->id}.");

        return self::SUCCESS;
    }
}
