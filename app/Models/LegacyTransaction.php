<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Maps the existing shared transaction history table without changing
 * its legacy column names or string amount representation.
 */
class LegacyTransaction extends Model
{
    protected $table = 'transactions';

    protected $primaryKey = 'id';

    public $timestamps = false;
}
