<?php

namespace App\Models;

use Illuminate\Support\Facades\Schema;

class HotelBooking extends LegacyBooking
{
    protected $table = 'hotels_bookings';

    /**
     * The connected legacy schema names the hotel confirmation field
     * booking_pnr; older install schemas called it pnr. Keep the application
     * property stable while writing to the column that actually exists.
     */
    public function getPnrAttribute(mixed $value): ?string
    {
        $pnr = $this->attributes['booking_pnr'] ?? $value ?? null;

        return $pnr === null ? null : (string) $pnr;
    }

    public function setPnrAttribute(mixed $value): void
    {
        $column = Schema::hasColumn($this->getTable(), 'booking_pnr')
            ? 'booking_pnr'
            : 'pnr';

        $this->attributes[$column] = $value;
    }
}
