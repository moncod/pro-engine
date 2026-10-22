<?php

namespace App\Providers;

use App\Domain\Ai\AiExtractionProvider;
use App\Domain\Ai\DeterministicMockExtractionProvider;
use App\Domain\Ai\OpenAiExtractionProvider;
use App\Domain\Generation\BuildWorkerClient;
use App\Domain\Generation\CodexAppServerCodingAgentProvider;
use App\Domain\Generation\CodingAgentProvider;
use App\Domain\Generation\CodingSandbox;
use App\Domain\Generation\DeterministicMockCodingAgentProvider;
use App\Domain\Generation\OpenAiCodingAgentProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AiExtractionProvider::class, fn () => match (config('services.ai_extraction.provider')) {
            'openai' => $this->app->make(OpenAiExtractionProvider::class),
            'deterministic-mock' => new DeterministicMockExtractionProvider,
            default => throw new \RuntimeException('Unsupported AI extraction provider.'),
        });
        $this->app->bind(CodingAgentProvider::class, fn () => match (config('services.coding_agent.provider')) {
            'codex-app-server' => $this->app->make(CodexAppServerCodingAgentProvider::class),
            'openai' => $this->app->make(OpenAiCodingAgentProvider::class),
            'deterministic-mock' => new DeterministicMockCodingAgentProvider,
            default => throw new \RuntimeException('Unsupported coding agent provider.'),
        });
        $this->app->bind(CodingSandbox::class, BuildWorkerClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
