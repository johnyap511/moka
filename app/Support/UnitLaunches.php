<?php

namespace App\Support;

use App\Booking;
use App\Listing;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Signed to live: one record per new unit (Sam, 4 Dec 2026).
 *
 * A person types the date the owner signed and the date the unit went live; Homemoka
 * holds neither anywhere else. The daily count adds, from the bookings, the day the first
 * booking came in, its first night, and how many weeks the unit took to reach 60%
 * occupancy. "Weeks for a new unit to reach 60%" is one of the five numbers reviewed weekly.
 *
 * Reached 60% = the first 28 nights in a row, starting on or after the live date and
 * already past, with at least 17 nights sold. Weeks are counted from the live date to the
 * end of those 28 nights, so the lowest possible figure is 4.0. A unit that got there only
 * because of a stay of 21 nights or more is marked, and left out of the typical figure.
 *
 * A record a person has confirmed keeps the figures it has: the count only fills what is
 * still empty. A draft the job opened for a new listing is recounted every day until
 * someone confirms its dates. Reads bookings and listings; writes only to unit_launches.
 */
class UnitLaunches
{
    public const SINCE  = '2026-09-01';   // a listing created from this day gets a draft record
    public const WINDOW = 28;             // nights
    public const NEED   = 17;             // nights sold of the 28: 60%
    public const TARGET = 60;             // %

    /** "Mesahill PA-38-10" → ["Mesahill", "PA-38-10"]. */
    public static function nameParts(string $name): array
    {
        $name = trim($name);
        $base = preg_replace('/(\s+(Extra\s+Room|\S*\d\S*))+$/u', '', $name) ?: $name;
        $unit = trim(mb_substr($name, mb_strlen($base)));

        return [BooksSnapshot::fit(PortfolioAnalytics::propertyOf($name), 60, 'Other'), BooksSnapshot::fit($unit !== '' ? $unit : $name, 60, 'Unit')];
    }

    /** Two unit names are the same unit when their letters and digits agree ("PA-38-10" and "pa 38 10"). */
    public static function key(string $building, string $unit): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($building)) . '|' . preg_replace('/[^a-z0-9]/', '', strtolower($unit));
    }

    private static function realUnit(string $name): bool
    {
        return stripos($name, 'extra room') === false && stripos($name, 'company') === false;
    }

    /** Room type as eZee names it on the unit's own reservations, the way the Revenue desk reads it. */
    public static function roomTypes(array $ids): array
    {
        $out = [];
        if (!$ids) {
            return $out;
        }
        try {
            $types = DB::table('ezee_bookings as e')->join('bookings as b', 'b.id', '=', 'e.book_id')
                ->whereIn('b.listing_id', $ids)->whereNotNull('e.RoomTypeName')->where('e.RoomTypeName', '<>', '')
                ->selectRaw('b.listing_id, e.RoomTypeName as t, count(*) as n')->groupBy('b.listing_id', 'e.RoomTypeName')->orderByDesc('n')->get();
            foreach ($types as $t) {
                $out[$t->listing_id] = $out[$t->listing_id] ?? BooksSnapshot::fit(preg_replace('/^[A-Z]{2,4}\s*-\s*/', '', (string) $t->t), 100);
            }
        } catch (\Throwable $e) {
            report($e);   // the room type is a label only; a record is still opened without it
        }

        return $out;
    }

    /**
     * The daily job: open a draft for each new listing, tie hand-typed records to their
     * listing once it exists, then count every open record. One bad row is skipped and
     * logged; the rest carry on.
     *
     * @return array{drafted:int, linked:int, counted:int, failed:int, notes:array<int,string>}
     */
    public static function sync(?Carbon $today = null): array
    {
        $today = ($today ?: now())->copy()->startOfDay();
        $r = ['drafted' => 0, 'linked' => 0, 'counted' => 0, 'failed' => 0, 'notes' => []];
        $skip = function (string $what, \Throwable $e) use (&$r) {
            $r['failed']++;
            if (count($r['notes']) < 40) {
                $r['notes'][] = $what . ': ' . mb_substr($e->getMessage(), 0, 160);
            }
            Log::warning('New units: skipped ' . $what, ['error' => $e->getMessage()]);
        };

        $listings = Listing::where('status', 1)->get(['id', 'name', 'room_type', 'created_at'])->filter(fn ($l) => self::realUnit((string) $l->name));
        $taken    = DB::table('unit_launches')->whereNotNull('listing_id')->pluck('listing_id')->map(fn ($v) => (int) $v)->flip();
        $loose    = [];   // records typed before the listing existed, by building and unit
        foreach (DB::table('unit_launches')->whereNull('listing_id')->where('status', 'open')->get(['id', 'building', 'unit']) as $u) {
            $loose[self::key($u->building, $u->unit)] = $u->id;
        }
        $new   = $listings->filter(fn ($l) => !isset($taken[(int) $l->id]));
        $rooms = self::roomTypes($new->pluck('id')->all());

        foreach ($new as $l) {
            try {
                [$building, $unit] = self::nameParts((string) $l->name);
                $k = self::key($building, $unit);
                if (isset($loose[$k])) {
                    DB::table('unit_launches')->where('id', $loose[$k])->whereNull('listing_id')->update(['listing_id' => $l->id, 'updated_at' => now()]);
                    unset($loose[$k]);
                    $r['linked']++;
                    continue;
                }
                $created = $l->created_at ? Carbon::parse($l->created_at)->toDateString() : null;
                if (!$created || $created < self::SINCE) {
                    continue;   // an older unit: not a new signing
                }
                DB::table('unit_launches')->insert([
                    'listing_id' => $l->id, 'building' => $building, 'unit' => $unit,
                    'room_type' => BooksSnapshot::fit($rooms[$l->id] ?? (string) $l->room_type, 100),
                    'status' => 'open', 'origin' => 'auto', 'live_on' => $created,   // a starting point for a person to correct
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $r['drafted']++;
            } catch (\Throwable $e) {
                $skip('listing #' . $l->id, $e);
            }
        }

        foreach (DB::table('unit_launches')->where('status', 'open')->whereNotNull('listing_id')->orderBy('id')->get() as $u) {
            try {
                self::count($u, $today);
                $r['counted']++;
            } catch (\Throwable $e) {
                $skip('record #' . $u->id, $e);
            }
        }

        return $r;
    }

    /**
     * Work one record's figures out from the bookings and save them.
     * $fresh = true starts again from nothing (a person changed the dates, or pressed Recount).
     */
    public static function count(object $u, ?Carbon $today = null, bool $fresh = false): array
    {
        $today = ($today ?: now())->copy()->startOfDay();
        $f = self::figures((int) $u->listing_id, $u->signed_on ? substr((string) $u->signed_on, 0, 10) : null, $u->live_on ? substr((string) $u->live_on, 0, 10) : null, $today);

        // A confirmed record keeps what it has; a draft follows the bookings until someone confirms it.
        $keep = !$fresh && !empty($u->confirmed_at);
        $set  = ['counted_at' => now()];
        foreach (['first_booked_on', 'first_stay_on'] as $k) {
            if (!$keep || empty($u->$k)) {
                $set[$k] = $f[$k];
            }
        }
        if (!$keep || empty($u->reached_60_on)) {
            $set['reached_60_on'] = $f['reached_60_on']; $set['weeks_to_60'] = $f['weeks_to_60']; $set['by_long_stay'] = $f['by_long_stay'];
        }
        DB::table('unit_launches')->where('id', $u->id)->update($set);

        return $f;
    }

    /**
     * @return array{first_booked_on:?string, first_stay_on:?string, reached_60_on:?string, weeks_to_60:?float, by_long_stay:bool, last28:?int, nights_live:int}
     */
    public static function figures(int $listingId, ?string $signed, ?string $live, Carbon $today): array
    {
        $out = ['first_booked_on' => null, 'first_stay_on' => null, 'reached_60_on' => null, 'weeks_to_60' => null, 'by_long_stay' => false, 'last28' => null, 'nights_live' => 0];
        $known  = array_values(array_filter([$signed, $live]));
        $anchor = $known ? min($known) : null;   // the earliest date we know of
        if (!$listingId || !$anchor) {
            return $out;
        }
        $rows = Booking::where('listing_id', $listingId)->where('status', '>=', 5)->where('check_out', '>', $anchor)
            ->get(['id', 'folio_no', 'check_in', 'check_out', 'created_at']);

        $stays = []; $stayNights = [];
        foreach ($rows as $b) {
            $in = substr((string) $b->check_in, 0, 10); $o = substr((string) $b->check_out, 0, 10);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $in) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $o) || $o <= $in) {
                continue;   // day use or an unreadable row: no night
            }
            $k = $b->folio_no ?: 'b' . $b->id;
            $stayNights[$k] = ($stayNights[$k] ?? 0) + (int) Carbon::parse($in)->diffInDays(Carbon::parse($o));
            $stays[] = [$k, $in, $o];
            $made = $b->created_at ? substr((string) $b->created_at, 0, 10) : null;
            if ($made && ($out['first_booked_on'] === null || $made < $out['first_booked_on'])) {
                $out['first_booked_on'] = $made;
            }
            if ($out['first_stay_on'] === null || $in < $out['first_stay_on']) {
                $out['first_stay_on'] = $in;
            }
        }
        if (!$live) {
            return $out;
        }

        // Nights sold from the live date to last night, capped at two years.
        $start = Carbon::parse($live); $endEx = $today->copy();
        if ($endEx->gt($start->copy()->addDays(730))) {
            $endEx = $start->copy()->addDays(730);
        }
        $n = max(0, (int) $start->diffInDays($endEx, false));
        $out['nights_live'] = $n;
        if ($n === 0) {
            return $out;
        }
        $sold = array_fill(0, $n, 0); $short = array_fill(0, $n, 0);
        $liveS = $start->toDateString(); $endS = $endEx->toDateString();
        foreach ($stays as [$k, $in, $o]) {
            $long = $stayNights[$k] >= RevenueDesk::LONG_STAY;
            $s = max($in, $liveS); $e = min($o, $endS);
            for ($d = Carbon::parse($s); $d->toDateString() < $e; $d->addDay()) {
                $i = (int) $start->diffInDays($d);
                $sold[$i] = 1;
                if (!$long) {
                    $short[$i] = 1;
                }
            }
        }
        $w = self::WINDOW;
        $out['last28'] = (int) round(array_sum(array_slice($sold, max(0, $n - $w))) / min($w, $n) * 100);
        $run = 0; $runShort = 0;
        for ($i = 0; $i < $n; $i++) {
            $run += $sold[$i]; $runShort += $short[$i];
            if ($i >= $w) {
                $run -= $sold[$i - $w]; $runShort -= $short[$i - $w];
            }
            if ($i >= $w - 1 && $run >= self::NEED) {
                $out['reached_60_on'] = $start->copy()->addDays($i)->toDateString();
                $out['weeks_to_60']   = round(($i + 1) / 7, 1);
                $out['by_long_stay']  = $runShort < self::NEED;
                break;
            }
        }

        return $out;
    }

    /** The three numbers for the top of the page, and the count still on the way. */
    public static function summary($rows, Carbon $today): array
    {
        $m = $today->format('Y-m');
        $in = fn ($d) => $d && substr((string) $d, 0, 7) === $m;
        $weeks = collect($rows)->filter(fn ($u) => $u->weeks_to_60 !== null && !$u->by_long_stay)->pluck('weeks_to_60')->map(fn ($v) => (float) $v)->sort()->values();
        $mid = $weeks->count() ? ($weeks->count() % 2 ? $weeks[intdiv($weeks->count(), 2)] : ($weeks[$weeks->count() / 2 - 1] + $weeks[$weeks->count() / 2]) / 2) : null;

        return [
            'signed' => collect($rows)->filter(fn ($u) => $in($u->signed_on))->count(),
            'live'   => collect($rows)->filter(fn ($u) => $in($u->live_on))->count(),
            'weeks'  => $mid === null ? null : round($mid, 1), 'weeksOf' => $weeks->count(),
            'waiting' => collect($rows)->filter(fn ($u) => $u->signed_on && !$u->live_on)->count(),
            'ramping' => collect($rows)->filter(fn ($u) => $u->live_on && substr((string) $u->live_on, 0, 10) <= $today->toDateString() && !$u->reached_60_on)->count(),
        ];
    }
}
