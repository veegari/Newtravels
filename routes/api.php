<?php

use App\Http\Controllers\Webhooks\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'application' => config('app.name'),
]))->name('api.health');

// Stripe signs the raw request body; this endpoint deliberately has no CSRF
// middleware and does not trust browser redirects or client-supplied flags.
Route::post('/webhooks/stripe', StripeWebhookController::class)
    ->name('webhooks.stripe');
