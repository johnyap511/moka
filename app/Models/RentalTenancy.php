<?php

namespace App\Models;

use App\Listing;
use App\User;
use Illuminate\Database\Eloquent\Model;

/**
 * One long-term tenancy on the rental tracker (Sam, 4 Dec 2026): the unit, the tenant,
 * the dates, the rent and the day it falls due. It stands beside the bookings and never
 * changes them. The rules (what is due, what is overdue) are in App\Support\RentalTracker.
 */
class RentalTenancy extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'start_date'   => 'date',
        'end_date'     => 'date',
        'closed_on'    => 'date',
        'monthly_rent' => 'float',
        'deposit'      => 'float',
        'due_day'      => 'integer',
    ];

    public function payments()
    {
        return $this->hasMany(RentalPayment::class, 'tenancy_id');
    }

    /** Payments that count: a voided one stays on file but is left out of every sum. */
    public function livePayments()
    {
        return $this->payments()->whereNull('voided_at');
    }

    public function listing()
    {
        // An archived unit must still show its name on an old tenancy.
        return $this->belongsTo(Listing::class, 'listing_id')->withoutGlobalScope('notArchived');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isClosed(): bool
    {
        return $this->closed_on !== null;
    }
}
