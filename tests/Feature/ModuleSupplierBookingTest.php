<?php

namespace Tests\Feature;

use App\Contracts\ModuleBookingSupplier;
use App\Services\ModuleSuppliers\ModuleSupplierBookingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class ModuleSupplierBookingTest extends TestCase
{
    private const TABLES = [
        'flights' => 'flights_bookings',
        'tours' => 'tours_bookings',
        'cars' => 'cars_bookings',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::TABLES as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->increments('booking_id');
                $blueprint->string('booking_ref_no')->unique();
                $blueprint->string('supplier');
                $blueprint->string('payment_status');
                $blueprint->string('booking_status');
                $blueprint->string('price_markup');
                $blueprint->string('currency_markup');
                $blueprint->string('user_id');
                $blueprint->text('booking_data');
                $blueprint->text('user_data')->nullable();
                $blueprint->text('guest')->nullable();
                $blueprint->string('first_name')->nullable();
                $blueprint->string('last_name')->nullable();
                $blueprint->string('email')->nullable();
                $blueprint->string('phone_e164')->nullable();
                $blueprint->string('pnr')->nullable();
                $blueprint->string('payment_gateway')->nullable();
                $blueprint->string('transaction_id')->nullable();
                $blueprint->date('payment_date')->nullable();
                $blueprint->text('booking_response')->nullable();
                $blueprint->text('error_response')->nullable();
            });
        }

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

        FakeModuleBookingSupplier::$calls = [];
        FakeModuleBookingSupplier::$throws = false;
        FakeModuleBookingSupplier::$outcome = [
            'status' => 'confirmed',
            'pnr' => 'MODULE-PNR-100',
            'raw_response' => ['status' => 'confirmed'],
        ];

        config([
            'flight_suppliers.providers.externalair' => ['enabled' => true, 'adapter' => FakeModuleBookingSupplier::class],
            'tour_suppliers.providers.externaltour' => ['enabled' => true, 'adapter' => FakeModuleBookingSupplier::class],
            'car_suppliers.providers.externalcar' => ['enabled' => true, 'adapter' => FakeModuleBookingSupplier::class],
        ]);
    }

    public function test_manual_flight_tour_and_car_inventory_confirm_locally_after_verified_payment(): void
    {
        foreach (self::TABLES as $module => $table) {
            $reference = $this->booking($module, $module, 'legacy_manual_'.$module);
            $result = app(ModuleSupplierBookingService::class)->confirmPayment($module, $reference, $this->payment('txn-'.$module));

            $this->assertSame('paid', $result['payment_status']);
            $this->assertSame('confirmed', $result['booking_status']);
            $this->assertSame('not_required', $result['supplier_booking_status']);
            $this->assertDatabaseHas($table, [
                'booking_ref_no' => $reference,
                'payment_status' => 'paid',
                'booking_status' => 'confirmed',
            ]);
        }

        $this->assertDatabaseCount('transactions', 3);
        $this->assertCount(0, FakeModuleBookingSupplier::$calls);
    }

    public function test_external_flight_supplier_is_called_once_with_stable_booking_reference(): void
    {
        $reference = $this->booking('flights', 'externalair', 'external_flight_offer');
        $service = app(ModuleSupplierBookingService::class);

        $first = $service->confirmPayment('flights', $reference, $this->payment('flight-txn'));
        $second = $service->confirmPayment('flights', $reference, $this->payment('flight-txn'));

        $this->assertSame('confirmed', $first['supplier_booking_status']);
        $this->assertSame('MODULE-PNR-100', $first['supplier_reference']);
        $this->assertSame($reference, $first['idempotency_key']);
        $this->assertSame($first, $second);
        $this->assertCount(1, FakeModuleBookingSupplier::$calls);
        $this->assertSame($reference, FakeModuleBookingSupplier::$calls[0]['key']);
        $this->assertSame('traveller-payload', FakeModuleBookingSupplier::$calls[0]['payload']['offer']);
        $this->assertSame('traveller@example.com', FakeModuleBookingSupplier::$calls[0]['payload']['_platform']['contact']['email']);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_external_tour_and_car_adapters_use_the_same_confirmation_contract(): void
    {
        foreach ([
            ['tours', 'externaltour', 'external_tour_offer'],
            ['cars', 'externalcar', 'external_car_offer'],
        ] as [$module, $supplier, $source]) {
            $reference = $this->booking($module, $supplier, $source);
            $result = app(ModuleSupplierBookingService::class)->confirmPayment(
                $module,
                $reference,
                $this->payment('txn-'.$module),
            );

            $this->assertSame('confirmed', $result['supplier_booking_status']);
            $this->assertSame($reference, $result['idempotency_key']);
        }

        $this->assertCount(2, FakeModuleBookingSupplier::$calls);
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_unknown_supplier_outcome_is_not_retried_automatically(): void
    {
        $reference = $this->booking('flights', 'externalair', 'external_flight_offer');
        FakeModuleBookingSupplier::$throws = true;
        $service = app(ModuleSupplierBookingService::class);

        $first = $service->confirmPayment('flights', $reference, $this->payment('unknown-txn'));
        $duplicate = $service->confirmPayment('flights', $reference, $this->payment('unknown-txn'));
        $retry = $service->retryFailedBooking('flights', $reference);

        $this->assertSame('unknown', $first['supplier_booking_status']);
        $this->assertSame('unknown', $duplicate['supplier_booking_status']);
        $this->assertSame('unknown', $retry['supplier_booking_status']);
        $this->assertCount(1, FakeModuleBookingSupplier::$calls);
    }

    public function test_definitive_supplier_rejection_can_be_retried_with_same_reference(): void
    {
        $reference = $this->booking('cars', 'externalcar', 'external_car_offer');
        FakeModuleBookingSupplier::$outcome = ['status' => 'failed', 'error' => 'Rejected', 'raw_response' => ['status' => 'rejected']];
        $service = app(ModuleSupplierBookingService::class);

        $failed = $service->confirmPayment('cars', $reference, $this->payment('retry-txn'));
        FakeModuleBookingSupplier::$outcome = ['status' => 'confirmed', 'pnr' => 'CAR-PNR-2', 'raw_response' => ['status' => 'confirmed']];
        $retried = $service->retryFailedBooking('cars', $reference);

        $this->assertSame('failed', $failed['supplier_booking_status']);
        $this->assertSame('pending', $failed['booking_status']);
        $this->assertSame('confirmed', $retried['supplier_booking_status']);
        $this->assertSame($reference, FakeModuleBookingSupplier::$calls[0]['key']);
        $this->assertSame($reference, FakeModuleBookingSupplier::$calls[1]['key']);
        $this->assertSame('paid', $retried['payment_status']);
    }

    public function test_unverified_or_mismatched_payment_never_reaches_supplier(): void
    {
        $reference = $this->booking('flights', 'externalair', 'external_flight_offer');
        $service = app(ModuleSupplierBookingService::class);

        try {
            $service->confirmPayment('flights', $reference, $this->payment('bad-unverified', ['verified' => false]));
            $this->fail('Unverified payment must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('verified', $exception->getMessage());
        }

        try {
            $service->confirmPayment('flights', $reference, $this->payment('bad-amount', ['amount' => 199]));
            $this->fail('Mismatched payment must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('does not match', $exception->getMessage());
        }

        $this->assertCount(0, FakeModuleBookingSupplier::$calls);
        $this->assertDatabaseHas('flights_bookings', ['booking_ref_no' => $reference, 'payment_status' => 'unpaid']);
        $this->assertDatabaseCount('transactions', 0);
    }

    private function booking(string $module, string $supplier, string $source): string
    {
        $reference = strtoupper(substr($module, 0, 3)).'-'.strtoupper(substr($source, 0, 5)).'-'.count(FakeModuleBookingSupplier::$calls).'-'.random_int(100, 999);
        $table = self::TABLES[$module];

        DB::table($table)->insert([
            'booking_ref_no' => $reference,
            'supplier' => $supplier,
            'payment_status' => 'unpaid',
            'booking_status' => 'pending',
            'price_markup' => '198.00',
            'currency_markup' => 'EUR',
            'user_id' => 'customer-100',
            'booking_data' => json_encode([
                'source' => $source,
                'supplier_booking_data' => ['offer' => 'traveller-payload'],
            ], JSON_THROW_ON_ERROR),
            'user_data' => json_encode(['email' => 'traveller@example.com']),
            'guest' => json_encode([['first_name' => 'Jane', 'last_name' => 'Doe']]),
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'traveller@example.com',
            'phone_e164' => '+255700000000',
        ]);

        return $reference;
    }

    private function payment(string $transaction, array $overrides = []): array
    {
        return array_merge([
            'verified' => true,
            'transaction_id' => $transaction,
            'gateway' => 'stripe',
            'amount' => 198,
            'currency' => 'EUR',
        ], $overrides);
    }
}

class FakeModuleBookingSupplier implements ModuleBookingSupplier
{
    public static array $calls = [];
    public static array $outcome = [];
    public static bool $throws = false;

    public function book(array $bookingData, string $idempotencyKey): array
    {
        self::$calls[] = ['payload' => $bookingData, 'key' => $idempotencyKey];
        if (self::$throws) {
            throw new RuntimeException('Simulated supplier timeout after dispatch.');
        }
        return self::$outcome;
    }
}
