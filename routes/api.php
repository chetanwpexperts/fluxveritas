<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WebhookReceiverController;
Route::post('/fluxconnect/webhooks/{publicId}',[WebhookReceiverController::class,'receive'])->whereUuid('publicId')->middleware('throttle:60,1')->name('webhooks.receive');
