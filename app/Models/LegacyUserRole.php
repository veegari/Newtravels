<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyUserRole extends Model
{
    protected $table = 'users_roles';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = [];
}
