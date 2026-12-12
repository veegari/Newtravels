<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class LegacyUser extends Authenticatable
{
    use Notifiable;
    protected $table = 'users';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'first_name',
        'last_name',
        'email',
        'password',
        'status',
        'phone_country_code',
        'phone',
        'email_code',
        'currency_id',
        'user_type',
        'created_at',
        'country_code',
        'state',
        'city',
        'address1',
        'address2',
    ];

    protected $hidden = [
        'password',
        'email_code',
    ];
}
