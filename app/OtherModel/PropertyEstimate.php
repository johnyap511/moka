<?php

namespace App\OtherModel;

use Illuminate\Database\Eloquent\Model;

class PropertyEstimate extends Model
{
    /**
     * The database table used by the model.
     * @var string
     */
    protected $table = 'property_estimates';

    /**
     * The attributes that are mass assignable.
     * @var array
     */
    protected $fillable = [
        'name', 'address', 'email', 'phone', 'bedroom', 'type', 'status'
    ];

    // status is the outcome of the enquiry (Sam, 4 Dec 2026). 2 was "followed up" until then and now reads
    // "Contacted", so older rows needed no change.
    const STATUS_NEW = 1;
    const STATUS_CONTACTED = 2;
    const STATUS_FOLLOWED_UP = 2;   // the older name, still used by the follow-up button's address
    const STATUS_MEETING = 3;
    const STATUS_SIGNED = 4;
    const STATUS_NOT_SUITABLE = 5;

    /** Outcome => the words on the page and the badge colour. */
    const OUTCOMES = [
        self::STATUS_NEW          => ['label' => 'New',          'badge' => 'badge-orange'],
        self::STATUS_CONTACTED    => ['label' => 'Contacted',    'badge' => 'badge-blue'],
        self::STATUS_MEETING      => ['label' => 'Meeting set',  'badge' => 'badge-teal'],
        self::STATUS_SIGNED       => ['label' => 'Signed',       'badge' => 'badge-green'],
        self::STATUS_NOT_SUITABLE => ['label' => 'Not suitable', 'badge' => 'badge-gray'],
    ];

    const NOTE_MAX = 1000;   // the column is TEXT; this keeps a note short enough to read in the list

    protected $casts = ['followed_up_at' => 'datetime', 'outcome_at' => 'datetime'];

    /**
     * Set the outcome and say who did it. followed_up_at stays the moment of FIRST contact (the monthly
     * "contacted" count reads it); outcome_at is when the present outcome was set (the "signed" count reads it).
     * Putting a request back to New clears both, as Undo always did.
     */
    public function setOutcome(int $status, ?int $staffId): void
    {
        if (! isset(self::OUTCOMES[$status]) || $status === (int) $this->status) {
            return;
        }
        $this->status = $status;
        if ($status === self::STATUS_NEW) {
            $this->followed_up_at = $this->followed_up_by = $this->outcome_at = $this->outcome_by = null;
            return;
        }
        if (! $this->followed_up_at) {
            $this->followed_up_at = now();
            $this->followed_up_by = $staffId;
        }
        $this->outcome_at = now();
        $this->outcome_by = $staffId;
    }
}
