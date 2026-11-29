<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The free night a full card earns. MOKA pays for it; the owner is paid the normal night. */
class LoyaltyReward extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'earned_at' => 'datetime', 'use_by' => 'date', 'night' => 'date', 'used_at' => 'datetime', 'finance_at' => 'datetime',
        'value_cap' => 'float', 'night_rate' => 'float', 'moka_pays' => 'float',
    ];

    public function card()
    {
        return $this->belongsTo(LoyaltyCard::class, 'card_id');
    }
}
