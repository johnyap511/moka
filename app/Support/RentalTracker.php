<?php

namespace App\Support;

use App\DataLog;
use App\Models\RentalPayment;
use App\Models\RentalTenancy;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;

/**
 * The rules of the rental tracker (Sam, 4 Dec 2026). Guide: docs/RENTAL-TRACKER.md.
 *
 *  - Rent falls due once a month, on the tenancy's due day. A month with fewer days
 *    takes its last day (due day 31 in February is the 28th or 29th).
 *  - A month's rent is due only when that due date lies inside the tenancy: on or
 *    after the start date and on or before the end date (or the day the tenant left,
 *    when that is earlier). So a 12-month tenancy has 12 rents, wherever it starts.
 *  - A month is paid when its payments add up to the monthly rent. Less than that
 *    is part paid. A voided payment counts for nothing.
 *  - Overdue = the due date has passed and the month is not fully paid.
 *    Due soon  = due today or in the next 7 days and not fully paid.
 *
 * Nothing here reads or writes a booking. Every write is logged to data_logs.
 */
class RentalTracker
{
    public const SOON_DAYS   = 7;
    public const ENDING_DAYS = 60;

    /** The day the month's rent falls due. $ym is "2026-12". */
    public static function dueDate(RentalTenancy $t, string $ym): Carbon
    {
        $first = Carbon::createFromFormat('!Y-m-d', $ym . '-01');

        return $first->copy()->day(min(max(1, (int) $t->due_day), $first->daysInMonth));
    }

    /** The last day rent can fall due: the end date, or the day the tenant left if earlier. */
    public static function lastDay(RentalTenancy $t): Carbon
    {
        $end = $t->end_date->copy()->startOfDay();
        if ($t->closed_on && $t->closed_on->lt($end)) {
            return $t->closed_on->copy()->startOfDay();
        }

        return $end;
    }

    public static function isDue(RentalTenancy $t, string $ym): bool
    {
        $due = self::dueDate($t, $ym);

        return $due->gte($t->start_date->copy()->startOfDay()) && $due->lte(self::lastDay($t));
    }

    /** Every calendar month the tenancy touches, first to last, as "Y-m". */
    public static function span(RentalTenancy $t): array
    {
        $out = [];
        $m   = $t->start_date->copy()->startOfMonth();
        $end = $t->end_date->copy()->startOfMonth();
        // A guard on the length: a mistyped year must not build a list of thousands.
        for ($i = 0; $m->lte($end) && $i < 600; $i++, $m->addMonth()) {
            $out[] = $m->format('Y-m');
        }

        return $out;
    }

    /**
     * The payments of one tenancy, added up by month.
     *
     * @return array<string, array{paid: float, last: ?string, count: int}>
     */
    public static function paidByMonth(iterable $payments): array
    {
        $out = [];
        foreach ($payments as $p) {
            if ($p->voided_at !== null) {
                continue;
            }
            $ym = Carbon::parse($p->period)->format('Y-m');
            $on = Carbon::parse($p->paid_on)->format('Y-m-d');
            $out[$ym] ??= ['paid' => 0.0, 'last' => null, 'count' => 0];
            $out[$ym]['paid'] += (float) $p->amount;
            $out[$ym]['count']++;
            if ($out[$ym]['last'] === null || $on > $out[$ym]['last']) {
                $out[$ym]['last'] = $on;
            }
        }

        return $out;
    }

    /**
     * Where one month stands.
     * state: out (no rent due) | extra (no rent due, yet money keyed) | paid | overdue | soon | later.
     * part = some money in, not all of it.
     */
    public static function month(RentalTenancy $t, string $ym, array $paidByMonth, ?Carbon $today = null): array
    {
        $today = ($today ?: Carbon::today())->copy()->startOfDay();
        $rent  = round((float) $t->monthly_rent, 2);
        $paid  = round((float) ($paidByMonth[$ym]['paid'] ?? 0), 2);
        $row   = ['ym' => $ym, 'due' => null, 'rent' => 0.0, 'paid' => $paid, 'balance' => 0.0, 'part' => false,
            'last' => $paidByMonth[$ym]['last'] ?? null, 'count' => $paidByMonth[$ym]['count'] ?? 0, 'days_late' => 0, 'state' => 'out'];

        if (!self::isDue($t, $ym)) {
            $row['state'] = $paid > 0 ? 'extra' : 'out';

            return $row;
        }

        $due            = self::dueDate($t, $ym);
        $row['due']     = $due->format('Y-m-d');
        $row['rent']    = $rent;
        $row['balance'] = max(0.0, round($rent - $paid, 2));
        // Compared in sen, so 0.1 + 0.2 never leaves a month a hair short.
        if ((int) round($paid * 100) >= (int) round($rent * 100)) {
            $row['balance'] = 0.0;
            $row['state']   = 'paid';

            return $row;
        }
        $row['part'] = $paid > 0;
        if ($due->lt($today)) {
            $row['state']     = 'overdue';
            $row['days_late'] = (int) $due->diffInDays($today);
        } elseif ($due->lte($today->copy()->addDays(self::SOON_DAYS))) {
            $row['state'] = 'soon';
        } else {
            $row['state'] = 'later';
        }

        return $row;
    }

    /** closed | upcoming | ended (agreement over, tenant not marked as left) | ending | active. */
    public static function status(RentalTenancy $t, ?Carbon $today = null): string
    {
        $today = ($today ?: Carbon::today())->copy()->startOfDay();
        if ($t->closed_on) {
            return 'closed';
        }
        if ($t->start_date->gt($today)) {
            return 'upcoming';
        }
        if ($t->end_date->lt($today)) {
            return 'ended';
        }
        if ($t->end_date->lte($today->copy()->addDays(self::ENDING_DAYS))) {
            return 'ending';
        }

        return 'active';
    }

    /**
     * The whole tenancy, month by month, with its totals.
     *
     * @return array{months: array, due_to_date: float, paid: float, arrears: float, overdue: array, soon: array}
     */
    public static function ledger(RentalTenancy $t, iterable $payments, ?Carbon $today = null): array
    {
        $today  = ($today ?: Carbon::today())->copy()->startOfDay();
        $byMon  = self::paidByMonth($payments);
        $months = [];
        $dueToDate = $paid = $arrears = 0.0;
        $overdue = $soon = [];

        foreach (self::span($t) as $ym) {
            $row = self::month($t, $ym, $byMon, $today);
            $months[$ym] = $row;
            $paid += $row['paid'];
            if ($row['due'] !== null && $row['due'] <= $today->format('Y-m-d')) {
                $dueToDate += $row['rent'];
            }
            if ($row['state'] === 'overdue') {
                $arrears  += $row['balance'];
                $overdue[] = $row;
            } elseif ($row['state'] === 'soon') {
                $soon[] = $row;
            }
        }

        return ['months' => $months, 'due_to_date' => round($dueToDate, 2), 'paid' => round($paid, 2),
            'arrears' => round($arrears, 2), 'overdue' => $overdue, 'soon' => $soon];
    }

    /**
     * Everything the tracker page shows, from two reads (tenancies, then their payments).
     * One tenancy with bad figures is set aside and named; it never stops the page.
     *
     * @return array{rows: array, overdue: array, soon: array, ended: array, ending: array, skipped: array, totals: array}
     */
    public static function board(Collection $tenancies, ?Carbon $today = null): array
    {
        $today = ($today ?: Carbon::today())->copy()->startOfDay();
        $pays  = $tenancies->isEmpty() ? collect() : RentalPayment::whereIn('tenancy_id', $tenancies->pluck('id'))
            ->whereNull('voided_at')->get(['tenancy_id', 'period', 'paid_on', 'amount', 'voided_at'])->groupBy('tenancy_id');

        $rows = $overdue = $soon = $ended = $ending = $skipped = [];
        $tot  = ['live' => 0, 'overdue_rm' => 0.0, 'overdue_n' => 0, 'soon_rm' => 0.0, 'soon_n' => 0, 'rent_roll' => 0.0];

        foreach ($tenancies as $t) {
            try {
                $ledger = self::ledger($t, $pays->get($t->id, collect()), $today);
                $status = self::status($t, $today);
            } catch (\Throwable $e) {
                report($e);
                $skipped[] = $t;
                continue;
            }
            $rows[$t->id] = ['t' => $t, 'status' => $status, 'ledger' => $ledger];
            if (in_array($status, ['active', 'ending'], true)) {
                $tot['live']++;
                $tot['rent_roll'] += (float) $t->monthly_rent;
            }
            if ($status === 'ended') {
                $ended[] = $t;
            } elseif ($status === 'ending') {
                $ending[] = $t;
            }
            foreach ($ledger['overdue'] as $m) {
                $overdue[] = ['t' => $t, 'm' => $m];
                $tot['overdue_rm'] += $m['balance'];
                $tot['overdue_n']++;
            }
            foreach ($ledger['soon'] as $m) {
                $soon[] = ['t' => $t, 'm' => $m];
                $tot['soon_rm'] += $m['balance'];
                $tot['soon_n']++;
            }
        }
        usort($overdue, fn ($a, $b) => $b['m']['days_late'] <=> $a['m']['days_late']);   // longest overdue first
        usort($soon, fn ($a, $b) => strcmp($a['m']['due'], $b['m']['due']));              // nearest due date first
        usort($ending, fn ($a, $b) => strcmp($a->end_date->format('Y-m-d'), $b->end_date->format('Y-m-d')));

        return ['rows' => $rows, 'overdue' => $overdue, 'soon' => $soon, 'ended' => $ended, 'ending' => $ending,
            'skipped' => $skipped, 'totals' => $tot];
    }

    /* ── Writes. Each refuses with a plain sentence (DomainException) and is logged. ── */

    /** Record one payment for one month of the tenancy. */
    public static function pay(RentalTenancy $t, string $ym, string $paidOn, $amount, array $more = [], ?int $by = null, ?Carbon $today = null): RentalPayment
    {
        $today = ($today ?: Carbon::today())->copy()->startOfDay();
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) {
            throw new DomainException('Choose the month this rent is for.');
        }
        if (!in_array($ym, self::span($t), true)) {
            throw new DomainException('That month is outside this tenancy (' . $t->start_date->format('j M Y') . ' to ' . $t->end_date->format('j M Y') . ').');
        }
        $on = self::day($paidOn);
        if ($on === null) {
            throw new DomainException('The date paid is not a real date.');
        }
        if ($on->gt($today)) {
            throw new DomainException('The date paid is in the future. Key a payment in on or after the day the money arrives.');
        }
        if ($on->lt($t->start_date->copy()->subYear())) {
            throw new DomainException('The date paid is more than a year before the tenancy began. Check the year.');
        }
        $amt = round((float) $amount, 2);
        if (!is_numeric($amount) || $amt <= 0) {
            throw new DomainException('Key in the amount paid, more than zero.');
        }
        if ($amt > 9999999.99) {
            throw new DomainException('That amount is too large to be a rent payment.');
        }

        $p = RentalPayment::create([
            'tenancy_id' => $t->id,
            'period'     => $ym . '-01',
            'paid_on'    => $on->format('Y-m-d'),
            'amount'     => $amt,
            'method'     => self::cut($more['method'] ?? null, 40),
            'reference'  => self::cut($more['reference'] ?? null, 120),
            'note'       => self::cut($more['note'] ?? null, 2000),
            'origin'     => ($more['origin'] ?? '') === 'excel' ? 'excel' : 'keyed',
            'created_by' => $by,
        ]);
        self::log($t, 'Rent payment recorded', ['payment' => $p->id, 'month' => $ym, 'paid_on' => $p->paid_on->format('Y-m-d'), 'amount' => $amt, 'by' => $by]);

        return $p;
    }

    /** A wrong payment is voided, never deleted. */
    public static function void(RentalPayment $p, string $reason, ?int $by = null): void
    {
        if ($p->isVoid()) {
            throw new DomainException('This payment is already void.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new DomainException('Give the reason for voiding this payment.');
        }
        $p->update(['voided_at' => now(), 'voided_by' => $by, 'void_reason' => self::cut($reason, 1000)]);
        if ($p->tenancy) {
            self::log($p->tenancy, 'Rent payment voided', ['payment' => $p->id, 'month' => $p->period->format('Y-m'), 'amount' => (float) $p->amount, 'reason' => $reason, 'by' => $by]);
        }
    }

    /** The tenant has left: no rent falls due after that day. Unpaid months before it stay owed. */
    public static function close(RentalTenancy $t, string $leftOn, string $reason = '', ?int $by = null): void
    {
        if ($t->isClosed()) {
            throw new DomainException('This tenancy is already closed.');
        }
        $on = self::day($leftOn);
        if ($on === null) {
            throw new DomainException('The date the tenant left is not a real date.');
        }
        if ($on->lt($t->start_date)) {
            throw new DomainException('The tenant cannot have left before the tenancy began.');
        }
        $t->update(['closed_on' => $on->format('Y-m-d'), 'closed_reason' => self::cut($reason, 1000), 'updated_by' => $by]);
        self::log($t, 'Tenancy closed', ['left_on' => $on->format('Y-m-d'), 'reason' => $reason, 'by' => $by]);
    }

    public static function reopen(RentalTenancy $t, ?int $by = null): void
    {
        if (!$t->isClosed()) {
            throw new DomainException('This tenancy is not closed.');
        }
        $was = $t->closed_on->format('Y-m-d');
        $t->update(['closed_on' => null, 'closed_reason' => null, 'updated_by' => $by]);
        self::log($t, 'Tenancy reopened', ['was_closed_on' => $was, 'by' => $by]);
    }

    /**
     * Check and tidy what staff keyed for a tenancy. Returns the clean values, or refuses
     * with a plain sentence. Sizes match the columns, so a long entry cannot overflow.
     */
    public static function clean(array $in): array
    {
        $name = self::cut($in['tenant_name'] ?? null, 160);
        $unit = self::cut($in['unit_label'] ?? null, 160);
        // The unit is a whole number from the list, or nothing; anything else is treated as not chosen.
        $in['listing_id'] = isset($in['listing_id']) && is_scalar($in['listing_id']) && ctype_digit((string) $in['listing_id']) && (int) $in['listing_id'] > 0
            ? (int) $in['listing_id'] : null;
        if ($name === null) {
            throw new DomainException('Key in the tenant\'s name.');
        }
        if ($unit === null && empty($in['listing_id'])) {
            throw new DomainException('Choose the unit, or type its name if it is not in Homemoka yet.');
        }
        $start = self::day($in['start_date'] ?? null);
        $end   = self::day($in['end_date'] ?? null);
        if ($start === null || $end === null) {
            throw new DomainException('Key in the start date and the end date of the tenancy.');
        }
        if ($end->lt($start)) {
            throw new DomainException('The end date is before the start date.');
        }
        if ($start->diffInYears($end) >= 10) {
            throw new DomainException('This tenancy runs ten years or more. Check the years.');
        }
        $rent = $in['monthly_rent'] ?? null;
        if (!is_numeric($rent) || (float) $rent <= 0 || (float) $rent > 9999999.99) {
            throw new DomainException('Key in the monthly rent, more than zero.');
        }
        $day = $in['due_day'] ?? null;
        if (!is_numeric($day) || (int) $day < 1 || (int) $day > 31 || (float) $day != (int) $day) {
            throw new DomainException('The due day is the day of the month the rent falls due, 1 to 31.');
        }
        $deposit = $in['deposit'] ?? null;
        if ($deposit !== null && $deposit !== '') {
            if (!is_numeric($deposit) || (float) $deposit < 0 || (float) $deposit > 9999999.99) {
                throw new DomainException('The deposit must be a number, zero or more.');
            }
            $deposit = round((float) $deposit, 2);
        } else {
            $deposit = null;
        }
        $email = self::cut($in['tenant_email'] ?? null, 160);
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('The email address does not look right.');
        }

        return [
            'listing_id'   => !empty($in['listing_id']) ? (int) $in['listing_id'] : null,
            'unit_label'   => $unit,
            'tenant_name'  => $name,
            'tenant_phone' => self::cut($in['tenant_phone'] ?? null, 40),
            'tenant_email' => $email,
            'start_date'   => $start->format('Y-m-d'),
            'end_date'     => $end->format('Y-m-d'),
            'monthly_rent' => round((float) $rent, 2),
            'due_day'      => (int) $day,
            'deposit'      => $deposit,
            'agent'        => self::cut($in['agent'] ?? null, 160),
            'take_note'    => self::cut($in['take_note'] ?? null, 60),
            'ezee_res'     => self::cut($in['ezee_res'] ?? null, 40),
            'ezee_folio'   => self::cut($in['ezee_folio'] ?? null, 40),
            'remarks'      => self::cut($in['remarks'] ?? null, 4000),
        ];
    }

    /** A typed date: 2026-12-04, 4/12/2026, 04-12-26 or "4 Dec 2026". Day comes before month. */
    public static function day($v): ?Carbon
    {
        $v = trim((string) (is_scalar($v) ? $v : ''));
        if ($v === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2}|\d{4})$/', $v, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $y += $y < 100 ? 2000 : 0;
        } elseif (preg_match('/^(\d{1,2})\s+([A-Za-z]{3,9})\.?,?\s+(\d{4})$/', $v, $m)) {
            $mo = array_search(strtolower(substr($m[2], 0, 3)), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
            if ($mo === false) {
                return null;
            }
            [$d, $mo, $y] = [(int) $m[1], $mo + 1, (int) $m[3]];
        } else {
            return null;
        }
        if ($y < 2000 || $y > 2100 || !checkdate($mo, $d, $y)) {
            return null;
        }

        return Carbon::create($y, $mo, $d, 0, 0, 0);
    }

    /** Trim, drop control characters, cut to the column's size; an empty entry is null. */
    private static function cut($v, int $max): ?string
    {
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', trim((string) (is_scalar($v) ? $v : '')));

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    /** The audit trail. A failed log line is reported and never stops the work. */
    public static function log(RentalTenancy $t, string $title, array $data): void
    {
        try {
            DataLog::create([
                'related_id' => $t->id,
                'title'      => mb_substr($title, 0, 190),
                'data'       => json_encode($data + ['tenancy' => $t->id, 'unit' => $t->unit_label]),
                'status'     => 1,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
