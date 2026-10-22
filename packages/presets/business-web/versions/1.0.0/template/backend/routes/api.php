<?php

use App\Http\Controllers\Api\V1\AssetController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.')->middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('/user', fn (Request $request) => response()->json(['data' => ['user' => $request->user()]]));
    Route::apiResource('assets', AssetController::class)->only(['index', 'store', 'show', 'update']);
});
