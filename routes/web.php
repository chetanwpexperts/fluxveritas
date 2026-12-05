<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AiSettingsController;

Route::get('/', fn () => view('landing.index'));
Route::middleware(['auth', 'throttle:20,1'])->prefix('settings/ai')->group(function () {
    Route::get('/', [AiSettingsController::class, 'index'])->name('ai.index');
    Route::post('/', [AiSettingsController::class, 'save'])->name('ai.save');
    Route::post('/{provider}/test', [AiSettingsController::class, 'test'])->name('ai.test');
    Route::delete('/{provider}', [AiSettingsController::class, 'remove'])->name('ai.remove');
});
