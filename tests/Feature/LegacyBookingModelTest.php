<?php

namespace Tests\Feature;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\LegacyTransaction;
use App\Models\TourBooking;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LegacyBookingModelTest extends TestCase
{
    #[DataProvider('bookingModels')]
    public function test_booking_models_map_to_existing_legacy_tables(string $model, string $table): void
    {
        $booking = new $model();

        $this->assertSame($table, $booking->getTable());
        $this->assertSame('booking_id', $booking->getKeyName());
        $this->assertFalse($booking->usesTimestamps());
        $this->assertSame('int', $booking->getKeyType());
        $this->assertTrue($booking->getIncrementing());
    }

    public static function bookingModels(): array
    {
        return [
            'flights' => [FlightBooking::class, 'flights_bookings'],
            'hotels' => [HotelBooking::class, 'hotels_bookings'],
            'tours' => [TourBooking::class, 'tours_bookings'],
            'cars' => [CarBooking::class, 'cars_bookings'],
        ];
    }

    public function test_transaction_model_preserves_legacy_table_and_key(): void
    {
        $transaction = new LegacyTransaction();

        $this->assertSame('transactions', $transaction->getTable());
        $this->assertSame('id', $transaction->getKeyName());
        $this->assertFalse($transaction->usesTimestamps());
    }
}
