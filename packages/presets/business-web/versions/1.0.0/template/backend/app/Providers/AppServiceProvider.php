<?php

namespace App\Providers;

use App\Domain\Assets\AssetScope;
use App\Models\Asset;
use App\Models\User;
use App\Policies\AssetPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)->by(
            (string) ($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));
        Gate::policy(Asset::class, AssetPolicy::class);
        Gate::define('viewPulse', fn (User $user): bool => $user->active && $user->can('operations.view'));
        Route::bind('asset', function (string $id): Asset {
            $user = request()->user();
            abort_unless($user !== null, 404);

            return app(AssetScope::class)->visibleTo($user)->findOrFail($id);
        });
    }
}
