<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyStamp;
use App\Support\Loyalty;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Operations > Loyalty cards (Sam, 29 Nov 2026). The test version: 30 invited guests,
 * 5 direct nights, then 1 free night that MOKA pays for. Guide: docs/LOYALTY.md.
 *
 * Three pages: the cards (find by mobile, copy the guest's message, add a stay, record a
 * free night), the test group (the draw and its result), and the free nights for Finance.
 * Every rule is in App\Support\Loyalty; this class only checks who may press what.
 */
class LoyaltyController extends Controller
{
    /** Run a staff action; a refusal comes back as a plain sentence on the page. */
    private function attempt(callable $do, string $done)
    {
        try {
            $do();
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $done);
    }

    public function index(Request $request)
    {
        abort_unless(admin_can('loyalty.view'), 403);

        $q     = trim((string) $request->q);
        $found = null;
        $cards = LoyaltyCard::with('reward')->withSum('stamps as filled', 'counted')->orderByDesc('id');
        if ($q !== '') {
            $found = Loyalty::find($q);
            $cards->where(fn ($w) => $w->where('id', $found->id ?? 0)->orWhere('full_name', 'like', '%' . str_replace(['%', '_'], '', $q) . '%'));
        }

        return view('admin.loyalty.index', [
            'on'     => Loyalty::on(),
            'q'      => $q,
            'cards'  => $cards->limit(200)->get(),
            'open'   => Loyalty::openCards(),
            'max'    => (int) Loyalty::cfg('max_cards'),
            'need'   => (int) Loyalty::cfg('need'),
            'ready'  => LoyaltyReward::where('status', 'ready')->count(),
            // Read from the stays, so kept for ten minutes: the page must not load the server on every click.
            'share'  => Cache::remember('loyalty.mobile_share', 600, fn () => Loyalty::mobileShare(30)),
        ]);
    }

    public function turn(Request $request)
    {
        abort_unless(admin_can('loyalty.override'), 403);
        $on = $request->boolean('on');
        Loyalty::turn($on, auth()->id());

        return back()->with('success', $on ? 'The loyalty card is switched on.' : 'The loyalty card is switched off. Guest links now show "not available".');
    }

    public function store(Request $request)
    {
        abort_unless(admin_can('loyalty.override'), 403);
        $in = $request->validate(['phone' => ['required', 'string', 'max:40'], 'name' => ['required', 'string', 'min:2', 'max:160']]);
        try {
            if (!Loyalty::on()) {
                throw Loyalty::refuse('The loyalty card is switched off. Switch it on first.');
            }
            $card = Loyalty::createCard($in['phone'], $in['name'], auth()->id());
            Loyalty::recount($card);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect('/admin/loyalty/cards/' . $card->id)->with('success', 'Card made. Copy the message and send it to the guest on WhatsApp.');
    }

    public function show(Request $request, LoyaltyCard $card)
    {
        abort_unless(admin_can('loyalty.view'), 403);

        $res  = strtoupper(trim((string) $request->res));
        $rows = collect();
        if ($res !== '' && preg_match('/^[A-Z0-9-]{3,30}$/', $res)) {
            $rows = Loyalty::stays(null, null, $res)->take(20)->map(function ($s) use ($card) {
                $s->why_stamp = Loyalty::reason($s);
                $s->why_free  = Loyalty::reason($s, null, true);
                $s->mobile_doubt = Loyalty::mobileDoubt($card, $s);
                $s->name_doubt   = Loyalty::nameDoubt($card, $s);
                $s->night_list   = collect(Loyalty::nightsOf($s))->map(fn ($n) => ['date' => $n, 'peak' => Loyalty::isPeak($n)]);

                return $s;
            });
        }
        $log   = DB::table('loyalty_log')->where('card_id', $card->id)->orderByDesc('id')->limit(40)->get();
        $names = DB::table('users')->whereIn('id', $log->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return view('admin.loyalty.card', [
            'on'      => Loyalty::on(),
            'card'    => $card,
            'stamps'  => $card->stamps,
            'reward'  => $card->reward,
            'filled'  => Loyalty::filled($card),
            'need'    => (int) Loyalty::cfg('need'),
            'message' => Loyalty::message($card),
            'res'     => $res,
            'rows'    => $rows,
            'log'     => $log,
            'names'   => $names,
            'canManage'   => admin_can('loyalty.manage'),
            'canOverride' => admin_can('loyalty.override'),
        ]);
    }

    /** The message was copied for the guest: kept as "sent" for the test result. */
    public function copied(LoyaltyCard $card)
    {
        abort_unless(admin_can('loyalty.view'), 403);
        if (!$card->message_copied_at) {
            $card->update(['message_copied_at' => now()]);
            Loyalty::log($card->id, 'message copied', null, auth()->id());
        }

        return response()->json(['ok' => true]);
    }

    public function recount(LoyaltyCard $card)
    {
        abort_unless(admin_can('loyalty.manage'), 403);

        return $this->attempt(function () use ($card) {
            if (!Loyalty::on()) {
                throw Loyalty::refuse('The loyalty card is switched off.');
            }
            Loyalty::recount($card);
        }, 'Counted again from the stays.');
    }

    public function addStay(Request $request, LoyaltyCard $card)
    {
        abort_unless(admin_can('loyalty.manage'), 403);
        $in = $request->validate(['ezee_id' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:255']]);
        $reason = admin_can('loyalty.override') ? trim((string) ($in['reason'] ?? '')) : '';

        return $this->attempt(fn () => Loyalty::addStay($card, (int) $in['ezee_id'], auth()->id(), $reason !== '' ? $reason : null), 'Stay added to the card.');
    }

    public function removeStay(LoyaltyCard $card, $stamp)
    {
        abort_unless(admin_can('loyalty.manage'), 403);

        return $this->attempt(fn () => Loyalty::removeStay($card, (int) $stamp, auth()->id()), 'Stay removed from the card.');
    }

    public function redeem(Request $request, LoyaltyCard $card)
    {
        abort_unless(admin_can('loyalty.manage'), 403);
        $in = $request->validate([
            'ezee_id' => ['required', 'integer'], 'night' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:255'],
            'keyed'   => ['accepted'],
        ], ['keyed.accepted' => 'Tick the box to confirm how the night was keyed in eZee.']);
        $reason = admin_can('loyalty.override') ? trim((string) ($in['reason'] ?? '')) : '';

        return $this->attempt(fn () => Loyalty::redeem($card, (int) $in['ezee_id'], $in['night'], auth()->id(), $reason !== '' ? $reason : null),
            'Free night recorded. Finance will see it on the Free nights page.');
    }

    public function undo(LoyaltyCard $card)
    {
        abort_unless(admin_can('loyalty.override'), 403);

        return $this->attempt(function () use ($card) {
            $reward = $card->reward;
            if (!$reward) {
                throw Loyalty::refuse('This card has no free night.');
            }
            Loyalty::undoRedeem($reward, auth()->id());
        }, 'The free night is ready to use again.');
    }

    public function close(Request $request, LoyaltyCard $card)
    {
        abort_unless(admin_can('loyalty.override'), 403);
        $in = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        if ($card->status === 'closed') {
            return back()->with('error', 'This card is already closed.');
        }
        Loyalty::close($card, $in['reason'], auth()->id());

        return back()->with('success', 'Card closed. The guest\'s link now shows that the card is closed.');
    }

    /* ── The test group ── */

    public function test()
    {
        abort_unless(admin_can('loyalty.view'), 403);
        $drawn = Loyalty::drawn();

        return view('admin.loyalty.test', [
            'on'       => Loyalty::on(),
            'drawn'    => $drawn,
            'eligible' => $drawn ? null : Loyalty::candidates()->count(),
            'results'  => Loyalty::results(),
            'invites'  => (int) Loyalty::cfg('test_invites'),
            'room'     => max(0, (int) Loyalty::cfg('max_cards') - Loyalty::openCards()),
            'canDraw'  => admin_can('loyalty.override'),
        ]);
    }

    public function draw(Request $request)
    {
        abort_unless(admin_can('loyalty.override'), 403);
        $request->validate(['sure' => ['accepted']], ['sure.accepted' => 'Tick the box to confirm the draw. It can be done once only.']);
        try {
            $r = Loyalty::draw(auth()->id());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect('/admin/loyalty')->with('success', "Test group drawn: {$r['invited']} guests have a card, {$r['compare']} are kept only to compare. Nothing has been sent to anyone.");
    }

    /* ── Free nights, for Finance ── */

    private function freeNights(string $month)
    {
        $from = Carbon::parse($month . '-01');

        return LoyaltyReward::with('card')->where('status', 'used')
            ->whereBetween('night', [$from->toDateString(), $from->copy()->endOfMonth()->toDateString()])
            ->orderBy('night')->orderBy('id')->get();
    }

    private function month(Request $request): string
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->month) ? $request->month : date('Y-m');
    }

    public function free(Request $request)
    {
        abort_unless(admin_can('finance.view') || admin_can('loyalty.view'), 403);
        $month = $this->month($request);
        $rows  = $this->freeNights($month);
        $names = DB::table('users')->whereIn('id', $rows->pluck('used_by')->merge($rows->pluck('finance_by'))->filter()->unique())->pluck('name', 'id');

        return view('admin.loyalty.free', [
            'month'  => $month,
            'rows'   => $rows,
            'names'  => $names,
            'total'  => round((float) $rows->sum('moka_pays'), 2),
            'sst'    => (float) Loyalty::cfg('sst'),
            'ready'  => LoyaltyReward::with('card')->where('status', 'ready')->orderBy('use_by')->get(),
            'canRecord' => admin_can('finance.manage'),
        ]);
    }

    public function export(Request $request)
    {
        abort_unless(admin_can('finance.view'), 403);
        $month = $this->month($request);
        $rows  = $this->freeNights($month);
        $sst   = (float) Loyalty::cfg('sst');

        return response()->streamDownload(function () use ($rows, $sst) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Free night', 'Unit', 'RES', 'Booking Id', 'Guest', 'Card mobile', 'Room rate (RM)', 'MOKA pays (RM)', 'SST on that (RM)', 'Guest pays the rest (RM)', 'Recorded on', 'Finance recorded']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->night->toDateString(), $r->unit, $r->res, $r->booking_id, $r->card->first_name ?? '', $r->card ? $r->card->maskedPhone() : '',
                    number_format($r->night_rate, 2, '.', ''), number_format($r->moka_pays, 2, '.', ''), number_format($r->moka_pays * $sst, 2, '.', ''),
                    number_format(max(0, $r->night_rate - $r->moka_pays), 2, '.', ''), optional($r->used_at)->toDateString(), optional($r->finance_at)->toDateString(),
                ]);
            }
            fclose($out);
        }, 'loyalty-free-nights-' . $month . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function recorded(Request $request, LoyaltyReward $reward)
    {
        abort_unless(admin_can('finance.manage'), 403);
        if ($reward->status !== 'used') {
            return back()->with('error', 'This free night has not been used.');
        }
        $done = $request->boolean('done', true);
        $reward->update(['finance_at' => $done ? now() : null, 'finance_by' => $done ? auth()->id() : null]);
        Loyalty::log($reward->card_id, $done ? 'finance recorded' : 'finance record removed', 'RM ' . number_format($reward->moka_pays, 2), auth()->id());

        return back()->with('success', $done ? 'Marked as recorded.' : 'Mark removed.');
    }
}
