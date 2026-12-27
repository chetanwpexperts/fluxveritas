<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WebhookReceiverController;
Route::get('/fluxconnect/webhooks/{publicId}',[WebhookReceiverController::class,'handshake'])->whereUuid('publicId')->middleware('throttle:20,1,webhook-handshake:')->name('webhooks.handshake');
Route::post('/fluxconnect/webhooks/{publicId}',[WebhookReceiverController::class,'receive'])->whereUuid('publicId')->middleware('throttle:60,1')->name('webhooks.receive');
