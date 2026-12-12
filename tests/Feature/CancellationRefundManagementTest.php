<?php

namespace Tests\Feature;

use App\Services\BookingCancellationService;
use App\Services\StripeRefundService;
use App\Services\BookingLifecycleNotifier;
use App\Notifications\BookingLifecycleNotification;
use App\Repositories\LegacyBookingRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CancellationRefundManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['flights_bookings', 'hotels_bookings', 'tours_bookings', 'cars_bookings'] as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->increments('booking_id');
                $blueprint->string('booking_ref_no')->unique();
                $blueprint->string('user_id');
                $blueprint->string('email')->nullable();
                $blueprint->string('supplier')->nullable();
                $blueprint->string('booking_status')->default('confirmed');
                $blueprint->string('payment_status')->default('paid');
                $blueprint->string('payment_gateway')->nullable();
                $blueprint->string('transaction_id')->nullable();
                $blueprint->string('price_markup')->nullable();
                $blueprint->string('currency_markup')->nullable();
                $blueprint->text('booking_data')->nullable();
            });
        }

        Schema::create('booking_audit_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('module', 20);
            $table->string('booking_reference', 64);
            $table->string('event', 80);
            $table->string('actor_type', 20)->default('system');
            $table->string('actor_id', 64)->nullable();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->string('summary', 255);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        config(['services.stripe.secret' => 'sk_test_cancellation']);
        $this->insertBooking('flights_bookings', 'FL-CANCEL-100', 'customer-1', [
            'supplier_booking_status' => 'confirmed',
            'supplier_booking_data' => ['provider_reference' => 'EXT-100'],
        ]);
    }

    public function test_customer_cancellation_is_only_a_request_until_staff_verifies_supplier_outcome(): void
    {
        $service = app(BookingCancellationService::class);
        $requested = $service->request('flights', 'FL-CANCEL-100', 'customer-1', 'Travel plans have changed.');

        $this->assertSame('requested', $requested['cancellation_status']);
        $this->assertSame('confirmed', $requested['booking_status']);
        $this->assertSame('paid', $requested['payment_status']);

        $resolved = $service->resolve('flights', 'FL-CANCEL-100', 'confirmed', 'SUP-CXL-100', 'Supplier portal confirms cancellation.');
        $this->assertSame('confirmed', $resolved['cancellation_status']);
        $this->assertSame('cancelled', $resolved['booking_status']);
        $this->assertSame('eligible', $resolved['refund_status']);

        $this->assertDatabaseHas('booking_audit_events', [
            'event' => 'cancellation.requested',
            'booking_reference' => 'FL-CANCEL-100',
        ]);
        $this->assertDatabaseHas('booking_audit_events', [
            'event' => 'cancellation.confirmed',
            'booking_reference' => 'FL-CANCEL-100',
        ]);
    }

    public function test_customer_cannot_request_cancellation_for_another_users_booking(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(BookingCancellationService::class)->request('flights', 'FL-CANCEL-100', 'different-customer', 'Travel plans have changed.');
    }

    public function test_refund_is_rejected_until_cancellation_is_confirmed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(StripeRefundService::class)->requestFullRefund('flights', 'FL-CANCEL-100');
    }

    public function test_managed_hotel_inventory_is_not_sent_through_new_cancellation_flow(): void
    {
        $this->insertBooking('hotels_bookings', 'HT-MANAGED-CXL', 'customer-1', [
            'managed_inventory' => true,
            'source' => 'hotel_twc_managed_inventory',
        ], 'hotels');

        $this->expectException(\InvalidArgumentException::class);
        app(BookingCancellationService::class)->request('hotels', 'HT-MANAGED-CXL', 'customer-1', 'Need to cancel this stay.');
    }

    public function test_missing_stripe_credentials_do_not_consume_refund_eligibility(): void
    {
        app(BookingCancellationService::class)->request('flights', 'FL-CANCEL-100', 'customer-1', 'Travel plans have changed.');
        app(BookingCancellationService::class)->resolve('flights', 'FL-CANCEL-100', 'confirmed', 'SUP-CXL-100', 'Supplier cancellation confirmed.');
        config(['services.stripe.secret' => null]);

        $this->expectException(\InvalidArgumentException::class);
        app(StripeRefundService::class)->requestFullRefund('flights', 'FL-CANCEL-100');
    }

    public function test_full_stripe_refund_is_requested_only_after_confirmed_cancellation_and_marks_refunded_on_success(): void
    {
        app(BookingCancellationService::class)->request('flights', 'FL-CANCEL-100', 'customer-1', 'Travel plans have changed.');
        app(BookingCancellationService::class)->resolve('flights', 'FL-CANCEL-100', 'confirmed', 'SUP-CXL-100', 'Supplier cancellation confirmed.');

        Http::fake([
            'https://api.stripe.com/v1/refunds' => Http::response([
                'id' => 're_cancel_100',
                'status' => 'succeeded',
                'amount' => 20000,
                'currency' => 'usd',
                'payment_intent' => 'pi_FL-CANCEL-100',
            ], 200),
        ]);

        $result = app(StripeRefundService::class)->requestFullRefund('flights', 'FL-CANCEL-100');

        $this->assertSame('succeeded', $result['refund_status']);
        $this->assertSame('refunded', $result['payment_status']);
        $this->assertSame('re_cancel_100', $result['refund_reference']);
        $this->assertDatabaseHas('flights_bookings', [
            'booking_ref_no' => 'FL-CANCEL-100',
            'payment_status' => 'refunded',
            'booking_status' => 'cancelled',
        ]);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.stripe.com/v1/refunds'
            && $request['payment_intent'] === 'pi_FL-CANCEL-100'
            && $request['amount'] === 20000);
    }

    public function test_duplicate_refund_request_does_not_submit_a_second_refund(): void
    {
        app(BookingCancellationService::class)->request('flights', 'FL-CANCEL-100', 'customer-1', 'Travel plans have changed.');
        app(BookingCancellationService::class)->resolve('flights', 'FL-CANCEL-100', 'confirmed', 'SUP-CXL-100', 'Supplier cancellation confirmed.');

        Http::fake(['https://api.stripe.com/v1/refunds' => Http::response(['id' => 're_cancel_100', 'status' => 'succeeded', 'amount' => 20000, 'currency' => 'usd', 'payment_intent' => 'pi_FL-CANCEL-100'], 200)]);

        app(StripeRefundService::class)->requestFullRefund('flights', 'FL-CANCEL-100');
        $again = app(StripeRefundService::class)->requestFullRefund('flights', 'FL-CANCEL-100');

        $this->assertSame('succeeded', $again['refund_status']);
        Http::assertSentCount(1);
    }

    public function test_pending_refund_is_not_submitted_again_while_gateway_confirmation_is_outstanding(): void
    {
        app(BookingCancellationService::class)->request('flights', 'FL-CANCEL-100', 'customer-1', 'Travel plans have changed.');
        app(BookingCancellationService::class)->resolve('flights', 'FL-CANCEL-100', 'confirmed', 'SUP-CXL-100', 'Supplier cancellation confirmed.');
        Http::fake(['https://api.stripe.com/v1/refunds' => Http::response(['id' => 're_pending_100', 'status' => 'pending', 'amount' => 20000, 'currency' => 'usd', 'payment_intent' => 'pi_FL-CANCEL-100'], 200)]);

        app(StripeRefundService::class)->requestFullRefund('flights', 'FL-CANCEL-100');
        $again = app(StripeRefundService::class)->requestFullRefund('flights', 'FL-CANCEL-100');

        $this->assertSame('processing', $again['refund_status']);
        $this->assertSame('paid', $again['payment_status']);
        Http::assertSentCount(1);
    }

    public function test_verified_stripe_refund_webhook_updates_processing_refund_to_refunded(): void
    {
        app(BookingCancellationService::class)->request('flights', 'FL-CANCEL-100', 'customer-1', 'Travel plans have changed.');
        app(BookingCancellationService::class)->resolve('flights', 'FL-CANCEL-100', 'confirmed', 'SUP-CXL-100', 'Supplier cancellation confirmed.');
        DB::table('flights_bookings')->where('booking_ref_no', 'FL-CANCEL-100')->update([
            'booking_data' => json_encode([
                'supplier_booking_status' => 'confirmed',
                'cancellation_status' => 'confirmed',
                'refund_status' => 'processing',
                'stripe_refund_id' => 're_cancel_100',
            ]),
        ]);

        config(['services.stripe.webhook_secret' => 'whsec_refund_test']);
        $body = json_encode([
            'id' => 'evt_refund_100',
            'type' => 'refund.updated',
            'data' => ['object' => [
                'id' => 're_cancel_100',
                'status' => 'succeeded',
                'amount' => 20000,
                'currency' => 'usd',
                'payment_intent' => 'pi_FL-CANCEL-100',
                'metadata' => ['booking_reference' => 'FL-CANCEL-100', 'module' => 'flights'],
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_refund_test');

        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $body)->assertOk();

        $this->assertDatabaseHas('flights_bookings', [
            'booking_ref_no' => 'FL-CANCEL-100',
            'payment_status' => 'refunded',
        ]);
    }

    public function test_partial_or_wrong_currency_refund_webhook_cannot_mark_full_booking_refunded(): void
    {
        app(BookingCancellationService::class)->request('flights', 'FL-CANCEL-100', 'customer-1', 'Travel plans have changed.');
        app(BookingCancellationService::class)->resolve('flights', 'FL-CANCEL-100', 'confirmed', 'SUP-CXL-100', 'Supplier cancellation confirmed.');
        DB::table('flights_bookings')->where('booking_ref_no', 'FL-CANCEL-100')->update([
            'booking_data' => json_encode([
                'cancellation_status' => 'confirmed',
                'refund_status' => 'processing',
                'stripe_refund_id' => 're_partial_100',
            ]),
        ]);

        $accepted = app(StripeRefundService::class)->applyVerifiedRefundEvent([
            'id' => 're_partial_100',
            'status' => 'succeeded',
            'amount' => 10000,
            'currency' => 'usd',
            'payment_intent' => 'pi_FL-CANCEL-100',
            'metadata' => ['booking_reference' => 'FL-CANCEL-100', 'module' => 'flights'],
        ]);

        $this->assertFalse($accepted);
        $this->assertDatabaseHas('flights_bookings', [
            'booking_ref_no' => 'FL-CANCEL-100',
            'payment_status' => 'paid',
        ]);
    }

    public function test_ugx_full_refund_uses_stripe_two_decimal_minor_units(): void
    {
        DB::table('flights_bookings')->where('booking_ref_no', 'FL-CANCEL-100')->update([
            'currency_markup' => 'UGX',
            'price_markup' => '20000',
            'booking_data' => json_encode([
                'cancellation_status' => 'confirmed',
                'refund_status' => 'eligible',
            ]),
        ]);
        Http::fake(['https://api.stripe.com/v1/refunds' => Http::response([
            'id' => 're_ugx_100',
            'status' => 'succeeded',
            'amount' => 2000000,
            'currency' => 'ugx',
            'payment_intent' => 'pi_FL-CANCEL-100',
        ], 200)]);

        app(StripeRefundService::class)->requestFullRefund('flights', 'FL-CANCEL-100');

        Http::assertSent(fn ($request) => $request->url() === 'https://api.stripe.com/v1/refunds'
            && $request['amount'] === 2000000
            && $request['amount'] === 2000000);
    }

    public function test_admin_booking_filters_include_cancellation_and_refund_states(): void
    {
        DB::table('flights_bookings')->where('booking_ref_no', 'FL-CANCEL-100')->update([
            'booking_data' => json_encode([
                'supplier_booking_status' => 'confirmed',
                'cancellation_status' => 'confirmed',
                'refund_status' => 'processing',
            ]),
        ]);

        $matches = app(LegacyBookingRepository::class)->forAdmin([
            'cancellation_status' => 'confirmed',
            'refund_status' => 'processing',
        ]);

        $this->assertCount(1, $matches);
        $this->assertSame('FL-CANCEL-100', $matches->first()->booking_ref_no);
    }

    public function test_lifecycle_notifier_sends_booking_status_email_when_booking_email_exists(): void
    {
        Notification::fake();
        DB::table('flights_bookings')->where('booking_ref_no', 'FL-CANCEL-100')->update([
            'email' => 'traveller@example.com',
        ]);

        app(BookingLifecycleNotifier::class)->send(
            'flights',
            'FL-CANCEL-100',
            'Cancellation update',
            'Your cancellation request is being reviewed.'
        );

        Notification::assertSentOnDemand(
            BookingLifecycleNotification::class,
            fn ($notification, $channels, $notifiable) => in_array('mail', $channels, true)
                && ($notifiable->routes['mail'] ?? null) === 'traveller@example.com'
        );
    }

    public function test_verified_refund_webhook_notifies_customer_only_after_accepting_gateway_event(): void
    {
        Notification::fake();
        DB::table('flights_bookings')->where('booking_ref_no', 'FL-CANCEL-100')->update([
            'email' => 'traveller@example.com',
            'booking_data' => json_encode([
                'supplier_booking_status' => 'confirmed',
                'cancellation_status' => 'confirmed',
                'refund_status' => 'processing',
                'stripe_refund_id' => 're_webhook_notice_100',
            ]),
        ]);

        config(['services.stripe.webhook_secret' => 'whsec_refund_test']);
        $body = json_encode([
            'id' => 'evt_refund_notice_100',
            'type' => 'refund.updated',
            'data' => ['object' => [
                'id' => 're_webhook_notice_100',
                'status' => 'succeeded',
                'amount' => 20000,
                'currency' => 'usd',
                'payment_intent' => 'pi_FL-CANCEL-100',
                'metadata' => ['booking_reference' => 'FL-CANCEL-100', 'module' => 'flights'],
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_refund_test');

        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $body)->assertOk();

        Notification::assertSentOnDemand(
            BookingLifecycleNotification::class,
            fn ($notification, $channels, $notifiable) => in_array('mail', $channels, true)
                && ($notifiable->routes['mail'] ?? null) === 'traveller@example.com'
        );
        $this->assertDatabaseHas('flights_bookings', [
            'booking_ref_no' => 'FL-CANCEL-100',
            'payment_status' => 'refunded',
        ]);
    }

    private function insertBooking(string $table, string $reference, string $userId, array $data, ?string $supplier = 'externalair'): void
    {
        DB::table($table)->insert([
            'booking_ref_no' => $reference,
            'user_id' => $userId,
            'supplier' => $supplier,
            'booking_status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_gateway' => 'stripe',
            'transaction_id' => 'pi_'.$reference,
            'price_markup' => '200.00',
            'currency_markup' => 'USD',
            'booking_data' => json_encode($data, JSON_THROW_ON_ERROR),
        ]);
    }
}
