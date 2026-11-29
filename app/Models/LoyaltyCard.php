<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A guest's loyalty card. It belongs to a mobile number, never to a guest profile; see App\Support\Loyalty. */
class LoyaltyCard extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'count_from' => 'date', 'joined_at' => 'datetime', 'message_copied_at' => 'datetime',
        'opened_at' => 'datetime', 'counted_at' => 'datetime', 'closed_at' => 'datetime',
    ];

    public function stamps()
    {
        return $this->hasMany(LoyaltyStamp::class, 'card_id')->orderBy('check_out')->orderBy('id');
    }

    public function reward()
    {
        return $this->hasOne(LoyaltyReward::class, 'card_id');
    }

    public function url(): string
    {
        return url('/card/' . $this->token);
    }

    /** The mobile with all but the last four digits hidden. */
    public function maskedPhone(): string
    {
        return '•••• ' . substr($this->phone_e164, -4);
    }
}
