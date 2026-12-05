<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AiSettingsController;
use App\Http\Controllers\PortalAuthController;
use App\Http\Middleware\RequireActiveOrganization;
use App\Models\Organization;

Route::get('/', fn () => view('landing.index'));
Route::middleware('guest')->group(function () {
    Route::view('/login','portal.auth',['register'=>false])->name('login');
    Route::view('/register','portal.auth',['register'=>true])->name('register');
    Route::post('/login',[PortalAuthController::class,'login'])->middleware('throttle:5,1');
    Route::post('/register',[PortalAuthController::class,'register'])->middleware('throttle:5,1');
});
Route::post('/logout',[PortalAuthController::class,'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth',RequireActiveOrganization::class])->group(function () {
    Route::get('/dashboard', fn () => view('portal.dashboard', [
        'organization'=>Organization::findOrFail(auth()->user()->organization_id),
    ]))->name('dashboard');
    Route::middleware('throttle:20,1')->prefix('settings/ai')->group(function () {
        Route::get('/', [AiSettingsController::class, 'index'])->name('ai.index');
        Route::post('/', [AiSettingsController::class, 'save'])->name('ai.save');
        Route::post('/{provider}/test', [AiSettingsController::class, 'test'])->name('ai.test');
        Route::delete('/{provider}', [AiSettingsController::class, 'remove'])->name('ai.remove');
    });
});
