<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One stay on a loyalty card. `counted` is how many of its nights became stamps. */
class LoyaltyStamp extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['check_in' => 'date', 'check_out' => 'date', 'rate' => 'float'];
}
