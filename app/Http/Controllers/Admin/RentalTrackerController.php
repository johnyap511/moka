<?php

namespace App\Http\Controllers\Admin;

use App\Booking;
use App\DataLog;
use App\Http\Controllers\Controller;
use App\Listing;
use App\Models\RentalPayment;
use App\Models\RentalTenancy;
use App\Support\RentalTracker;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Finance > Rental tracker (Sam, 4 Dec 2026), stage 1: the long-term tenant list and the
 * month-by-month payment grid that Finance kept in an Excel workbook. Guide: docs/RENTAL-TRACKER.md.
 *
 * Every rule is in App\Support\RentalTracker; this class only checks who may press what.
 * rentals.view opens the pages, rentals.manage keys anything in. Nothing here changes a booking.
 */
class RentalTrackerController extends Controller
{
    private const LOG_TITLES = ['Tenancy added', 'Tenancy edited', 'Tenancy closed', 'Tenancy reopened', 'Rent payment recorded', 'Rent payment voided'];

    public function __construct()
    {
        $this->middleware(fn ($request, $next) => admin_can('rentals.view') ? $next($request) : abort(403));
    }

    /** Run a staff action; a refusal comes back as a plain sentence on the page. */
    private function attempt(callable $do, string $done)
    {
        try {
            $back = $do();
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return ($back ?: back())->with('success', $done);
    }

    public function index(Request $request)
    {
        $today = Carbon::today();
        $q     = trim(self::text($request, 'q'));
        $show  = in_array(self::text($request, 'show'), ['all', 'closed'], true) ? self::text($request, 'show') : 'live';
        $year  = (int) (self::text($request, 'year') ?: $today->year);
        $year  = $year >= 2000 && $year <= 2100 ? $year : $today->year;

        $all   = RentalTenancy::orderBy('unit_label')->orderBy('start_date')->get();
        $board = RentalTracker::board($all, $today);

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[] = sprintf('%04d-%02d', $year, $m);
        }
        $needle = mb_strtolower($q);
        $rows   = [];
        foreach ($board['rows'] as $row) {
            $t = $row['t'];
            if ($show === 'live' && $row['status'] === 'closed') {
                continue;
            }
            if ($show === 'closed' && $row['status'] !== 'closed') {
                continue;
            }
            if ($needle !== '' && !str_contains(mb_strtolower($t->unit_label . ' ' . $t->tenant_name . ' ' . $t->take_note . ' ' . $t->agent . ' ' . $t->ezee_res), $needle)) {
                continue;
            }
            if ($t->start_date->year > $year || $t->end_date->year < $year) {
                continue;   // the tenancy does not touch this year
            }
            $rows[] = $row;
        }

        $years = $all->isEmpty() ? [$today->year] : range($all->min(fn ($t) => $t->start_date->year), max($today->year, $all->max(fn ($t) => $t->end_date->year)));

        return view('admin.rentals.index', [
            'board' => $board, 'rows' => $rows, 'months' => $months, 'year' => $year, 'years' => $years,
            'q' => $q, 'show' => $show, 'today' => $today, 'count' => $all->count(),
        ]);
    }

    public function create()
    {
        abort_unless(admin_can('rentals.manage'), 403);

        return view('admin.rentals.form', ['t' => new RentalTenancy(), 'units' => $this->units(), 'paid' => 0]);
    }

    public function store(Request $request)
    {
        abort_unless(admin_can('rentals.manage'), 403);

        return $this->attempt(function () use ($request) {
            $data = $this->withUnit(RentalTracker::clean($request->all()));
            $t    = RentalTenancy::create($data + ['origin' => 'keyed', 'created_by' => Auth::id(), 'updated_by' => Auth::id()]);
            RentalTracker::log($t, 'Tenancy added', ['start' => $data['start_date'], 'end' => $data['end_date'], 'rent' => $data['monthly_rent'], 'due_day' => $data['due_day'], 'by' => Auth::id()]);

            return redirect()->route('admin.rentals.show', $t);
        }, 'Tenancy added.');
    }

    public function show(Request $request, RentalTenancy $tenancy)
    {
        $today    = Carbon::today();
        $payments = $tenancy->payments()->with('creator')->orderBy('period')->orderBy('paid_on')->orderBy('id')->get();
        $ledger   = RentalTracker::ledger($tenancy, $payments, $today);

        // The month the payment form opens on: the one asked for, else the oldest month still owing.
        $pick = self::text($request, 'month');
        if (!isset($ledger['months'][$pick])) {
            $pick = '';
            foreach ($ledger['months'] as $ym => $m) {
                if (in_array($m['state'], ['overdue', 'soon', 'later'], true)) {
                    $pick = $ym;
                    break;
                }
            }
        }

        $bookings = collect();
        if ($tenancy->listing_id) {
            // For reference only: what Homemoka holds for this unit over the same dates. Read, never changed.
            $bookings = Booking::where('listing_id', $tenancy->listing_id)->where('status', '!=', 1)
                ->where('check_in', '<=', $tenancy->end_date->format('Y-m-d'))->where('check_out', '>', $tenancy->start_date->format('Y-m-d'))
                ->orderBy('check_in')->limit(80)
                ->get(['id', 'check_in', 'check_out', 'nights', 'price_night', 'price', 'source', 'folio_no', 'server_folio_no']);
        }

        return view('admin.rentals.show', [
            't' => $tenancy, 'ledger' => $ledger, 'payments' => $payments->groupBy(fn ($p) => $p->period->format('Y-m')),
            'status' => RentalTracker::status($tenancy, $today), 'pick' => $pick, 'today' => $today, 'bookings' => $bookings,
            'history' => DataLog::where('related_id', $tenancy->id)->whereIn('title', self::LOG_TITLES)->orderByDesc('id')->limit(40)->get(),
        ]);
    }

    public function edit(RentalTenancy $tenancy)
    {
        abort_unless(admin_can('rentals.manage'), 403);

        return view('admin.rentals.form', ['t' => $tenancy, 'units' => $this->units($tenancy->listing_id), 'paid' => $tenancy->livePayments()->count()]);
    }

    public function update(Request $request, RentalTenancy $tenancy)
    {
        abort_unless(admin_can('rentals.manage'), 403);

        return $this->attempt(function () use ($request, $tenancy) {
            $data = $this->withUnit(RentalTracker::clean($request->all()));
            // A payment must not be left hanging outside the new dates.
            $first = substr($data['start_date'], 0, 7);
            $last  = substr($data['end_date'], 0, 7);
            $stray = $tenancy->livePayments()->get(['period'])->filter(fn ($p) => $p->period->format('Y-m') < $first || $p->period->format('Y-m') > $last);
            if ($stray->isNotEmpty()) {
                throw new \DomainException('A payment is recorded for ' . $stray->first()->period->format('F Y') . ', which the new dates leave out. Void that payment first, or keep the dates.');
            }
            if ($tenancy->closed_on && $tenancy->closed_on->format('Y-m-d') < $data['start_date']) {
                throw new \DomainException('This tenancy is closed on ' . $tenancy->closed_on->format('j M Y') . ', before the new start date. Reopen it first.');
            }
            $tenancy->fill($data + ['updated_by' => Auth::id()]);
            $changed = [];
            foreach ($tenancy->getDirty() as $k => $new) {
                if ($k !== 'updated_by') {
                    $changed[$k] = ['from' => $tenancy->getRawOriginal($k), 'to' => $new];
                }
            }
            $tenancy->save();
            if ($changed) {
                RentalTracker::log($tenancy, 'Tenancy edited', ['changed' => $changed, 'by' => Auth::id()]);
            }

            return redirect()->route('admin.rentals.show', $tenancy);
        }, 'Tenancy saved.');
    }

    public function pay(Request $request, RentalTenancy $tenancy)
    {
        abort_unless(admin_can('rentals.manage'), 403);

        return $this->attempt(function () use ($request, $tenancy) {
            RentalTracker::pay($tenancy, self::text($request, 'month'), self::text($request, 'paid_on'), self::text($request, 'amount'),
                $request->only('method', 'reference', 'note'), Auth::id());

            return redirect()->route('admin.rentals.show', $tenancy);
        }, 'Payment recorded.');
    }

    public function voidPayment(Request $request, RentalPayment $payment)
    {
        abort_unless(admin_can('rentals.manage'), 403);

        return $this->attempt(fn () => RentalTracker::void($payment, self::text($request, 'reason'), Auth::id()),
            'Payment voided. It stays on file for the record.');
    }

    public function close(Request $request, RentalTenancy $tenancy)
    {
        abort_unless(admin_can('rentals.manage'), 403);

        return $this->attempt(fn () => RentalTracker::close($tenancy, self::text($request, 'left_on'), self::text($request, 'reason'), Auth::id()),
            'Tenancy closed. Months still unpaid before that day stay on the overdue list.');
    }

    public function reopen(RentalTenancy $tenancy)
    {
        abort_unless(admin_can('rentals.manage'), 403);

        return $this->attempt(fn () => RentalTracker::reopen($tenancy, Auth::id()), 'Tenancy reopened.');
    }

    /** One typed value as text. A list sent in its place (a tampered address) reads as empty, never as an error. */
    private static function text(Request $request, string $key): string
    {
        $v = $request->input($key);

        return is_scalar($v) ? (string) $v : '';
    }

    /** The unit picker: every live unit, plus the tenancy's own unit when it has been archived since. */
    private function units(?int $keep = null)
    {
        $units = Listing::orderBy('name')->get(['id', 'name']);
        if ($keep && !$units->contains('id', $keep)) {
            $own = Listing::withoutGlobalScope('notArchived')->find($keep, ['id', 'name']);
            if ($own) {
                $units->push($own);
            }
        }

        return $units;
    }

    /** A chosen unit must exist; its name becomes the label when staff typed none. */
    private function withUnit(array $data): array
    {
        if ($data['listing_id']) {
            $unit = Listing::withoutGlobalScope('notArchived')->find($data['listing_id'], ['id', 'name']);
            if (!$unit) {
                throw new \DomainException('That unit is not in Homemoka. Choose it from the list again.');
            }
            $data['unit_label'] = $data['unit_label'] ?: mb_substr((string) $unit->name, 0, 160);
        }

        return $data;
    }
}
