<?php

namespace Tests\Feature;

use App\Contracts\HotelSupplier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StripePaidHotelSupplierFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('hotels_bookings', function (Blueprint $table): void {
            $table->increments('booking_id');
            $table->string('booking_ref_no')->unique();
            $table->string('supplier');
            $table->string('payment_status');
            $table->string('booking_status');
            $table->string('price_markup');
            $table->string('currency_markup');
            $table->string('user_id');
            $table->text('booking_data');
            $table->string('payment_gateway')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('pnr')->nullable();
            $table->text('booking_response')->nullable();
            $table->text('error_response')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone_e164')->nullable();
            $table->text('guest')->nullable();
        });
        Schema::create('transactions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('description')->nullable();
            $table->string('user_id')->nullable();
            $table->string('trx_id')->unique();
            $table->string('type')->nullable();
            $table->date('date')->nullable();
            $table->string('amount')->nullable();
            $table->string('payment_gateway')->nullable();
            $table->string('currency')->nullable();
        });

        DB::table('hotels_bookings')->insert([
            'booking_ref_no' => '20261212HOTEL100',
            'supplier' => 'flowhotel',
            'payment_status' => 'unpaid',
            'booking_status' => 'pending',
            'price_markup' => '198.00',
            'currency_markup' => 'EUR',
            'user_id' => 'customer-100',
            'booking_data' => json_encode([
                'source' => 'external_hotel_supplier',
                'supplier_booking_data' => ['native_rate_id' => 'rate-123'],
            ]),
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.com',
            'phone_e164' => '+255700000000',
            'guest' => json_encode([
                ['first_name' => 'Jane', 'last_name' => 'Doe'],
                ['first_name' => 'John', 'last_name' => 'Doe'],
            ]),
        ]);

        config([
            'services.stripe.webhook_secret' => 'whsec_flow_secret',
            'services.stripe.webhook_tolerance' => 300,
            'hotel_suppliers.providers.flowhotel' => [
                'enabled' => true,
                'adapter' => FakeStripeFlowHotelSupplier::class,
            ],
        ]);
        FakeStripeFlowHotelSupplier::$calls = [];
    }

    public function test_paid_stripe_checkout_event_books_hotel_and_persists_confirmation(): void
    {
        $body = json_encode([
            'id' => 'evt_flow_123',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'object' => 'checkout.session',
                'mode' => 'payment',
                'id' => 'cs_flow_123',
                'client_reference_id' => '20261212HOTEL100',
                'payment_status' => 'paid',
                'amount_total' => 19800,
                'currency' => 'eur',
                'payment_intent' => 'pi_flow_123',
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_flow_secret');

        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $body)->assertOk()
            ->assertJsonPath('booking.payment_status', 'paid')
            ->assertJsonPath('booking.booking_status', 'confirmed')
            ->assertJsonPath('booking.supplier_booking_status', 'confirmed')
            ->assertJsonPath('booking.supplier_reference', 'HBX-FLOW-456');

        $this->assertDatabaseHas('hotels_bookings', [
            'booking_ref_no' => '20261212HOTEL100',
            'payment_status' => 'paid',
            'booking_status' => 'confirmed',
            'payment_gateway' => 'stripe',
            'transaction_id' => 'pi_flow_123',
            'pnr' => 'HBX-FLOW-456',
        ]);
        $this->assertDatabaseHas('transactions', [
            'trx_id' => 'pi_flow_123',
            'payment_gateway' => 'stripe',
            'amount' => '198',
            'currency' => 'EUR',
        ]);
        $this->assertCount(1, FakeStripeFlowHotelSupplier::$calls);
        $this->assertSame('20261212HOTEL100', FakeStripeFlowHotelSupplier::$calls[0]['key']);
        $this->assertSame('Jane', FakeStripeFlowHotelSupplier::$calls[0]['payload']['holder']['name']);
        $this->assertCount(2, FakeStripeFlowHotelSupplier::$calls[0]['payload']['guests']);
    }
}

class FakeStripeFlowHotelSupplier implements HotelSupplier
{
    public static array $calls = [];

    public function details(array $criteria): array
    {
        return [];
    }

    public function book(array $bookingData, string $idempotencyKey): array
    {
        self::$calls[] = ['payload' => $bookingData, 'key' => $idempotencyKey];

        return [
            'status' => 'confirmed',
            'pnr' => 'HBX-FLOW-456',
            'raw_response' => ['booking' => ['reference' => 'HBX-FLOW-456', 'status' => 'CONFIRMED']],
        ];
    }
}
