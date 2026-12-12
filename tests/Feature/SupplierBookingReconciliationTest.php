<?php

namespace Tests\Feature;

use App\Contracts\ModuleBookingSupplier;
use App\Contracts\SupplierBookingStatusChecker;
use App\Services\SupplierBookingReconciliationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class SupplierBookingReconciliationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['flights_bookings', 'hotels_bookings', 'tours_bookings', 'cars_bookings'] as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->increments('booking_id');
                $blueprint->string('booking_ref_no')->unique();
                $blueprint->string('supplier');
                $blueprint->string('payment_status');
                $blueprint->string('booking_status');
                $blueprint->string('user_id');
                $blueprint->text('booking_data');
                $blueprint->string('pnr')->nullable();
                $blueprint->text('booking_response')->nullable();
                $blueprint->text('error_response')->nullable();
            });
        }

        FakeReconciliationSupplier::$lookups = [];
        FakeReconciliationSupplier::$bookings = [];
        FakeReconciliationSupplier::$outcome = [
            'status' => 'confirmed',
            'pnr' => 'RECON-PNR-77',
            'raw_response' => ['reservation' => 'confirmed'],
        ];

        config([
            'flight_suppliers.providers.externalair' => [
                'enabled' => true,
                'adapter' => FakeReconciliationSupplier::class,
            ],
        ]);
    }

    public function test_unknown_paid_booking_can_be_checked_without_resubmitting_it(): void
    {
        $this->booking('FL-RECON-1', 'flights_bookings', [
            'supplier_booking_status' => 'unknown',
            'supplier_booking_data' => ['offer_id' => 'offer-77'],
            'supplier_booking_attempt_key' => 'FL-RECON-1',
        ]);

        $service = app(SupplierBookingReconciliationService::class);
        $this->assertTrue($service->canReconcile('flights', 'FL-RECON-1'));

        $result = $service->reconcile('flights', 'FL-RECON-1');

        $this->assertSame('confirmed', $result['supplier_booking_status']);
        $this->assertSame('RECON-PNR-77', $result['supplier_reference']);
        $this->assertSame('paid', $result['payment_status']);
        $this->assertSame(1, count(FakeReconciliationSupplier::$lookups));
        $this->assertCount(0, FakeReconciliationSupplier::$bookings);
        $this->assertDatabaseHas('flights_bookings', [
            'booking_ref_no' => 'FL-RECON-1',
            'payment_status' => 'paid',
            'booking_status' => 'confirmed',
            'pnr' => 'RECON-PNR-77',
        ]);

        $stored = json_decode(DB::table('flights_bookings')->where('booking_ref_no', 'FL-RECON-1')->value('booking_data'), true);
        $this->assertSame(1, $stored['supplier_booking_reconciliation_count']);
        $this->assertArrayHasKey('supplier_booking_reconciled_at', $stored);
    }

    public function test_pending_supplier_lookup_keeps_booking_pending_and_does_not_change_payment(): void
    {
        $this->booking('FL-RECON-2', 'flights_bookings', [
            'supplier_booking_status' => 'pending',
            'supplier_booking_data' => ['offer_id' => 'offer-88'],
        ]);
        FakeReconciliationSupplier::$outcome = ['status' => 'pending', 'raw_response' => ['status' => 'processing']];

        $result = app(SupplierBookingReconciliationService::class)->reconcile('flights', 'FL-RECON-2');

        $this->assertSame('pending', $result['supplier_booking_status']);
        $this->assertSame('paid', $result['payment_status']);
        $this->assertSame('pending', $result['booking_status']);
        $this->assertCount(1, FakeReconciliationSupplier::$lookups);
        $this->assertCount(0, FakeReconciliationSupplier::$bookings);
    }

    public function test_adapter_without_lookup_capability_is_not_reconciled_or_resubmitted(): void
    {
        $this->booking('HT-RECON-1', 'hotels_bookings', [
            'supplier_booking_status' => 'unknown',
            'supplier_booking_data' => ['rate_key' => 'native-rate'],
        ], 'hotelbeds');
        config(['hotel_suppliers.providers.hotelbeds' => [
            'enabled' => true,
            'adapter' => \App\Services\HotelSuppliers\HotelbedsHotelSupplier::class,
        ]]);

        $service = app(SupplierBookingReconciliationService::class);
        $this->assertFalse($service->canReconcile('hotels', 'HT-RECON-1'));

        $this->expectException(LogicException::class);
        $service->reconcile('hotels', 'HT-RECON-1');
    }

    public function test_managed_hotel_inventory_is_excluded_from_external_reconciliation(): void
    {
        $this->booking('HT-MANAGED-1', 'hotels_bookings', [
            'supplier_booking_status' => 'pending',
            'managed_inventory' => true,
            'source' => 'hotel_twc_managed_inventory',
        ], 'hotels');

        $this->assertFalse(app(SupplierBookingReconciliationService::class)->canReconcile('hotels', 'HT-MANAGED-1'));
    }

    private function booking(string $reference, string $table, array $data, string $supplier = 'externalair'): void
    {
        DB::table($table)->insert([
            'booking_ref_no' => $reference,
            'supplier' => $supplier,
            'payment_status' => 'paid',
            'booking_status' => 'pending',
            'user_id' => 'customer-1',
            'booking_data' => json_encode($data, JSON_THROW_ON_ERROR),
        ]);
    }
}

class FakeReconciliationSupplier implements ModuleBookingSupplier, SupplierBookingStatusChecker
{
    public static array $lookups = [];
    public static array $bookings = [];
    public static array $outcome = [];

    public function book(array $bookingData, string $idempotencyKey): array
    {
        self::$bookings[] = ['payload' => $bookingData, 'reference' => $idempotencyKey];
        return ['status' => 'confirmed'];
    }

    public function checkBookingStatus(array $bookingData, string $bookingReference): array
    {
        self::$lookups[] = ['payload' => $bookingData, 'reference' => $bookingReference];
        return self::$outcome;
    }
}
