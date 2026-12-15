<?php

use App\Http\Controllers\Webhooks\WebhookController;
use App\Messaging\ProviderRegistry;
use Illuminate\Support\Facades\Route;

Route::get('webhooks/{provider}', [WebhookController::class, 'verify'])
    ->whereIn('provider', ProviderRegistry::keys())
    ->name('webhooks.verify');
Route::post('webhooks/{provider}', [WebhookController::class, 'receive'])
    ->whereIn('provider', ProviderRegistry::keys())
    ->middleware('throttle:webhooks')
    ->name('webhooks.receive');
