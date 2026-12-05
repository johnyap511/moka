<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Bookings whose amounts a person has checked and keyed by hand, and which the
 * daily EZEE job must leave alone.
 *
 * EZEE's amounts are final for every other booking: the 06:00 job re-prices any
 * linked booking whose check-out is within its 14 days. That put back twelve of
 * the twenty-four November Airbnb bookings Finance had keyed on 1 and 2 Dec 2026,
 * so two downloads of the same month disagreed. Sam (5 Dec 2026): those figures
 * stand as keyed, and must stay.
 *
 * A hold is one row for one booking. It stops the automatic re-pricing only:
 * dates, unit and status are still checked as before, a person can still edit
 * the booking, and the PMS check still shows the difference from EZEE so that it
 * is closed by a person with a note. Release a hold by filling released_at.
 */
class PriceHold
{
    /** @var array<int,true>|null booking ids, read once per run */
    private static ?array $ids = null;

    /**
     * Is any of these bookings on hold? A stay split over several bookings is
     * re-priced as one, so one held segment holds the stay.
     *
     * @param iterable<int|string|null> $bookingIds
     */
    public static function any(iterable $bookingIds): bool
    {
        $held = self::ids();

        if (!$held) {
            return false;
        }

        foreach ($bookingIds as $id) {
            if ($id !== null && isset($held[(int) $id])) {
                return true;
            }
        }

        return false;
    }

    /** Put a booking on hold. Safe to repeat: a booking has one row. */
    public static function hold(int $bookingId, string $reason, ?int $by = null): void
    {
        $row = DB::table('booking_price_holds')->where('booking_id', $bookingId)->first();

        if ($row) {
            DB::table('booking_price_holds')->where('id', $row->id)
                ->update(['reason' => $reason, 'held_by' => $by, 'released_at' => null, 'updated_at' => now()]);
        } else {
            DB::table('booking_price_holds')->insert([
                'booking_id' => $bookingId, 'reason' => $reason, 'held_by' => $by,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        self::$ids = null;
    }

    /** Read the list again (after a hold is added in the same process). */
    public static function forget(): void
    {
        self::$ids = null;
    }

    /**
     * The daily job must never stop because this list cannot be read: with no
     * list, it simply behaves as it did before holds existed.
     *
     * @return array<int,true>
     */
    private static function ids(): array
    {
        if (self::$ids !== null) {
            return self::$ids;
        }

        try {
            self::$ids = DB::table('booking_price_holds')->whereNull('released_at')->pluck('booking_id')
                ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
        } catch (\Throwable $e) {
            self::$ids = [];
        }

        return self::$ids;
    }
}
