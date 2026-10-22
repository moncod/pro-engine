<?php

use App\Http\Controllers\Settings\ChatGptConnectionController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::get('settings/chatgpt', [ChatGptConnectionController::class, 'edit'])->name('chatgpt.edit');
    Route::get('settings/chatgpt/connect', [ChatGptConnectionController::class, 'connect'])->name('chatgpt.connect');
    Route::get('settings/chatgpt/{connection}/reconnect', [ChatGptConnectionController::class, 'reconnect'])->name('chatgpt.reconnect');
    Route::post('settings/chatgpt/{connection}/models', [ChatGptConnectionController::class, 'models'])->name('chatgpt.models');
    Route::put('settings/chatgpt/{connection}', [ChatGptConnectionController::class, 'update'])->name('chatgpt.update');
    Route::delete('settings/chatgpt/{connection}', [ChatGptConnectionController::class, 'destroy'])->name('chatgpt.destroy');
});

Route::get('settings/chatgpt/callback', [ChatGptConnectionController::class, 'callback'])
    ->middleware('throttle:20,1')
    ->name('chatgpt.callback');

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
