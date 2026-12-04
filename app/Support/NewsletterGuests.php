<?php

namespace App\Support;

use App\Models\RefundRequest;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The one guest list (Sam, 27 Nov 2026), used by Sales > Newsletter lists and by the nightly
 * link to Brevo, so both always agree.
 */
class NewsletterGuests
{
    /** Website sign-ups count from this day: the 61 older ones (2020 to 2021) are not guests we know. */
    private const WEBSITE_SIGNUPS_FROM = '2026-11-27';

    /**
     * The building as a guest knows it: "Alinea by MOKA" is "Alinea", "Forum SOHO by MOKA" is
     * "Forum". Never a unit number. The same short names the earlier guests were loaded with,
     * so the list, the download and Brevo all say the same thing.
     */
    public static function building(string $name): string
    {
        $n = trim((string) preg_replace('/\s+by\s+MOKA$/i', '', trim($name)));

        return ['Forum SOHO' => 'Forum'][$n] ?? $n;
    }

    /**
     * One row per email address. A guest who ticked the offers box on the refund form (their
     * latest request), then anyone who signed up on the website, then the guests brought in from
     * the old Google refund form (table newsletter_guests), each only if not already there. A
     * guest who asked to stop is left out. No bank details: only who they are and where they
     * last stayed. 'stay' says how long ago that was, for sending in stages.
     */
    public static function list(): Collection
    {
        $rows = [];
        foreach (RefundRequest::where('marketing_opt_in', true)->orderBy('id')->get() as $r) {
            $email = strtolower(trim((string) $r->email));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $rows[$email] = [
                'name'     => (string) $r->name,
                'email'    => $email,
                'phone'    => (string) $r->phone,
                'building' => self::building((string) $r->property),
                'last_out' => $r->check_out ? $r->check_out->format('Y-m-d') : '',
                'source'   => 'Refund form',
                'joined'   => $rows[$email]['joined'] ?? $r->created_at->format('Y-m-d'),
            ];
        }
        // Sign-ups marked spam (the bot run of 2 to 4 Dec 2026, and anything the flood guard holds) never join the list.
        $signups = DB::table('subscribe')->where('created_at', '>=', self::WEBSITE_SIGNUPS_FROM)->orderBy('id');
        if (Schema::hasColumn('subscribe', 'spam')) {
            $signups->where('spam', 0);
        }
        foreach ($signups->get(['email', 'created_at']) as $s) {
            $email = strtolower(trim((string) $s->email));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || isset($rows[$email])) {
                continue;
            }
            $rows[$email] = ['name' => '', 'email' => $email, 'phone' => '', 'building' => '', 'last_out' => '', 'source' => 'Website sign-up', 'joined' => substr((string) $s->created_at, 0, 10)];
        }
        $stopped = [];
        if (Schema::hasTable('newsletter_guests')) {
            foreach (DB::table('newsletter_guests')->orderByDesc('last_check_out')->get() as $g) {
                $email = strtolower(trim((string) $g->email));
                if ($g->unsubscribed_at) {
                    $stopped[$email] = true;
                    continue;
                }
                if (isset($rows[$email])) {
                    continue;
                }
                $rows[$email] = ['name' => (string) $g->name, 'email' => $email, 'phone' => (string) $g->phone, 'building' => self::building((string) $g->building),
                    'last_out' => (string) $g->last_check_out, 'source' => (string) $g->source, 'joined' => substr((string) $g->created_at, 0, 10)];
            }
        }
        $today = now()->startOfDay();
        $stay  = function (string $date) use ($today): string {
            if ($date === '') {
                return 'Not known';
            }
            $months = Carbon::parse($date)->diffInDays($today) / 30.4;

            return $months <= 6 ? 'A: last 6 months' : ($months <= 12 ? 'B: 6 to 12 months' : ($months <= 24 ? 'C: 1 to 2 years' : ($months <= 36 ? 'D: 2 to 3 years' : 'E: over 3 years')));
        };

        return collect(array_values(array_diff_key($rows, $stopped)))->map(fn ($r) => $r + ['stay' => $stay($r['last_out'])])
            ->sortBy([['stay', 'asc'], ['last_out', 'desc']])->values();
    }
}
