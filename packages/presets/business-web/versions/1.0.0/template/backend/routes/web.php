<?php

use App\Http\Controllers\Web\AssetController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\MfaController;
use App\Http\Middleware\EnsurePrivilegedMfa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login');
    Route::get('/mfa/challenge', [MfaController::class, 'challenge'])->name('mfa.challenge');
    Route::post('/mfa/challenge', [MfaController::class, 'verify'])->middleware('throttle:login');
});
Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/mfa/setup', [MfaController::class, 'setup'])->name('mfa.setup');
    Route::post('/mfa/setup', [MfaController::class, 'confirm'])->middleware('throttle:login')->name('mfa.confirm');
    Route::get('/mfa/recovery-codes', [MfaController::class, 'recoveryCodes'])->name('mfa.recovery-codes');
    Route::middleware(EnsurePrivilegedMfa::class)->group(function (): void {
        Route::redirect('/', '/assets');
        Route::resource('assets', AssetController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    });
});
Route::post('/locale', function (Request $request): RedirectResponse {
    $data = $request->validate(['locale' => ['required', 'in:en,km']]);
    $request->session()->put('locale', $data['locale']);

    return back();
})->name('locale.update');
