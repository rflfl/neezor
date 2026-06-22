<?php

use App\Http\Controllers\Webhooks\AsaasWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/asaas', [AsaasWebhookController::class, 'handle'])
    ->middleware(['throttle:600,1', 'asaas.webhook'])
    ->name('webhooks.asaas');
