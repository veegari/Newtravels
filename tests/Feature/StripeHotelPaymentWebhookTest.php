<?php

namespace Tests\Feature;

use App\Services\HotelSuppliers\HotelSupplierBookingService;
use App\Services\ModuleSuppliers\ModuleSupplierBookingService;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class StripeHotelPaymentWebhookTest extends TestCase
{
    public function test_valid_paid_checkout_webhook_confirms_hotel_payment(): void
    {
        config([
            'services.stripe.webhook_secret' => 'whsec_test_secret',
            'services.stripe.webhook_tolerance' => 300,
        ]);

        $service = Mockery::mock(HotelSupplierBookingService::class);
        $service->shouldReceive('confirmPayment')
            ->once()
            ->with('BOOKING-123', Mockery::on(fn (array $payment): bool =>
                $payment['verified'] === true
                && $payment['gateway'] === 'stripe'
                && $payment['transaction_id'] === 'pi_123'
                && $payment['amount'] === 198.0
                && $payment['currency'] === 'EUR'
            ))
            ->andReturn(['payment_status' => 'paid', 'supplier_booking_status' => 'confirmed']);
        $this->app->instance(HotelSupplierBookingService::class, $service);

        $body = json_encode([
            'id' => 'evt_123',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'object' => 'checkout.session',
                'mode' => 'payment',
                'id' => 'cs_123',
                'client_reference_id' => 'BOOKING-123',
                'payment_status' => 'paid',
                'amount_total' => 19800,
                'currency' => 'eur',
                'payment_intent' => 'pi_123',
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test_secret');

        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $body)->assertOk()
            ->assertJsonPath('booking.supplier_booking_status', 'confirmed');
    }

    public function test_valid_paid_checkout_webhook_dispatches_flight_to_module_booking_service(): void
    {
        config([
            'services.stripe.webhook_secret' => 'whsec_test_secret',
            'services.stripe.webhook_tolerance' => 300,
        ]);

        $hotelService = Mockery::mock(HotelSupplierBookingService::class);
        $hotelService->shouldNotReceive('confirmPayment');
        $this->app->instance(HotelSupplierBookingService::class, $hotelService);

        $moduleService = Mockery::mock(ModuleSupplierBookingService::class);
        $moduleService->shouldReceive('confirmPayment')
            ->once()
            ->with('flights', 'FLIGHT-123', Mockery::on(fn (array $payment): bool =>
                $payment['verified'] === true
                && $payment['gateway'] === 'stripe'
                && $payment['transaction_id'] === 'pi_flight_123'
                && $payment['amount'] === 198.0
                && $payment['currency'] === 'EUR'
            ))
            ->andReturn(['module' => 'flights', 'payment_status' => 'paid', 'supplier_booking_status' => 'confirmed']);
        $this->app->instance(ModuleSupplierBookingService::class, $moduleService);

        $body = json_encode([
            'id' => 'evt_flight_123',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'object' => 'checkout.session',
                'mode' => 'payment',
                'id' => 'cs_flight_123',
                'client_reference_id' => 'FLIGHT-123',
                'metadata' => ['booking_reference' => 'FLIGHT-123', 'module' => 'flights'],
                'payment_status' => 'paid',
                'amount_total' => 19800,
                'currency' => 'eur',
                'payment_intent' => 'pi_flight_123',
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test_secret');

        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $body)->assertOk()
            ->assertJsonPath('booking.module', 'flights')
            ->assertJsonPath('booking.supplier_booking_status', 'confirmed');
    }

    public function test_paid_checkout_without_payment_intent_is_rejected(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test_secret']);
        $service = Mockery::mock(HotelSupplierBookingService::class);
        $service->shouldNotReceive('confirmPayment');
        $this->app->instance(HotelSupplierBookingService::class, $service);

        $body = json_encode([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'object' => 'checkout.session',
                'mode' => 'payment',
                'id' => 'cs_no_intent',
                'client_reference_id' => 'BOOKING-NO-PI',
                'payment_status' => 'paid',
                'amount_total' => 19800,
                'currency' => 'eur',
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test_secret');

        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $body)->assertUnprocessable();
    }

    public function test_invalid_signature_never_calls_booking_service(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test_secret']);

        $service = Mockery::mock(HotelSupplierBookingService::class);
        $service->shouldNotReceive('confirmPayment');
        $this->app->instance(HotelSupplierBookingService::class, $service);

        $body = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => []]]);
        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=invalid',
        ], $body)->assertBadRequest();
    }

    public function test_unpaid_checkout_session_does_not_trigger_supplier_booking(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test_secret']);

        $service = Mockery::mock(HotelSupplierBookingService::class);
        $service->shouldNotReceive('confirmPayment');
        $this->app->instance(HotelSupplierBookingService::class, $service);

        $body = json_encode([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'object' => 'checkout.session',
                'mode' => 'payment',
                'payment_status' => 'unpaid',
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test_secret');

        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $body)->assertOk()->assertJsonPath('ignored', true);
    }
}
