<?php

namespace App\Support;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyStamp;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Guest loyalty card, test version (Sam, 29 Nov 2026): 5 direct nights, then 1 free night.
 * Guide for staff: docs/LOYALTY.md. Numbers live in config/loyalty.php.
 *
 * What this class may and may not do:
 *  - It READS bookings, eZee records and listings. It never writes to them, so a reported
 *    month (ground rule 27) cannot be changed from here.
 *  - It writes only to the loyalty_* tables.
 *  - A card belongs to a mobile number. It is never joined to a guest profile and never
 *    renames one (ground rule 24 and the relay rule of 20 Oct 2026).
 *
 * A night counts when the stay is direct (Website), 1 to 6 nights, on a real unit, not
 * cancelled, has no eZee price discount, and the guest has checked out. Two rooms on the
 * same night are one stamp. Nights from before the card was made count up to four, so
 * nobody starts with a free night.
 *
 * The free night is keyed in eZee at the normal rate with no discount and settled as MOKA's
 * payment, so the owner is paid in full and the owner report needs no change (the report
 * takes rate × nights; a discount in eZee would cut the owner's income).
 */
class Loyalty
{
    /** Staff-facing refusal: the message is shown as it is. */
    public static function refuse(string $message): \DomainException
    {
        return new \DomainException($message);
    }

    public static function cfg(string $key)
    {
        return config('loyalty.' . $key);
    }

    /** The card is switched on from the Loyalty page. Off: no counting, and guest links show "not available". */
    public static function on(): bool
    {
        return AppSettings::get('loyalty.on') === '1';
    }

    public static function turn(bool $on, ?int $userId): void
    {
        AppSettings::set('loyalty.on', $on ? '1' : '0');
        self::log(null, $on ? 'switched on' : 'switched off', null, $userId);
    }

    /* ───────────────────────── Reading the stays ───────────────────────── */

    /**
     * eZee stays with their Homemoka booking and unit, read only.
     * $from: stays that end after this day. $ezeeIds: only these eZee records.
     */
    public static function stays(?string $from = null, ?array $ezeeIds = null, ?string $res = null): Collection
    {
        $q = DB::table('ezee_bookings as e')
            ->leftJoin('bookings as b', 'b.id', '=', 'e.book_id')
            ->leftJoin('listings as l', 'l.id', '=', 'b.listing_id')
            ->where('e.status', '<>', 1)
            ->select(
                'e.id as ezee_id', 'e.SubBookingId as res', 'e.Start as start', 'e.End as end', 'e.TotalDiscount as discount',
                'e.ezee_current_status as cur', 'e.Mobile as mobile_raw', 'e.Country as country', 'e.FirstName as first', 'e.LastName as last',
                'e.Source as ezee_source', 'b.id as booking_id', 'b.status as booking_status', 'b.source as source', 'b.price_night as rate', 'l.name as unit'
            );
        if ($from !== null) {
            $q->where('e.End', '>', $from);
        }
        if ($ezeeIds !== null) {
            $q->whereIn('e.id', $ezeeIds ?: [0]);
        }
        if ($res !== null) {
            $q->where(fn ($w) => $w->where('e.SubBookingId', $res)->orWhere('e.SubBookingId', 'like', $res . '-%'));
        }

        return $q->orderBy('e.End')->orderBy('e.id')->get()->map(function ($r) {
            $r->start  = substr((string) $r->start, 0, 10);
            $r->end    = substr((string) $r->end, 0, 10);
            $r->nights = self::validDate($r->start) && self::validDate($r->end)
                ? (int) round((strtotime($r->end) - strtotime($r->start)) / 86400) : 0;
            $r->rate     = round((float) $r->rate, 2);
            $r->discount = (float) $r->discount;
            $r->source   = (string) ($r->source ?: $r->ezee_source);
            $r->direct   = Channel::isDirect($r->source);
            $r->unit     = (string) $r->unit;
            $r->first    = trim((string) $r->first);
            $r->last     = trim((string) $r->last);
            $digits      = Guests::normalisePhone($r->mobile_raw);
            // A booking site's relay number is not the guest's: it never finds a card.
            $r->mobile   = ($digits && !Guests::isGenericPhone($digits)) ? Guests::e164($r->mobile_raw, $r->country) : null;

            return $r;
        });
    }

    private static function validDate(string $d): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
    }

    /**
     * Why a stay does not count, in words staff can read; null when it counts.
     * $booked = true leaves out the "has the guest checked out" tests: used for the free
     * night itself and for "did the guest book again".
     */
    public static function reason(object $s, ?string $today = null, bool $booked = false): ?string
    {
        $today = $today ?: date('Y-m-d');
        if (!$s->booking_id) {
            return 'This stay is not on a unit in Homemoka yet. Try again after the next sync.';
        }
        if ((int) $s->booking_status < 5) {
            return 'The booking is cancelled.';
        }
        if (!$s->direct) {
            return 'Not a direct booking (' . (Channel::canonical($s->source) ?: 'no source') . ').';
        }
        if (stripos($s->unit, 'extra room') !== false || stripos($s->unit, 'company') !== false) {
            return 'The stay is on an Extra Room (a no-show or a company stay).';
        }
        if ($s->nights < 1 || $s->nights > (int) self::cfg('max_stay_nights')) {
            return 'Not a daily stay (' . $s->nights . ' nights). The card is for stays of 1 to ' . self::cfg('max_stay_nights') . ' nights.';
        }
        if ($s->discount < 0) {
            return 'Booked with a discount in eZee (RM ' . number_format(-$s->discount, 2) . ').';
        }
        $cur = (string) $s->cur;
        if (in_array($cur, ['No Show', 'Cancel', 'Cancelled', 'Void', 'Voided'], true)) {
            return 'eZee says: ' . $cur . '.';
        }
        if (!$booked) {
            if ($s->end > $today) {
                return 'The guest has not checked out yet. Stamps appear after check-out.';
            }
            if ($cur === 'Confirmed Reservation') {
                return 'eZee shows no check-in for this stay.';
            }
        }

        return null;
    }

    /** The peak reason for a night, or null. A free night cannot be used on a peak night. */
    public static function isPeak(string $night): ?string
    {
        foreach ((array) self::cfg('peak') as [$from, $to, $why]) {
            if ($night >= $from && $night <= $to) {
                return $why;
            }
        }

        return null;
    }

    /** The nights of a stay, as dates: check-in day up to the day before check-out. */
    public static function nightsOf(object $s): array
    {
        $out = [];
        for ($i = 0; $i < $s->nights; $i++) {
            $out[] = date('Y-m-d', strtotime($s->start . ' +' . $i . ' day'));
        }

        return $out;
    }

    /* ───────────────────────── Counting ───────────────────────── */

    /**
     * Count one card's stamps again from the stays. Safe to run any number of times.
     * Once the free night is earned the stamps are frozen: nothing is recounted.
     */
    public static function recount(LoyaltyCard $card, ?Collection $stays = null, ?string $today = null): int
    {
        $today = $today ?: date('Y-m-d');
        $need  = (int) self::cfg('need');

        $reward = LoyaltyReward::where('card_id', $card->id)->first();
        if ($reward) {
            self::expire($reward, $today);

            return $need;
        }
        if ($card->status !== 'active') {
            return (int) LoyaltyStamp::where('card_id', $card->id)->sum('counted');
        }

        $from     = $card->count_from->toDateString();
        $existing = LoyaltyStamp::where('card_id', $card->id)->get()->keyBy('ezee_booking_id');
        $staffIds = $existing->where('how', 'staff')->keys()->map(fn ($k) => (int) $k)->all();
        $stays    = $stays ?? self::stays($from);

        // Stays staff added by RES may sit outside the batch that was read: fetch those by id.
        $missing = array_diff($staffIds, $stays->pluck('ezee_id')->map(fn ($k) => (int) $k)->all());
        if ($missing) {
            $stays = $stays->concat(self::stays(null, array_values($missing)));
        }

        $mine = $stays->filter(fn ($s) => ($s->mobile === $card->phone_e164 || in_array((int) $s->ezee_id, $staffIds, true))
                && $s->end > $from && self::reason($s, $today) === null)
            ->sortBy([['end', 'asc'], ['start', 'asc'], ['ezee_id', 'asc']])->values();

        // A stay already on another card stays there.
        $taken = LoyaltyStamp::whereIn('ezee_booking_id', $mine->pluck('ezee_id')->all() ?: [0])
            ->where('card_id', '<>', $card->id)->pluck('ezee_booking_id')->map(fn ($k) => (int) $k)->all();

        $joined = $card->joined_at->toDateString();
        $seen   = [];   // night => room rate, one stamp a night however many rooms
        $past   = 0;
        $rows   = [];
        foreach ($mine as $s) {
            if (in_array((int) $s->ezee_id, $taken, true)) {
                continue;
            }
            $counted = 0;
            foreach (self::nightsOf($s) as $night) {
                if (count($seen) >= $need) {
                    break;
                }
                if (isset($seen[$night])) {
                    continue;
                }
                $isPast = $night < $joined;
                if ($isPast && $past >= (int) self::cfg('head_start_max')) {
                    continue;
                }
                $seen[$night] = $s->rate;
                $counted++;
                $past += $isPast ? 1 : 0;
            }
            $rows[(int) $s->ezee_id] = [$s, $counted];
        }

        DB::transaction(function () use ($card, $rows, $existing, $seen, $need, $today) {
            foreach ($rows as $ezeeId => [$s, $counted]) {
                $old = $existing->get($ezeeId);
                if (!$old && $counted === 0) {
                    continue;   // a stay that adds no stamp is not written
                }
                $data = [
                    'booking_id' => $s->booking_id, 'res' => (string) $s->res, 'unit' => $s->unit, 'check_in' => $s->start,
                    'check_out' => $s->end, 'nights' => $s->nights, 'counted' => $counted, 'rate' => $s->rate,
                ];
                if ($old) {
                    $old->update($data);
                } else {
                    LoyaltyStamp::create($data + ['card_id' => $card->id, 'ezee_booking_id' => $ezeeId, 'how' => 'auto']);
                }
            }
            foreach ($existing as $ezeeId => $old) {
                if (isset($rows[(int) $ezeeId])) {
                    continue;
                }
                // The stay no longer counts (cancelled, changed in eZee). A stay staff added is kept, with no stamps.
                $old->how === 'staff' ? $old->update(['counted' => 0]) : $old->delete();
            }
            if (count($seen) >= $need) {
                $cap = round(array_sum($seen) / count($seen), 2);
                LoyaltyReward::create([
                    'card_id' => $card->id, 'status' => 'ready', 'earned_at' => now(), 'value_cap' => $cap,
                    'use_by'  => Carbon::parse($today)->addMonthsNoOverflow((int) self::cfg('use_within_months'))->toDateString(),
                ]);
                self::log($card->id, 'free night earned', 'Worth up to RM ' . number_format($cap, 2), null);
            }
            $card->update(['counted_at' => now()]);
        });

        return min($need, count($seen));
    }

    /** The daily count: every open card that has not earned its free night yet. */
    public static function recountAll(?string $today = null): array
    {
        $today = $today ?: date('Y-m-d');
        if (!self::on()) {
            return ['on' => false, 'cards' => 0, 'earned' => 0];
        }
        foreach (LoyaltyReward::where('status', 'ready')->get() as $r) {
            self::expire($r, $today);
        }
        $cards = LoyaltyCard::where('status', 'active')->whereNotIn('id', LoyaltyReward::pluck('card_id'))->get();
        if ($cards->isEmpty()) {
            return ['on' => true, 'cards' => 0, 'earned' => 0];
        }
        $stays  = self::stays($cards->min('count_from')->toDateString());
        $before = LoyaltyReward::count();
        $failed = 0;
        foreach ($cards as $card) {
            try {
                self::recount($card, $stays, $today);
            } catch (\Throwable $e) {   // one card must never stop the others
                $failed++;
                report($e);
            }
        }

        return ['on' => true, 'cards' => $cards->count(), 'earned' => LoyaltyReward::count() - $before, 'failed' => $failed];
    }

    private static function expire(LoyaltyReward $reward, string $today): void
    {
        if ($reward->status === 'ready' && $reward->use_by->toDateString() < $today) {
            $reward->update(['status' => 'expired']);
            self::log($reward->card_id, 'free night expired', 'Not used by ' . $reward->use_by->format('j M Y'), null);
        }
    }

    /* ───────────────────────── Cards ───────────────────────── */

    /** The clean mobile for a card, or a refusal staff can read. */
    public static function cleanPhone(?string $typed): string
    {
        $digits = Guests::normalisePhone($typed);
        $e164   = Guests::e164($typed);
        if (!$digits || !$e164 || Guests::isGenericPhone($digits)) {
            throw self::refuse('Please enter the guest\'s own mobile number, for example 012-345 6789. Add the country code for a number from outside Malaysia (+65 …).');
        }

        return $e164;
    }

    public static function find(?string $typed): ?LoyaltyCard
    {
        $e164 = Guests::e164($typed);

        return $e164 ? LoyaltyCard::where('phone_e164', $e164)->first() : null;
    }

    public static function openCards(): int
    {
        return LoyaltyCard::where('status', 'active')->count();
    }

    public static function createCard(string $phone, string $name, ?int $userId, string $origin = 'staff', ?string $today = null): LoyaltyCard
    {
        $today = $today ?: date('Y-m-d');
        $e164  = self::cleanPhone($phone);
        $name  = trim(preg_replace('/\s+/', ' ', Guests::cleanName($name)));
        if (mb_strlen($name) < 2) {
            throw self::refuse('Please enter the guest\'s name as on the booking.');
        }
        if ($old = LoyaltyCard::where('phone_e164', $e164)->first()) {
            throw self::refuse('This mobile number already has a card' . ($old->status === 'closed' ? ' (closed).' : '.'));
        }
        if (self::openCards() >= (int) self::cfg('max_cards')) {
            throw self::refuse('The test is limited to ' . self::cfg('max_cards') . ' open cards. Close one before adding another.');
        }

        $card = LoyaltyCard::create([
            'token'      => Str::lower(Str::random(32)),
            'phone_e164' => $e164,
            'first_name' => mb_convert_case(mb_strtolower(explode(' ', $name)[0]), MB_CASE_TITLE),
            'full_name'  => $name,
            'status'     => 'active',
            'count_from' => Carbon::parse($today)->subMonthsNoOverflow((int) self::cfg('look_back_months'))->toDateString(),
            'joined_at'  => Carbon::parse($today . ' ' . date('H:i:s')),
            'origin'     => $origin,
            'created_by' => $userId,
        ]);
        self::log($card->id, 'card made', $origin === 'test' ? 'Drawn for the test group' : 'Made by staff', $userId);

        return $card;
    }

    public static function close(LoyaltyCard $card, string $reason, ?int $userId): void
    {
        $card->update(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $userId, 'closed_reason' => mb_substr(trim($reason), 0, 255)]);
        LoyaltyReward::where('card_id', $card->id)->where('status', 'ready')->update(['status' => 'cancelled']);
        self::log($card->id, 'card closed', $reason, $userId);
    }

    /** How many of the five circles are filled. */
    public static function filled(LoyaltyCard $card): int
    {
        if (LoyaltyReward::where('card_id', $card->id)->exists()) {
            return (int) self::cfg('need');
        }

        return min((int) self::cfg('need'), (int) LoyaltyStamp::where('card_id', $card->id)->sum('counted'));
    }

    /** The WhatsApp message staff copy for the guest. */
    public static function message(LoyaltyCard $card): string
    {
        $need   = (int) self::cfg('need');
        $filled = self::filled($card);
        $hello  = "Hi {$card->first_name}, thank you for staying with MOKA.\n\nHere is your MOKA card:\n" . $card->url() . "\n\n";
        $stop   = ' If you prefer not to get messages about the card, tell us and we will stop.';
        if ($filled >= $need) {
            return $hello . 'Your card is full: your free night is ready. Reply to this message with your dates and we will book it for you.' . $stop;
        }
        $have = $filled > 0 ? "You already have {$filled} of {$need} stamps." : "Collect {$need} stamps for a free night.";

        return $hello . $have . " Every night you book directly with us adds a stamp, and {$need} stamps give you 1 free night.\n\n"
            . 'To book, just reply to this message.' . $stop;
    }

    /* ───────────────────────── Staff actions ───────────────────────── */

    private static function stayOrRefuse(int $ezeeId): object
    {
        $s = self::stays(null, [$ezeeId])->first();
        if (!$s) {
            throw self::refuse('That stay was not found.');
        }

        return $s;
    }

    /** The mobile on the booking is not the card's: a sentence for staff, or null when it is the same number. */
    public static function mobileDoubt(LoyaltyCard $card, object $s): ?string
    {
        if ($s->mobile === $card->phone_e164) {
            return null;
        }

        return $s->mobile ? 'The mobile on the booking is a different number.' : 'The booking has no usable mobile number.';
    }

    /** The guest name on the booking shares no word with the name on the card: a sentence for staff, or null. */
    public static function nameDoubt(LoyaltyCard $card, object $s): ?string
    {
        $holder = (object) ['name' => $card->full_name, 'last_name' => ''];

        return Guests::sameName($holder, $s->first, $s->last)
            ? null : 'The guest name on the booking (' . trim($s->first . ' ' . $s->last) . ') is not the name on the card.';
    }

    /**
     * Staff add a stay to a card by its eZee record, for a booking keyed without the mobile.
     * A stay under a different mobile or a different name needs a manager and a reason.
     */
    public static function addStay(LoyaltyCard $card, int $ezeeId, ?int $userId, ?string $managerReason = null): void
    {
        if ($card->status !== 'active') {
            throw self::refuse('This card is closed.');
        }
        if (LoyaltyReward::where('card_id', $card->id)->exists()) {
            throw self::refuse('This card is already full.');
        }
        $s = self::stayOrRefuse($ezeeId);
        if ($why = self::reason($s)) {
            throw self::refuse('This stay cannot be added. ' . $why);
        }
        if ($s->end <= $card->count_from->toDateString()) {
            throw self::refuse('This stay is too old to count (before ' . $card->count_from->format('j M Y') . ').');
        }
        if ($on = LoyaltyStamp::where('ezee_booking_id', $ezeeId)->first()) {
            throw self::refuse((int) $on->card_id === (int) $card->id ? 'This stay is already on the card.' : 'This stay is already on another card.');
        }
        if ($s->mobile === $card->phone_e164) {
            self::recount($card);
            throw self::refuse('This stay has the card\'s mobile, so it is counted by itself. The card has been counted again.');
        }
        if ($s->mobile && LoyaltyCard::where('phone_e164', $s->mobile)->exists()) {
            throw self::refuse('This stay belongs to another card (the mobile on the booking has its own card).');
        }
        // A booking keyed without the mobile is the normal case here; then the name must be the card's.
        $doubts = array_filter([$s->mobile ? self::mobileDoubt($card, $s) : null, self::nameDoubt($card, $s)]);
        if ($doubts && !$managerReason) {
            throw self::refuse(implode(' ', $doubts) . ' A manager can add it with a reason.');
        }

        LoyaltyStamp::create([
            'card_id' => $card->id, 'ezee_booking_id' => $ezeeId, 'booking_id' => $s->booking_id, 'res' => (string) $s->res, 'unit' => $s->unit,
            'check_in' => $s->start, 'check_out' => $s->end, 'nights' => $s->nights, 'counted' => 0, 'rate' => $s->rate,
            'how' => 'staff', 'added_by' => $userId, 'note' => $managerReason ? mb_substr($managerReason, 0, 255) : null,
        ]);
        self::log($card->id, 'stay added by staff', $s->res . ' ' . $s->unit . ' ' . $s->start . ' to ' . $s->end . ($managerReason ? ' | manager: ' . $managerReason : ''), $userId);
        self::recount($card);
    }

    /** Remove a stay staff added by mistake. Stays counted by mobile cannot be removed here. */
    public static function removeStay(LoyaltyCard $card, int $stampId, ?int $userId): void
    {
        if (LoyaltyReward::where('card_id', $card->id)->exists()) {
            throw self::refuse('The card is full; its stamps are fixed.');
        }
        $stamp = LoyaltyStamp::where('card_id', $card->id)->where('id', $stampId)->where('how', 'staff')->first();
        if (!$stamp) {
            throw self::refuse('Only a stay that staff added can be removed.');
        }
        self::log($card->id, 'stay removed by staff', $stamp->res . ' ' . $stamp->unit, $userId);
        $stamp->delete();
        self::recount($card);
    }

    /**
     * Record the free night against the booking the front desk keyed in eZee.
     * Refused when the booking carries a discount (the owner would be short), when the night
     * is a peak night, or when the stay is not the card holder's (a manager may confirm that).
     */
    public static function redeem(LoyaltyCard $card, int $ezeeId, string $night, ?int $userId, ?string $managerReason = null, ?string $today = null): LoyaltyReward
    {
        $today  = $today ?: date('Y-m-d');
        $reward = LoyaltyReward::where('card_id', $card->id)->first();
        if ($reward) {
            self::expire($reward, $today);
        }
        if ($card->status !== 'active' || !$reward || $reward->status !== 'ready') {
            throw self::refuse('This card has no free night ready to use.');
        }
        $s = self::stayOrRefuse($ezeeId);
        if ($s->discount < 0) {
            throw self::refuse('This booking has a discount in eZee (RM ' . number_format(-$s->discount, 2) . '). A free night must be keyed at the normal rate with no discount, or the owner is paid less. Ask the front desk to correct it in eZee, then try again after the next sync.');
        }
        if ($why = self::reason($s, $today, true)) {
            throw self::refuse('The free night cannot be used on this stay. ' . $why);
        }
        if (!in_array($night, self::nightsOf($s), true)) {
            throw self::refuse('Please choose a night of this stay.');
        }
        if ($peak = self::isPeak($night)) {
            throw self::refuse('A free night cannot be used on a peak night (' . Carbon::parse($night)->format('j M Y') . ': ' . $peak . ').');
        }
        if ($s->end < Carbon::parse($today)->subDays(31)->toDateString()) {
            throw self::refuse('This stay ended more than a month ago.');
        }
        if ($s->rate <= 0) {
            throw self::refuse('This booking has no room rate yet. Try again after the next sync.');
        }
        if (LoyaltyReward::where('ezee_booking_id', $ezeeId)->exists()) {
            throw self::refuse('A free night was already used on this stay.');
        }
        if (LoyaltyStamp::where('ezee_booking_id', $ezeeId)->where('counted', '>', 0)->exists()) {
            throw self::refuse('This stay earned stamps, so it cannot also be the free night.');
        }
        // The free night goes to a booking under the card's own mobile. Anything else needs a manager.
        $doubts = self::mobileDoubt($card, $s) ? array_filter([self::mobileDoubt($card, $s), self::nameDoubt($card, $s)]) : [];
        if ($doubts && !$managerReason) {
            throw self::refuse(implode(' ', $doubts) . ' The free night is only for the card holder. Key the guest\'s mobile in eZee, or ask a manager to confirm with a reason.');
        }

        $reward->update([
            'status' => 'used', 'ezee_booking_id' => $ezeeId, 'booking_id' => $s->booking_id, 'res' => (string) $s->res, 'unit' => $s->unit,
            'night' => $night, 'night_rate' => $s->rate, 'moka_pays' => round(min($s->rate, $reward->value_cap), 2),
            'used_by' => $userId, 'used_at' => now(), 'override_reason' => $doubts ? mb_substr((string) $managerReason, 0, 255) : null,
        ]);
        self::log($card->id, 'free night used', $s->res . ' ' . $s->unit . ', night of ' . $night . ', MOKA pays RM ' . number_format($reward->moka_pays, 2)
            . ($doubts ? ' | manager: ' . $managerReason : ''), $userId);

        return $reward;
    }

    /** Put a used free night back to ready (wrong stay picked). Not after Finance has recorded it. */
    public static function undoRedeem(LoyaltyReward $reward, ?int $userId): void
    {
        if ($reward->status !== 'used' || $reward->finance_at) {
            throw self::refuse('This free night cannot be undone' . ($reward->finance_at ? ': Finance has recorded it.' : '.'));
        }
        self::log($reward->card_id, 'free night undone', $reward->res . ' ' . $reward->unit, $userId);
        $reward->update([
            'status' => 'ready', 'ezee_booking_id' => null, 'booking_id' => null, 'res' => null, 'unit' => null, 'night' => null,
            'night_rate' => null, 'moka_pays' => null, 'used_by' => null, 'used_at' => null, 'override_reason' => null,
        ]);
    }

    /* ───────────────────────── The test group ───────────────────────── */

    /**
     * Who may be drawn: a Malaysian mobile with 3 or 4 direct daily nights in the last
     * 12 months, used under one guest name only, and no card yet.
     */
    public static function candidates(?string $today = null): Collection
    {
        $today  = $today ?: date('Y-m-d');
        $from   = Carbon::parse($today)->subMonthsNoOverflow((int) self::cfg('look_back_months'))->toDateString();
        $range  = (array) self::cfg('test_nights');
        $carded = LoyaltyCard::pluck('phone_e164')->flip();

        return self::stays($from)
            ->filter(fn ($s) => $s->mobile && self::reason($s, $today) === null)
            ->groupBy('mobile')
            ->map(function ($rows, $mobile) use ($range, $carded) {
                if (!preg_match('/^\+601\d{8,9}$/', $mobile) || $carded->has($mobile)) {
                    return null;
                }
                $nights = [];
                foreach ($rows as $s) {
                    foreach (self::nightsOf($s) as $n) {
                        $nights[$n] = 1;
                    }
                }
                if (count($nights) < min($range) || count($nights) > max($range)) {
                    return null;
                }
                $first  = $rows->first();
                $holder = (object) ['name' => $first->first, 'last_name' => $first->last];
                foreach ($rows as $s) {   // a number that books for different people is an agent or a company
                    if (!Guests::sameName($holder, $s->first, $s->last)) {
                        return null;
                    }
                }
                $last = $rows->sortBy('end')->last();

                return (object) [
                    'phone_e164' => $mobile, 'full_name' => trim($last->first . ' ' . $last->last), 'nights' => count($nights),
                    'visits' => $rows->map(fn ($s) => $s->start . '|' . $s->end)->unique()->count(), 'last_stay' => $last->end,
                ];
            })->filter()->values();
    }

    public static function drawn(): bool
    {
        return DB::table('loyalty_test_group')->exists();
    }

    /** Draw the test group once, by chance: some are invited and get a card, the rest are only compared. */
    public static function draw(?int $userId, ?string $today = null): array
    {
        $today = $today ?: date('Y-m-d');
        if (!self::on()) {
            throw self::refuse('Switch the card on first.');
        }
        if (self::drawn()) {
            throw self::refuse('The test group has already been drawn.');
        }
        $all = self::candidates($today)->shuffle()->values();
        if ($all->isEmpty()) {
            throw self::refuse('No guest is eligible yet.');
        }
        $room    = max(0, (int) self::cfg('max_cards') - self::openCards());
        $invites = min((int) self::cfg('test_invites'), $room, $all->count());
        $stays   = self::stays(Carbon::parse($today)->subMonthsNoOverflow((int) self::cfg('look_back_months'))->toDateString());
        $now     = now();

        DB::transaction(function () use ($all, $invites, $userId, $today, $stays, $now) {
            foreach ($all as $i => $c) {
                $card = null;
                if ($i < $invites) {
                    $card = self::createCard($c->phone_e164, $c->full_name, $userId, 'test', $today);
                    self::recount($card, $stays, $today);
                }
                DB::table('loyalty_test_group')->insert([
                    'phone_e164' => $c->phone_e164, 'first_name' => $card->first_name ?? '', 'nights' => $c->nights, 'visits' => $c->visits,
                    'last_stay' => $c->last_stay, 'side' => $card ? 'invite' : 'compare', 'card_id' => $card->id ?? null,
                    'drawn_at' => $now, 'drawn_by' => $userId, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        });
        self::log(null, 'test group drawn', $invites . ' invited, ' . ($all->count() - $invites) . ' to compare', $userId);

        return ['invited' => $invites, 'compare' => $all->count() - $invites];
    }

    /** The two sides of the test, side by side: who booked direct again since the draw. */
    public static function results(?string $today = null): ?array
    {
        $group = DB::table('loyalty_test_group')->get();
        if ($group->isEmpty()) {
            return null;
        }
        $drawnAt = Carbon::parse($group->min('drawn_at'));
        $since   = $drawnAt->toDateString();
        $back    = self::stays($since)
            ->filter(fn ($s) => $s->mobile && $s->start >= $since && self::reason($s, $today, true) === null)
            ->groupBy('mobile');

        $out = ['drawn_at' => $drawnAt, 'sides' => []];
        foreach (['invite' => 'Invited', 'compare' => 'Not invited'] as $side => $label) {
            $rows   = $group->where('side', $side);
            $came   = $rows->filter(fn ($g) => $back->has($g->phone_e164));
            $nights = $came->sum(fn ($g) => $back[$g->phone_e164]->sum('nights'));
            $out['sides'][$side] = [
                'label' => $label, 'guests' => $rows->count(), 'back' => $came->count(),
                'pct' => $rows->count() ? (int) round(100 * $came->count() / $rows->count()) : 0, 'nights' => $nights,
            ];
        }
        $cards   = LoyaltyCard::whereIn('id', $group->where('side', 'invite')->pluck('card_id')->filter())->get();
        $rewards = LoyaltyReward::whereIn('card_id', $cards->pluck('id'))->get();
        $out['cards'] = [
            'made' => $cards->count(), 'sent' => $cards->whereNotNull('message_copied_at')->count(), 'opened' => $cards->whereNotNull('opened_at')->count(),
            'closed' => $cards->where('status', 'closed')->count(), 'earned' => $rewards->count(), 'used' => $rewards->where('status', 'used')->count(),
            'cost' => round((float) $rewards->where('status', 'used')->sum('moka_pays'), 2),
        ];

        return $out;
    }

    /** Of the direct daily stays that checked out in the last N days, how many had a usable mobile keyed. */
    public static function mobileShare(int $days = 30, ?string $today = null): array
    {
        $today = $today ?: date('Y-m-d');
        $rows  = self::stays(Carbon::parse($today)->subDays($days)->toDateString())->filter(fn ($s) => self::reason($s, $today) === null);

        return ['stays' => $rows->count(), 'with' => $rows->whereNotNull('mobile')->count(),
            'pct' => $rows->count() ? (int) round(100 * $rows->whereNotNull('mobile')->count() / $rows->count()) : null];
    }

    public static function log(?int $cardId, string $action, ?string $detail, ?int $userId): void
    {
        DB::table('loyalty_log')->insert(['card_id' => $cardId, 'action' => $action, 'detail' => $detail, 'user_id' => $userId, 'created_at' => now()]);
    }
}
