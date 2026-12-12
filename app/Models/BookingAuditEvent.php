<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingAuditEvent extends Model
{
    protected $table = 'booking_audit_events';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];
}
