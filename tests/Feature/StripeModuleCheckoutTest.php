<?php

namespace Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StripeModuleCheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['flights_bookings', 'tours_bookings', 'cars_bookings'] as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->increments('booking_id');
                $blueprint->string('booking_ref_no')->unique();
                $blueprint->string('user_id');
                $blueprint->string('payment_status');
                $blueprint->string('booking_status');
                $blueprint->string('price_markup');
                $blueprint->string('currency_markup');
                $blueprint->text('booking_data');
                $blueprint->text('user_data')->nullable();
                $blueprint->string('email')->nullable();
                $blueprint->string('tours_name')->nullable();
                $blueprint->string('cars_name')->nullable();
            });
        }

        config(['services.stripe.secret' => 'sk_test_secret']);
        $this->actingAs(new GenericUser([
            'id' => 1,
            'user_id' => 'customer-1',
            'email' => 'customer@example.com',
        ]));
    }

    public function test_stripe_checkout_uses_saved_booking_totals_for_all_three_modules(): void
    {
        $expected = [];
        foreach ([
            'flights' => 'FLIGHT-100',
            'tours' => 'TOUR-100',
            'cars' => 'CAR-100',
        ] as $module => $reference) {
            $table = $module.'_bookings';
            DB::table($table)->insert([
                'booking_ref_no' => $reference,
                'user_id' => 'customer-1',
                'payment_status' => 'unpaid',
                'booking_status' => 'pending',
                'price_markup' => '198.00',
                'currency_markup' => 'EUR',
                'booking_data' => json_encode([]),
                'user_data' => json_encode(['email' => 'customer@example.com']),
                'email' => 'customer@example.com',
                'tours_name' => $module === 'tours' ? 'Arusha Day Tour' : null,
                'cars_name' => $module === 'cars' ? 'Safari SUV' : null,
            ]);
            $expected[$module] = $reference;
        }

        Http::fake(fn () => Http::response([
            'id' => 'cs_test_'.$this->callsCount(),
            'url' => 'https://checkout.stripe.com/c/pay/test',
            'expires_at' => time() + 3600,
        ], 200));

        foreach ($expected as $module => $reference) {
            $this->post('/bookings/'.$module.'/'.$reference.'/pay/stripe')
                ->assertRedirect('https://checkout.stripe.com/c/pay/test');
        }

        $this->assertSame(3, Http::recorded()->count());
        foreach ($expected as $module => $reference) {
            $saved = json_decode(DB::table($module.'_bookings')->where('booking_ref_no', $reference)->value('booking_data'), true);
            $this->assertNotEmpty($saved['stripe_checkout_session_id']);
        }

        Http::assertSent(function ($request): bool {
            return str_ends_with($request->url(), '/v1/checkout/sessions')
                && $request['metadata[module]'] === 'flights'
                && $request['metadata[booking_reference]'] === 'FLIGHT-100'
                && (string) $request['line_items[0][price_data][unit_amount]'] === '19800';
        });
    }

    public function test_customer_cannot_pay_another_customers_module_booking(): void
    {
        DB::table('cars_bookings')->insert([
            'booking_ref_no' => 'CAR-OTHER',
            'user_id' => 'different-customer',
            'payment_status' => 'unpaid',
            'booking_status' => 'pending',
            'price_markup' => '198.00',
            'currency_markup' => 'EUR',
            'booking_data' => json_encode([]),
        ]);

        $this->post('/bookings/cars/CAR-OTHER/pay/stripe')->assertNotFound();
    }

    private function callsCount(): int
    {
        return 1;
    }
}
