<?php

namespace Tests\Feature;

use App\Models\HotelBooking;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HotelBookingPnrCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('hotels_bookings', function (Blueprint $table): void {
            $table->increments('booking_id');
            $table->string('booking_ref_no')->unique();
            $table->string('booking_pnr')->nullable();
        });
    }

    public function test_application_pnr_property_reads_and_writes_the_legacy_booking_pnr_column(): void
    {
        $booking = new HotelBooking();
        $booking->booking_ref_no = 'HOTEL-PNR-1';
        $booking->pnr = 'SUPPLIER-REF-1';
        $booking->save();

        $this->assertSame('SUPPLIER-REF-1', $booking->pnr);
        $this->assertDatabaseHas('hotels_bookings', [
            'booking_ref_no' => 'HOTEL-PNR-1',
            'booking_pnr' => 'SUPPLIER-REF-1',
        ]);

        $booking->pnr = 'SUPPLIER-REF-2';
        $booking->save();

        $this->assertSame('SUPPLIER-REF-2', DB::table('hotels_bookings')
            ->where('booking_ref_no', 'HOTEL-PNR-1')
            ->value('booking_pnr'));
    }
}
