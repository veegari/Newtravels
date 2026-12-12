<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Read/write mapping for the legacy module-specific booking tables.
 *
 * The existing database schema is authoritative. These models deliberately
 * disable Laravel timestamps and do not cast legacy JSON/text payloads.
 */
abstract class LegacyBooking extends Model
{
    protected $primaryKey = 'booking_id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    /**
     * Scope bookings to a customer account.
     */
    public function scopeForCustomer(Builder $query, string|int $userId): Builder
    {
        return $query->where('user_id', (string) $userId);
    }

    /**
     * Scope a booking lookup to its legacy public reference.
     */
    public function scopeWithReference(Builder $query, string $reference): Builder
    {
        return $query->where('booking_ref_no', $reference);
    }
}
