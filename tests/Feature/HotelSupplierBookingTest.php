<?php

namespace Tests\Feature;

use App\Contracts\HotelSupplier;
use App\Services\HotelSuppliers\HotelSupplierBookingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class HotelSupplierBookingTest extends TestCase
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

        config(['hotel_suppliers.providers.testhotel' => [
            'enabled' => true,
            'adapter' => FakeHotelBookingSupplier::class,
        ]]);
        FakeHotelBookingSupplier::$calls = [];
        FakeHotelBookingSupplier::$outcome = [
            'status' => 'confirmed',
            'pnr' => 'SUPPLIER-PNR-100',
            'raw_response' => ['status' => 'confirmed'],
        ];
        FakeHotelBookingSupplier::$throws = false;
    }

    public function test_verified_payment_submits_supplier_booking_once_and_records_transaction(): void
    {
        $reference = $this->booking();
        $service = app(HotelSupplierBookingService::class);

        $first = $service->confirmPayment($reference, $this->payment());
        $second = $service->confirmPayment($reference, $this->payment());

        $this->assertSame('paid', $first['payment_status']);
        $this->assertSame('confirmed', $first['booking_status']);
        $this->assertSame('confirmed', $first['supplier_booking_status']);
        $this->assertSame('SUPPLIER-PNR-100', $first['supplier_reference']);
        $this->assertSame($reference, $first['idempotency_key']);
        $this->assertSame($first, $second);
        $this->assertCount(1, FakeHotelBookingSupplier::$calls);
        $this->assertSame($reference, FakeHotelBookingSupplier::$calls[0]['key']);
        $this->assertDatabaseHas('hotels_bookings', [
            'booking_ref_no' => $reference,
            'payment_status' => 'paid',
            'booking_status' => 'confirmed',
            'transaction_id' => 'gateway-txn-100',
        ]);
        $this->assertDatabaseHas('transactions', ['trx_id' => 'gateway-txn-100']);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_payment_amount_and_currency_must_match_the_booking(): void
    {
        $reference = $this->booking();

        try {
            app(HotelSupplierBookingService::class)->confirmPayment($reference, $this->payment(['amount' => 199]));
            $this->fail('A mismatched payment must not be accepted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('does not match', $exception->getMessage());
        }

        $this->assertDatabaseHas('hotels_bookings', [
            'booking_ref_no' => $reference,
            'payment_status' => 'unpaid',
            'booking_status' => 'pending',
        ]);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertCount(0, FakeHotelBookingSupplier::$calls);
    }

    public function test_ambiguous_supplier_outcome_is_not_automatically_retried(): void
    {
        $reference = $this->booking();
        FakeHotelBookingSupplier::$throws = true;
        $service = app(HotelSupplierBookingService::class);

        $first = $service->confirmPayment($reference, $this->payment());
        $second = $service->confirmPayment($reference, $this->payment());

        $this->assertSame('unknown', $first['supplier_booking_status']);
        $this->assertSame('unknown', $second['supplier_booking_status']);
        $this->assertSame('paid', $second['payment_status']);
        $this->assertCount(1, FakeHotelBookingSupplier::$calls);

        $reconcileOnly = $service->retryFailedBooking($reference);
        $this->assertSame('unknown', $reconcileOnly['supplier_booking_status']);
        $this->assertCount(1, FakeHotelBookingSupplier::$calls);
    }

    public function test_definitive_supplier_failure_can_be_retried_with_the_same_idempotency_key(): void
    {
        $reference = $this->booking();
        FakeHotelBookingSupplier::$outcome = [
            'status' => 'failed',
            'error' => 'Provider rejected the booking',
            'raw_response' => ['status' => 'rejected'],
        ];
        $service = app(HotelSupplierBookingService::class);

        $failed = $service->confirmPayment($reference, $this->payment());
        FakeHotelBookingSupplier::$outcome = [
            'status' => 'confirmed',
            'pnr' => 'SUPPLIER-PNR-101',
            'raw_response' => ['status' => 'confirmed'],
        ];
        $retried = $service->retryFailedBooking($reference);

        $this->assertSame('failed', $failed['supplier_booking_status']);
        $this->assertSame('pending', $failed['booking_status']);
        $this->assertSame('confirmed', $retried['supplier_booking_status']);
        $this->assertSame($reference, FakeHotelBookingSupplier::$calls[0]['key']);
        $this->assertSame($reference, FakeHotelBookingSupplier::$calls[1]['key']);
        $this->assertSame('paid', $retried['payment_status']);
        $this->assertSame('confirmed', $retried['booking_status']);
    }

    public function test_managed_hotel_booking_cannot_enter_external_supplier_flow(): void
    {
        $reference = $this->booking([
            'supplier' => 'hotels',
            'booking_data' => [
                'source' => 'hotel_twc_managed_inventory',
                'managed_inventory' => true,
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(HotelSupplierBookingService::class)->confirmPayment($reference, $this->payment());
    }

    public function test_unverified_payment_cannot_trigger_supplier_booking(): void
    {
        $reference = $this->booking();

        $this->expectException(InvalidArgumentException::class);
        app(HotelSupplierBookingService::class)->confirmPayment($reference, $this->payment(['verified' => false]));
    }

    private function booking(array $overrides = []): string
    {
        $reference = '20261212HOTEL100';
        DB::table('hotels_bookings')->insert([
            'booking_ref_no' => $reference,
            'supplier' => $overrides['supplier'] ?? 'testhotel',
            'payment_status' => 'unpaid',
            'booking_status' => 'pending',
            'price_markup' => '198.00',
            'currency_markup' => 'EUR',
            'user_id' => 'customer-100',
            'booking_data' => json_encode($overrides['booking_data'] ?? [
                'source' => 'external_hotel_supplier',
                'supplier' => 'testhotel',
                'supplier_booking_data' => ['offer_token' => 'native-offer-1'],
            ], JSON_THROW_ON_ERROR),
        ]);

        return $reference;
    }

    private function payment(array $overrides = []): array
    {
        return array_merge([
            'verified' => true,
            'transaction_id' => 'gateway-txn-100',
            'gateway' => 'test-gateway',
            'amount' => 198,
            'currency' => 'EUR',
        ], $overrides);
    }
}

class FakeHotelBookingSupplier implements HotelSupplier
{
    public static array $calls = [];
    public static array $outcome = [];
    public static bool $throws = false;

    public function details(array $criteria): array
    {
        return [];
    }

    public function book(array $bookingData, string $idempotencyKey): array
    {
        self::$calls[] = ['payload' => $bookingData, 'key' => $idempotencyKey];
        if (self::$throws) {
            throw new RuntimeException('Simulated provider timeout after request dispatch.');
        }

        return self::$outcome;
    }
}