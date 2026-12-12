<?php

namespace Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StripeHotelCheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('hotels_bookings', function (Blueprint $table): void {
            $table->increments('booking_id');
            $table->string('booking_ref_no')->unique();
            $table->string('user_id');
            $table->string('supplier');
            $table->string('payment_status');
            $table->string('booking_status');
            $table->string('price_markup');
            $table->string('currency_markup');
            $table->text('booking_data');
            $table->string('hotel_name')->nullable();
            $table->string('email')->nullable();
        });

        DB::table('hotels_bookings')->insert([
            'booking_ref_no' => 'HOTEL-123',
            'user_id' => 'customer-1',
            'supplier' => 'hotelbeds',
            'payment_status' => 'unpaid',
            'booking_status' => 'pending',
            'price_markup' => '198.00',
            'currency_markup' => 'EUR',
            'booking_data' => json_encode(['source' => 'external_hotel_supplier']),
            'hotel_name' => 'Test Hotel',
            'email' => 'customer@example.com',
        ]);

        config(['services.stripe.secret' => 'sk_test_secret']);
        $this->actingAs(new GenericUser([
            'id' => 1,
            'user_id' => 'customer-1',
            'email' => 'customer@example.com',
        ]));
    }

    public function test_checkout_session_is_created_with_server_owned_amount_and_booking_reference(): void
    {
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_123',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
                'expires_at' => time() + 3600,
            ], 200),
        ]);

        $this->post('/bookings/hotels/HOTEL-123/pay/stripe')
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

        Http::assertSent(function ($request): bool {
            return str_ends_with($request->url(), '/v1/checkout/sessions')
                && $request['client_reference_id'] === 'HOTEL-123'
                && $request['metadata[booking_reference]'] === 'HOTEL-123'
                && (string) $request['line_items[0][price_data][unit_amount]'] === '19800'
                && $request['line_items[0][price_data][currency]'] === 'eur';
        });

        $saved = json_decode(DB::table('hotels_bookings')->value('booking_data'), true);
        $this->assertSame('cs_test_123', $saved['stripe_checkout_session_id']);
    }

    public function test_managed_inventory_cannot_use_external_hotelbeds_checkout(): void
    {
        DB::table('hotels_bookings')->where('booking_ref_no', 'HOTEL-123')->update([
            'supplier' => 'hotels',
            'booking_data' => json_encode(['source' => 'hotel_twc_managed_inventory', 'managed_inventory' => true]),
        ]);

        $this->post('/bookings/hotels/HOTEL-123/pay/stripe')->assertStatus(422);
    }

    public function test_customer_cannot_start_checkout_for_another_customers_booking(): void
    {
        DB::table('hotels_bookings')->where('booking_ref_no', 'HOTEL-123')->update([
            'user_id' => 'different-customer',
        ]);

        $this->post('/bookings/hotels/HOTEL-123/pay/stripe')->assertNotFound();
    }
}
