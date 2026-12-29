<?php

use App\Http\Controllers\Webhooks\StripeWebhookController;
use App\Http\Controllers\Webhooks\SnippeWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'application' => config('app.name'),
]))->name('api.health');

// Stripe signs the raw request body; this endpoint deliberately has no CSRF
// middleware and does not trust browser redirects or client-supplied flags.
Route::post('/webhooks/stripe', StripeWebhookController::class)
    ->name('webhooks.stripe');


// Meta WhatsApp Cloud API webhook verification and signed notifications.
Route::get('/webhooks/whatsapp', [\App\Http\Controllers\Webhooks\WhatsAppWebhookController::class, 'verify'])
    ->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [\App\Http\Controllers\Webhooks\WhatsAppWebhookController::class, 'receive'])
    ->name('webhooks.whatsapp.receive');

 
// Snippe signs the raw JSON body with HMAC-SHA256; API routes are exempt from browser CSRF.
Route::post('/webhooks/snippe', SnippeWebhookController::class)->name('webhooks.snippe');
