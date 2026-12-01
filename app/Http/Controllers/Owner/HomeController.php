<?php

namespace App\Http\Controllers\Owner;

use App\Booking;
use App\Http\Controllers\Controller;
use App\Listing;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $authId      = Auth::user()->id;
        $allListings = Listing::withArchived()->where('user_id', $authId)->where('status', 1)->get();

        // Selected listing: only ever one of the owner's own units, whatever number the
        // address carries (1 Dec 2026). The ownership check used to run only when the unit
        // was found, and a plain lookup does not find an archived unit, so another owner's
        // archived unit (or a number with no unit) went through and its figures were shown.
        $asked = $request->input('listing_id');
        if ($asked !== null && !(is_scalar($asked) && ctype_digit((string) $asked))) {
            return back()->with('error', 'Access denied.');
        }
        $id = $asked !== null ? (int) $asked : ($allListings->first()->id ?? null);
        if ($id && !Listing::withArchived()->where('user_id', $authId)->whereKey($id)->exists()) {
            return back()->with('error', 'Access denied.');
        }
        // Looked up as before, so an owner's own archived unit shows the same figures it did.
        $listing = $id ? Listing::find($id) : null;

        return view('owner.home.index', self::metrics($listing, $id, $request->date) + [
            'allListings' => $allListings, 'layout' => 'owner.layout', 'formAction' => '/owner/dashboard',
        ]);
    }

    /**
     * Everything the dashboard shows for one unit and month. Shared with the
     * admin Unit report (12 Oct 2026), which runs it for any unit.
     *
     * @return array<string,mixed>
     */
    public static function metrics(?Listing $listing, $id, ?string $date): array
    {
        // Selected month (default = now)
        $selDate = $date
            ? Carbon::parse($date . '-01')
            : Carbon::now()->startOfMonth();

        $monthStart  = $selDate->copy()->startOfMonth()->toDateString();
        $monthEnd    = $selDate->copy()->endOfMonth()->toDateString();
        // Exclusive upper bound. Clipping a stay to endOfMonth loses its last
        // night whenever it runs into the following month.
        $monthEndEx  = $selDate->copy()->addMonth()->startOfMonth()->toDateString();
        $yearStart   = $selDate->copy()->startOfYear()->toDateString();
        $yearEnd     = $selDate->copy()->endOfYear()->addDay()->toDateString();
        $daysInMonth = $selDate->daysInMonth;

        // Defaults
        $bookingCount      = 0;
        $monthRevenue      = 0;
        $occupancy         = 0;
        $accumulatedSales  = 0;
        $avgDailyRate      = 0;
        $avgLengthOfStay   = 0;
        $sourceBreakdown   = [];
        $categoryBreakdown = [];
        $graphArray        = [];
        $graphavg          = [];

        // Pool profit sharing (ground rule 23): a pooled unit shows its pool's
        // figures and the owner's weighted share, not the unit's own bookings.
        $pool     = \App\Support\Pool::for($listing);
        $scopeIds = $pool ? $pool['listing_ids'] : [$id];
        $poolMonth = null;

        if ($id) {
            // Bookings overlapping selected month
            $monthBooks = Booking::whereIn('listing_id', $scopeIds)
                ->where('status', '>=', 5)
                ->where('check_out', '>', $monthStart)
                ->where('check_in', '<=', $monthEnd)
                ->get();

            // Booked days and revenue within the month window
            $bookedDays   = 0;
            $totalRevenue = 0;
            foreach ($monthBooks as $b) {
                $cin  = max($b->check_in, $monthStart);
                $cout = min($b->check_out, $monthEndEx);
                $n    = max(0, (int) Carbon::parse($cin)->diffInDays(Carbon::parse($cout)));
                $bookedDays   += $n;
                $totalRevenue += ($b->price_night ?? 0) * $n;
            }

            $bookingCount    = $monthBooks->count();
            $monthRevenue    = round($totalRevenue, 2);
            $unitDays        = $daysInMonth * ($pool ? $pool['units'] : 1);
            $occupancy       = $unitDays > 0 ? round(($bookedDays / $unitDays) * 100, 2) : 0;
            $avgDailyRate    = $bookedDays > 0 ? round($monthRevenue / $bookedDays, 2) : 0;
            $avgLengthOfStay = $bookingCount > 0 ? round($bookedDays / $bookingCount) : 0;

            if ($pool) {
                $poolMonth    = \App\Support\Pool::month($scopeIds, $monthStart, $monthEndEx);
                $monthRevenue = $poolMonth['base'];   // the pool's revenue: owners see pool totals (Sam, 8 Sep 2026)
            }

            // Accumulated sales: each month of the year up to and including the
            // selected one, measured the same way as the monthly revenue.
            for ($m = 1; $m <= $selDate->month; $m++) {
                $mDate  = $selDate->copy()->month($m)->startOfMonth();
                $mStart = $mDate->toDateString();
                $mEndEx = $mDate->copy()->addMonth()->startOfMonth()->toDateString();

                if ($pool) {
                    $accumulatedSales += \App\Support\Pool::month($scopeIds, $mStart, $mEndEx)['base'];
                    continue;
                }
                $mBooks = Booking::where('listing_id', $id)
                    ->where('status', '>=', 5)
                    ->where('check_out', '>', $mStart)
                    ->where('check_in', '<', $mEndEx)
                    ->get();

                foreach ($mBooks as $b) {
                    $cin  = max($b->check_in, $mStart);
                    $cout = min($b->check_out, $mEndEx);
                    $n    = max(0, (int) Carbon::parse($cin)->diffInDays(Carbon::parse($cout)));
                    $accumulatedSales += ($b->price_night ?? 0) * $n;
                }
            }
            $accumulatedSales = round($accumulatedSales, 2);

            // Source breakdown (month), by canonical channel (App\Support\Channel):
            // "Booking.com" and "booking", "Walk In" and "Website", "CTrip" and
            // "Trip.com" are the same channel. Until 12 Oct 2026 this matched six
            // fixed spellings only, so most of a month's bookings fell out of the
            // chart and the shares did not add up to 100%.
            $total  = max($bookingCount, 1);
            $groups = $monthBooks->groupBy(fn ($b) => \App\Support\Channel::canonical($b->source))->map->count()->sortDesc();
            if ($groups->isEmpty()) {
                $groups = collect(['Airbnb' => 0, 'Website' => 0, 'Booking.com' => 0, 'Expedia' => 0, 'Agoda' => 0, 'Traveloka' => 0]);
            }
            foreach ($groups as $src => $cnt) {
                $sourceBreakdown[$src] = ['count' => $cnt, 'pct' => round($cnt / $total * 100, 2)];
            }

            // Category breakdown (month). A booking with no category is a
            // vacation stay, which is the default the booking forms apply.
            $knownCats = ['Vacation', 'Co-living', 'Event', 'Tours', 'Business', 'Others'];
            foreach ($knownCats as $cat) {
                $cnt = $monthBooks->filter(function ($b) use ($cat) {
                    $value = trim((string) ($b->category ?? ''));
                    // Bookings created from EZEE default to 'Accommodation',
                    // which is not one of the six the dashboard reports; those
                    // and uncategorised ones are the vacation stays production
                    // shows them as.
                    if ($value === '' || strcasecmp($value, 'Accommodation') === 0) {
                        return $cat === 'Vacation';
                    }
                    return strcasecmp($value, $cat) === 0;
                })->count();
                $categoryBreakdown[$cat] = ['count' => $cnt, 'pct' => round($cnt / $total * 100, 2)];
            }

            // 6-month trend ending at selected month
            for ($i = 5; $i >= 0; $i--) {
                $m      = $selDate->copy()->subMonths($i);
                $mStart = $m->copy()->startOfMonth()->toDateString();
                $mEnd   = $m->copy()->endOfMonth()->toDateString();
                $mEndEx = $m->copy()->addMonth()->startOfMonth()->toDateString();
                $mDays  = $m->daysInMonth;

                $mBooks = Booking::whereIn('listing_id', $scopeIds)
                    ->where('status', '>=', 5)
                    ->where('check_out', '>', $mStart)
                    ->where('check_in', '<=', $mEnd)
                    ->get();

                $mBooked = 0; $mRev = 0;
                foreach ($mBooks as $b) {
                    $cin  = max($b->check_in, $mStart);
                    $cout = min($b->check_out, $mEndEx);
                    $n    = max(0, (int) Carbon::parse($cin)->diffInDays(Carbon::parse($cout)));
                    $mBooked += $n;
                    $mRev    += ($b->price_night ?? 0) * $n;
                }

                $graphArray[] = [$m->format("M'y"), $mDays > 0 ? round(($mBooked / ($mDays * ($pool ? $pool['units'] : 1))) * 100, 2) : 0];
                $graphavg[]   = [$m->format("M'y"), $mBooked > 0 ? round($mRev / $mBooked, 2) : 0];
            }
        }

        return compact(
            'listing', 'id', 'selDate',
            'bookingCount', 'monthRevenue', 'occupancy',
            'accumulatedSales', 'avgDailyRate', 'avgLengthOfStay',
            'sourceBreakdown', 'categoryBreakdown',
            'graphArray', 'graphavg', 'pool', 'poolMonth'
        );
    }

    public function change_password()
    {
        $user_detail = User::where('id', Auth::user()->id)->first();
        return view('owner.home.profile', compact('user_detail'));
    }

    /**
     * An owner changes their own password, and nobody else's (1 Dec 2026).
     *
     * The account is always the signed-in one. The address used to carry an
     * account number and the code trusted it, so any owner could set anyone's
     * password, an admin's included; a number in the address is now ignored.
     * The current password is asked for, so an unlocked screen is not enough.
     */
    public function update(Request $request)
    {
        $user    = Auth::user();
        $current = (string) $request->input('current_password');
        $new     = (string) $request->input('password');

        if ($current === '' || !Hash::check($current, (string) $user->password)) {
            return back()->with('error', 'Your current password is not right. Please try again.');
        }
        if (mb_strlen($new) < 8 || mb_strlen($new) > 100) {
            return back()->with('error', 'The new password needs at least 8 characters.');
        }
        if ($new !== (string) $request->input('c_password')) {
            return back()->with('error', 'Both password & confirm password must be same!');
        }
        if ($new === $current) {
            return back()->with('error', 'The new password is the same as the current one. Please choose a different one.');
        }

        $user->forceFill(['password' => Hash::make($new)])->save();

        return back()->with('success', 'Password changed successfully!');
    }
}
