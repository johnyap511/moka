<?php

namespace App\Support;

use App\Booking;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * What is on the books, written down every night (Sam, 4 Dec 2026).
 *
 * The Revenue desk works its figures out fresh from the bookings table each time a page
 * opens, and stores nothing. A booking that is cancelled or repriced tomorrow changes
 * that table, so tonight's picture cannot be rebuilt later. take() saves it: for every
 * stay date from 7 nights back to 90 nights ahead, per building and room type, the nights
 * and room revenue booked as of tonight. With two nights saved, pickup can be measured;
 * with a month saved, the forecast can be checked against what the month really did.
 *
 * Same basis as the Revenue desk and the Portfolio page: bookings that are confirmed,
 * revenue = nights × nightly rate before SST, cleaning left out, extra rooms left out,
 * a stay of 21 nights or more counted apart as a long stay. Buildings and room types are
 * the ones UnitsToPush names, so the saved figures agree with the pages.
 *
 * Reads bookings and listings; writes only to its own three tables. One bad booking or
 * one bad group is skipped and written to the run's note: the rest is still saved.
 */
class BooksSnapshot
{
    public const BACK  = 7;    // stay dates this many nights back are saved too, to catch late changes
    public const AHEAD = 90;   // stay dates this many nights ahead, tonight included: the Revenue desk's own window
    public const ALL   = 'All buildings';

    /** A name cut to the column's size, so a long one can never stop the run. */
    public static function fit(?string $s, int $max, string $empty = ''): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $s) ?? '');

        return $s === '' ? $empty : mb_substr($s, 0, $max);
    }

    /**
     * Take tonight's picture. Running it again on the same day replaces that day's rows.
     *
     * @return array{date:string, rows:int, groups:int, forecasts:int, failed:int, notes:array<int,string>, ok:bool}
     */
    public static function take(?Carbon $today = null): array
    {
        $today   = ($today ?: now())->copy()->startOfDay();
        $date    = $today->toDateString();
        $started = now();
        $notes   = []; $failed = 0; $written = 0; $forecasts = 0; $groups = [];
        $skip = function (string $what, \Throwable $e) use (&$notes, &$failed) {
            $failed++;
            if (count($notes) < 40) {
                $notes[] = $what . ': ' . mb_substr($e->getMessage(), 0, 160);
            }
            Log::warning('Books snapshot: skipped ' . $what, ['error' => $e->getMessage()]);
        };

        try {
            $push = UnitsToPush::build($today);

            // Every live unit belongs to one building and room type group.
            $groupOf = [];
            foreach ($push['units'] as $u) {
                $b = self::fit($u['property'] ?? '', 60, 'Other');
                $r = self::fit($u['room'] ?? '', 100, 'Other');
                $k = $b . '|' . $r;
                $groupOf[(int) $u['id']] = $k;
                $groups[$k] = $groups[$k] ?? ['building' => $b, 'room_type' => $r, 'live' => 0, 'trading' => 0];
                $groups[$k]['live']++;
                $groups[$k]['trading'] += ($u['status'] ?? '') === 'idle' ? 0 : 1;
            }

            $fromS = $today->copy()->subDays(self::BACK)->toDateString();
            $toS   = $today->copy()->addDays(self::AHEAD)->toDateString();   // exclusive

            // Read wider than the window, as the Revenue desk does, so a stay keyed month by
            // month is seen whole and counted as a long stay.
            $rows = Booking::whereIn('listing_id', array_keys($groupOf))->where('status', '>=', 5)
                ->where('check_out', '>', $today->copy()->subDays(RevenueDesk::HISTORY)->toDateString())
                ->where('check_in', '<', $today->copy()->addDays(self::AHEAD + 400)->toDateString())
                ->get(['id', 'listing_id', 'folio_no', 'check_in', 'check_out', 'price_night']);

            // A stay split into month parts is one stay: same unit and folio.
            $stayNights = []; $good = [];
            foreach ($rows as $b) {
                try {
                    $in = substr((string) $b->check_in, 0, 10); $out = substr((string) $b->check_out, 0, 10);
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $in) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $out)) {
                        throw new \RuntimeException('dates not readable');
                    }
                    $n = (int) Carbon::parse($in)->diffInDays(Carbon::parse($out), false);
                    if ($n <= 0) {
                        continue;   // day use, or a row with no night: nothing on the books
                    }
                    $k = $b->listing_id . '|' . ($b->folio_no ?: 'b' . $b->id);
                    $stayNights[$k] = ($stayNights[$k] ?? 0) + $n;
                    $good[] = [$k, (int) $b->listing_id, $in, $out, (float) $b->price_night];
                } catch (\Throwable $e) {
                    $skip('booking #' . $b->id, $e);
                }
            }

            $cell = [];   // [group][stay date] => short nights, short revenue, long nights, long revenue
            foreach ($good as [$k, $listing, $in, $out, $rate]) {
                $g = $groupOf[$listing] ?? null;
                if ($g === null) {
                    continue;
                }
                $long = $stayNights[$k] >= RevenueDesk::LONG_STAY;
                $s = max($in, $fromS); $e = min($out, $toS);
                for ($d = Carbon::parse($s); $d->toDateString() < $e; $d->addDay()) {
                    $c = &$cell[$g][$d->toDateString()];
                    $c = $c ?? [0, 0.0, 0, 0.0];
                    if ($long) {
                        $c[2]++; $c[3] += $rate;
                    } else {
                        $c[0]++; $c[1] += $rate;
                    }
                    unset($c);
                }
            }

            $stamp = now();
            foreach ($groups as $k => $g) {
                try {
                    $insert = [];
                    for ($d = Carbon::parse($fromS); $d->toDateString() < $toS; $d->addDay()) {
                        $c = $cell[$k][$d->toDateString()] ?? [0, 0.0, 0, 0.0];
                        $insert[] = [
                            'snapshot_date' => $date, 'stay_date' => $d->toDateString(), 'building' => $g['building'], 'room_type' => $g['room_type'],
                            'units_live' => min(65535, $g['live']), 'units_trading' => min(65535, $g['trading']),
                            'short_nights' => min(65535, $c[0]), 'short_revenue' => round($c[1], 2),
                            'long_nights' => min(65535, $c[2]), 'long_revenue' => round($c[3], 2), 'created_at' => $stamp,
                        ];
                    }
                    DB::transaction(function () use ($date, $g, $insert) {
                        DB::table('books_snapshots')->where('snapshot_date', $date)->where('building', $g['building'])->where('room_type', $g['room_type'])->delete();
                        foreach (array_chunk($insert, 50) as $part) {
                            DB::table('books_snapshots')->insert($part);
                        }
                    });
                    $written += count($insert);
                } catch (\Throwable $e) {
                    $skip('group ' . $g['building'] . ' / ' . $g['room_type'], $e);
                }
            }

            // A second run on the same day: drop any group that no longer exists (a unit renamed in between).
            try {
                foreach (DB::table('books_snapshots')->where('snapshot_date', $date)->select('building', 'room_type')->distinct()->get() as $old) {
                    if (!isset($groups[$old->building . '|' . $old->room_type])) {
                        DB::table('books_snapshots')->where('snapshot_date', $date)->where('building', $old->building)->where('room_type', $old->room_type)->delete();
                    }
                }
            } catch (\Throwable $e) {
                $skip('tidying old groups', $e);
            }

            // The month's likely finish, as the Portfolio page shows it tonight: whole portfolio, then each building.
            $buildings = array_values(array_unique(array_column($groups, 'building')));
            foreach (array_merge([null], $buildings) as $p) {
                try {
                    $o = RevenueDesk::outlook($p);
                    DB::table('books_forecasts')->updateOrInsert(
                        ['snapshot_date' => $date, 'month' => $today->format('Y-m'), 'building' => $p === null ? self::ALL : $p],
                        [
                            'units' => min(65535, (int) array_sum($o['counts']) - (int) ($o['counts']['idle'] ?? 0)), 'days_left' => (int) $o['daysLeft'],
                            'on_books' => round((float) $o['onBooks'], 2), 'expected_pickup' => round((float) $o['pickup'], 2),
                            'pickup_nights' => max(0, (int) $o['pickupNights']), 'likely_finish' => round((float) $o['likely'], 2), 'created_at' => $stamp,
                        ]
                    );
                    $forecasts++;
                } catch (\Throwable $e) {
                    $skip('forecast ' . ($p ?? self::ALL), $e);
                }
            }
            $ok = true;
        } catch (\Throwable $e) {
            // The whole run could not start (the units could not be read, a table is missing). Say so, loudly.
            $ok = false; $failed++;
            $notes[] = 'Run stopped: ' . mb_substr($e->getMessage(), 0, 300);
            Log::error('Books snapshot: run stopped', ['error' => $e->getMessage()]);
        }

        try {
            DB::table('books_snapshot_runs')->updateOrInsert(['snapshot_date' => $date], [
                'started_at' => $started, 'finished_at' => now(), 'rows' => $written, 'groups' => min(65535, count($groups)),
                'forecasts' => min(65535, $forecasts), 'failed' => $failed, 'note' => $notes ? implode("\n", $notes) : null,
            ]);
        } catch (\Throwable $e) {
            Log::error('Books snapshot: the run could not be recorded', ['error' => $e->getMessage()]);
        }

        return ['date' => $date, 'rows' => $written, 'groups' => count($groups), 'forecasts' => $forecasts, 'failed' => $failed, 'notes' => $notes, 'ok' => $ok];
    }

    /**
     * Pickup for the Booked ahead tab: for the 30 nights from the last snapshot, what is on
     * the books per building, and how that moved since the snapshot one night and seven
     * nights earlier. Short stays are the main figures; long stays are shown apart, because a
     * monthly rental keyed in for one more month would read as 30 nights of pickup.
     *
     * Returns null when the tables are not there yet (deployed without the migration), so
     * the page still opens.
     */
    public static function pickup(?Carbon $today = null): ?array
    {
        try {
            $today = ($today ?: now())->copy()->startOfDay();
            $run   = DB::table('books_snapshot_runs')->where('rows', '>', 0)->orderByDesc('snapshot_date')->first();
            $last  = DB::table('books_snapshot_runs')->orderByDesc('snapshot_date')->first();   // the latest run, good or not
            if (!$run) {
                return ['state' => 'none', 'last' => $last];
            }
            $s   = Carbon::parse(substr((string) $run->snapshot_date, 0, 10));
            $d1  = $s->copy()->subDay()->toDateString(); $d7 = $s->copy()->subDays(7)->toDateString(); $sS = $s->toDateString();
            $to  = $s->copy()->addDays(29)->toDateString();
            $have = DB::table('books_snapshot_runs')->where('rows', '>', 0)->whereIn('snapshot_date', [$d1, $d7])->pluck('snapshot_date')
                ->map(fn ($d) => substr((string) $d, 0, 10))->all();

            $sum = [];
            $q = DB::table('books_snapshots')->whereIn('snapshot_date', [$sS, $d1, $d7])->where('stay_date', '>=', $sS)->where('stay_date', '<=', $to)
                ->selectRaw('snapshot_date, building, sum(short_nights) as sn, sum(short_revenue) as sr, sum(long_nights) as ln')->groupBy('snapshot_date', 'building')->get();
            foreach ($q as $r) {
                $sum[substr((string) $r->snapshot_date, 0, 10)][$r->building] = ['sn' => (int) $r->sn, 'sr' => (float) $r->sr, 'ln' => (int) $r->ln];
            }
            $units = DB::table('books_snapshots')->where('snapshot_date', $sS)->where('stay_date', $sS)
                ->selectRaw('building, sum(units_trading) as u')->groupBy('building')->pluck('u', 'building');

            $zero = ['sn' => 0, 'sr' => 0.0, 'ln' => 0];
            $diff = fn (array $now, ?array $then) => $then === null ? null : ['sn' => $now['sn'] - $then['sn'], 'sr' => round($now['sr'] - $then['sr'], 2), 'ln' => $now['ln'] - $then['ln']];
            $rows = []; $tot = ['now' => $zero, 'd1' => $zero, 'd7' => $zero, 'units' => 0];
            foreach ($sum[$sS] ?? [] as $b => $now) {
                // a building that was not in the earlier snapshot had nothing on the books then
                $one   = in_array($d1, $have, true) ? $diff($now, $sum[$d1][$b] ?? $zero) : null;
                $seven = in_array($d7, $have, true) ? $diff($now, $sum[$d7][$b] ?? $zero) : null;
                $rows[] = ['building' => $b, 'units' => (int) ($units[$b] ?? 0), 'now' => $now, 'd1' => $one, 'd7' => $seven];
                $tot['units'] += (int) ($units[$b] ?? 0);
                foreach (['sn', 'sr', 'ln'] as $f) {
                    $tot['now'][$f] += $now[$f]; $tot['d1'][$f] += $one[$f] ?? 0; $tot['d7'][$f] += $seven[$f] ?? 0;
                }
            }
            usort($rows, fn ($x, $y) => [$y['units'], $x['building']] <=> [$x['units'], $y['building']]);
            if (!in_array($d1, $have, true)) { $tot['d1'] = null; }
            if (!in_array($d7, $have, true)) { $tot['d7'] = null; }

            return [
                'state' => 'ok', 'asOf' => $s, 'to' => Carbon::parse($to), 'run' => $run, 'last' => $last, 'rows' => $rows, 'total' => $tot,
                'has1' => in_array($d1, $have, true), 'has7' => in_array($d7, $have, true),
                'nights' => (int) DB::table('books_snapshot_runs')->where('rows', '>', 0)->count(),
                // the job runs at 23:40, so in the morning the latest picture is last night's
                'stale' => $s->lt($today->copy()->subDay()),
                'trouble' => $last && ((int) $last->failed > 0 || (int) $last->rows === 0) ? $last : null,
            ];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
