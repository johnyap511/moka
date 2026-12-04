<?php

namespace App\Models;

use App\User;
use Illuminate\Database\Eloquent\Model;

/**
 * One payment of rent for one month of a tenancy. A month can carry more than one
 * payment (a tenant who pays in parts). Rows are never deleted: a wrong payment is
 * voided with a reason and keyed again.
 */
class RentalPayment extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'period'    => 'date',
        'paid_on'   => 'date',
        'amount'    => 'float',
        'voided_at' => 'datetime',
    ];

    public function tenancy()
    {
        return $this->belongsTo(RentalTenancy::class, 'tenancy_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }
}
