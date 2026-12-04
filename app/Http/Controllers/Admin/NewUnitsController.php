<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Support\BooksSnapshot;
use App\Support\PortfolioAnalytics;
use App\Support\UnitLaunches;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Sales > New units (Sam, 4 Dec 2026): the signed-to-live record of each new unit.
 * A person types the date signed and the date live; first booking and weeks to 60%
 * occupancy are counted from the bookings. Open to the managers who see the Sales
 * section and to Business Development. Writes only to unit_launches.
 */
class NewUnitsController extends Controller
{
    public function __construct()
    {
        $this->middleware(fn ($request, $next) => admin_can('settings.view') || admin_can('reports.buildings') ? $next($request) : abort(403));
    }

    public function index(Request $request)
    {
        $today = now()->startOfDay();
        $show  = $request->input('show') === 'dismissed' ? 'dismissed' : 'open';
        $all   = DB::table('unit_launches')->where('status', 'open')->get();
        $rows  = $show === 'open' ? $all : DB::table('unit_launches')->where('status', 'dismissed')->get();

        // How the units still on the way are doing: nights sold of the last 28.
        $now = [];
        foreach ($rows as $u) {
            if ($show === 'open' && $u->listing_id && $u->live_on && !$u->reached_60_on) {
                try {
                    $now[$u->id] = UnitLaunches::figures((int) $u->listing_id, $u->signed_on, $u->live_on, $today);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
        // Newest first: by the latest date we hold for the unit.
        $rows = $rows->sortByDesc(fn ($u) => max((string) $u->live_on, (string) $u->signed_on, substr((string) $u->created_at, 0, 10)))->values();

        $names = Listing::withoutGlobalScope('notArchived')->whereIn('id', $rows->pluck('listing_id')->filter())->pluck('name', 'id');
        $taken = DB::table('unit_launches')->whereNotNull('listing_id')->pluck('listing_id')->flip();
        $free  = Listing::where('status', 1)->orderBy('name')->get(['id', 'name'])
            ->filter(fn ($l) => !isset($taken[$l->id]) && stripos($l->name, 'extra room') === false && stripos($l->name, 'company') === false)->values();
        $buildings = PortfolioAnalytics::properties()->keys()->merge($all->pluck('building'))->unique()->sort()->values();

        return view('admin.sales.new_units', [
            'rows' => $rows, 'show' => $show, 'today' => $today, 'now' => $now, 'names' => $names, 'free' => $free, 'buildings' => $buildings,
            'kpi' => UnitLaunches::summary($all, $today), 'dismissed' => DB::table('unit_launches')->where('status', 'dismissed')->count(),
            'drafts' => $all->filter(fn ($u) => !$u->confirmed_at)->count(),
        ]);
    }

    /** What a person may type, cleaned and cut to the columns' sizes. */
    private function clean(Request $request, ?int $ignoreId = null): array
    {
        $in = [
            'building'   => BooksSnapshot::fit($request->input('building'), 60),
            'unit'       => BooksSnapshot::fit($request->input('unit'), 60),
            'room_type'  => BooksSnapshot::fit($request->input('room_type'), 100),
            'signed_on'  => $request->input('signed_on') ?: null,
            'live_on'    => $request->input('live_on') ?: null,
            'listing_id' => $request->input('listing_id') ?: null,
            'note'       => trim((string) $request->input('note')) ?: null,
        ];
        $from = '2015-01-01'; $to = now()->addYears(2)->toDateString();
        Validator::make($in, [
            'building'   => 'required|string|max:60',
            'unit'       => 'required|string|max:60',
            'room_type'  => 'nullable|string|max:100',
            'signed_on'  => "nullable|date_format:Y-m-d|after_or_equal:$from|before_or_equal:$to",
            'live_on'    => "nullable|date_format:Y-m-d|after_or_equal:$from|before_or_equal:$to",
            'listing_id' => 'nullable|integer',
            'note'       => 'nullable|string|max:2000',
        ], [], ['signed_on' => 'date signed', 'live_on' => 'date live', 'listing_id' => 'listing'])->validate();

        if ($in['listing_id']) {
            $in['listing_id'] = (int) $in['listing_id'];
            $used = DB::table('unit_launches')->where('listing_id', $in['listing_id'])->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId))->exists();
            if ($used || !Listing::withoutGlobalScope('notArchived')->where('id', $in['listing_id'])->exists()) {
                throw ValidationException::withMessages(['listing_id' => $used ? 'That listing already has a record. Edit that one.' : 'That listing does not exist.']);
            }
        }

        return $in;
    }

    public function store(Request $request)
    {
        $in = $this->clean($request);
        // The same unit typed twice is one record.
        $key = UnitLaunches::key($in['building'], $in['unit']);
        foreach (DB::table('unit_launches')->get(['id', 'building', 'unit']) as $u) {
            if (UnitLaunches::key($u->building, $u->unit) === $key) {
                return back()->withInput()->with('error', $in['building'] . ' ' . $in['unit'] . ' already has a record. Edit that one.');
            }
        }
        $id = DB::table('unit_launches')->insertGetId($in + [
            'status' => 'open', 'origin' => 'staff', 'confirmed_at' => now(), 'confirmed_by' => auth()->id(),
            'created_by' => auth()->id(), 'updated_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->recountQuietly($id);

        return redirect('/admin/sales/new-units')->with('success', $in['building'] . ' ' . $in['unit'] . ' added.');
    }

    public function update(Request $request, $id)
    {
        $u = DB::table('unit_launches')->where('id', (int) $id)->first();
        abort_unless($u, 404);
        $in = $this->clean($request, (int) $u->id);

        DB::table('unit_launches')->where('id', $u->id)->update($in + [
            'confirmed_at' => now(), 'confirmed_by' => auth()->id(), 'updated_by' => auth()->id(), 'updated_at' => now(),
        ]);
        // The counted figures hang on the two dates and the listing: if any changed, count again from nothing.
        $changed = substr((string) $u->signed_on, 0, 10) !== (string) $in['signed_on'] || substr((string) $u->live_on, 0, 10) !== (string) $in['live_on'] || (int) $u->listing_id !== (int) $in['listing_id'];
        $this->recountQuietly((int) $u->id, $changed);
        \Log::info('New unit record saved', ['id' => $u->id, 'by' => auth()->id(), 'signed_on' => $in['signed_on'], 'live_on' => $in['live_on']]);

        return redirect('/admin/sales/new-units')->with('success', $in['building'] . ' ' . $in['unit'] . ' saved.');
    }

    /** Count again from the bookings, from nothing. */
    public function recount($id)
    {
        $u = DB::table('unit_launches')->where('id', (int) $id)->first();
        abort_unless($u, 404);
        $this->recountQuietly((int) $u->id, true);

        return back()->with('success', $u->building . ' ' . $u->unit . ' counted again from the bookings.');
    }

    /** Not a new unit (a test listing, an old unit re-created): hide it. Nothing is deleted. */
    public function dismiss(Request $request, $id)
    {
        $u = DB::table('unit_launches')->where('id', (int) $id)->first();
        abort_unless($u, 404);
        $to = $request->boolean('restore') ? 'open' : 'dismissed';
        DB::table('unit_launches')->where('id', $u->id)->update(['status' => $to, 'updated_by' => auth()->id(), 'updated_at' => now()]);
        \Log::info('New unit record ' . $to, ['id' => $u->id, 'by' => auth()->id()]);

        return back()->with('success', $u->building . ' ' . $u->unit . ($to === 'open' ? ' put back on the list.' : ' taken off the list. It is kept under "Not new units".'));
    }

    private function recountQuietly(int $id, bool $fresh = false): void
    {
        try {
            $u = DB::table('unit_launches')->where('id', $id)->first();
            if ($u && $u->listing_id) {
                UnitLaunches::count($u, null, $fresh);
            } elseif ($u && $fresh) {
                DB::table('unit_launches')->where('id', $id)->update(['first_booked_on' => null, 'first_stay_on' => null, 'reached_60_on' => null, 'weeks_to_60' => null, 'by_long_stay' => false]);
            }
        } catch (\Throwable $e) {
            report($e);   // the dates are saved; the daily count will try again
        }
    }
}
