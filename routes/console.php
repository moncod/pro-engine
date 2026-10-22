<?php

use App\Domain\Generation\BuildWorkerClient;
use App\Domain\Generation\GenerationWorkflowDispatcher;
use App\Domain\Operations\RetentionEnforcer;
use App\Models\ChatGptOAuthTransaction;
use App\Models\GenerationPreview;
use App\Models\RetentionPolicy;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('generation:recover {--limit=25}', function (): void {
    $count = app(GenerationWorkflowDispatcher::class)->recover((int) $this->option('limit'));
    $this->info("Dispatched {$count} recoverable generation task(s).");
})->purpose('Recover and dispatch durable generation workflow tasks');

Schedule::command('generation:recover')->everyMinute()->withoutOverlapping();

Schedule::call(function (): void {
    GenerationPreview::query()->whereIn('status', ['provisioning', 'active'])->where('expires_at', '<=', now())
        ->each(function (GenerationPreview $preview): void {
            try {
                app(BuildWorkerClient::class)->stopPreview($preview->id);
            } catch (Throwable $exception) {
                report($exception);
            }
            $preview->update(['status' => 'expired', 'url' => null, 'access_token' => null, 'stopped_at' => now()]);
        });
})->name('generation-previews-expire')->everyMinute()->withoutOverlapping();

Artisan::command('retention:enforce {--execute} {--limit=100}', function (): void {
    $execute = (bool) $this->option('execute');
    RetentionPolicy::query()->where('enabled', true)->whereNotNull('project_id')->each(function (RetentionPolicy $policy) use ($execute): void {
        $result = app(RetentionEnforcer::class)->apply($policy, $execute, (int) $this->option('limit'));
        $this->line(json_encode(['policy_id' => $policy->id, ...$result], JSON_THROW_ON_ERROR));
    });
})->purpose('Dry-run or execute configured private artifact retention');

Schedule::command('retention:enforce --execute')->daily()->withoutOverlapping();

Schedule::call(fn () => ChatGptOAuthTransaction::query()
    ->where(fn ($query) => $query->whereNotNull('consumed_at')->orWhere('expires_at', '<', now()))
    ->where('updated_at', '<', now()->subDay())
    ->delete())
    ->name('chatgpt-oauth-transactions-prune')
    ->hourly()
    ->withoutOverlapping();
