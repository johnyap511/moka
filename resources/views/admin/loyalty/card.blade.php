@extends('admin.layout')
@section('title', 'Loyalty Card')
@section('page-title', 'Loyalty Card')

@section('content')
@php
    $state  = $reward->status ?? null;
    $open   = $card->status === 'active';
    $waTo   = ltrim($card->phone_e164, '+');
    $d      = fn ($date) => \Carbon\Carbon::parse($date)->format('j M Y');
@endphp

<div class="page-header">
    <div>
        <h1>{{ $card->full_name ?: $card->first_name }}</h1>
        <p>{{ $card->phone_e164 }} ·
            <span class="ly-dots">@for($i = 1; $i <= $need; $i++)<span class="ly-dot {{ $i <= $filled ? 'on' : '' }}"></span>@endfor<span class="ly-dot gift {{ $state ? 'on' : '' }}"></span></span>
            {{ $filled }} of {{ $need }} stamps ·
            @if(!$open)<span class="badge badge-gray">Closed</span>
            @elseif($state === 'ready')<span class="badge badge-orange">Free night ready</span>
            @elseif($state === 'used')<span class="badge badge-green">Free night used</span>
            @elseif($state === 'expired')<span class="badge badge-gray">Free night expired</span>
            @else<span class="badge badge-teal">Collecting</span>@endif
        </p>
    </div>
    <div class="ly-row">
        <a class="btn btn-secondary btn-sm" href="/admin/loyalty">All cards</a>
        @if($open && $on)<a class="btn btn-secondary btn-sm" href="{{ $card->url() }}" target="_blank" rel="noopener">See the guest's page</a>@endif
    </div>
</div>

@include('admin.loyalty._head', ['tab' => 'cards'])

@if(!$open)
<div class="alert alert-warning">This card was closed on {{ $card->closed_at ? $card->closed_at->format('j M Y') : '' }}: {{ $card->closed_reason }}</div>
@endif

<div class="ly-grid">
    {{-- 1. Send the card --}}
    <div class="card ly-pad">
        <h2 style="margin:0 0 6px;font-size:15px">1. Send the card to the guest</h2>
        <p class="ly-sub" style="margin-bottom:10px">Copy this message and send it from the front desk WhatsApp to {{ $card->phone_e164 }}. Send it once.
            {{ $card->message_copied_at ? 'Copied on ' . $card->message_copied_at->format('j M Y, g:i a') . '.' : 'Not sent yet.' }}
            {{ $card->opened_at ? 'The guest opened the card on ' . $card->opened_at->format('j M Y') . '.' : 'The guest has not opened the card yet.' }}</p>
        <textarea class="ly-msg" id="ly-msg" readonly>{{ $message }}</textarea>
        <div class="ly-row" style="margin-top:10px">
            <button type="button" class="btn btn-primary btn-sm" id="ly-copy" {{ $open ? '' : 'disabled' }}>Copy message</button>
            <a class="btn btn-secondary btn-sm" id="ly-wa" href="https://wa.me/{{ $waTo }}?text={{ rawurlencode($message) }}" target="_blank" rel="noopener">Open in WhatsApp</a>
            <span class="ly-ok" id="ly-copied" style="display:none;margin:0">Copied.</span>
        </div>
    </div>

    {{-- 2. The free night --}}
    <div class="card ly-pad">
        <h2 style="margin:0 0 6px;font-size:15px">2. The free night</h2>
        @if($state === 'ready')
            <div class="ly-num">RM {{ number_format($reward->value_cap, 2) }}</div>
            <p class="ly-sub" style="margin-bottom:10px">is the most MOKA pays for the room that night (the average rate of the five stamped nights). Use by {{ $reward->use_by->format('j M Y') }}. Not on peak nights.</p>
            <ol class="ly-steps">
                <li>Book the stay in eZee as a normal direct booking, with the guest's mobile.</li>
                <li>Key the free night at the <strong>normal rate, with no discount</strong>. A discount would cut the owner's income.</li>
                <li>Settle that night's room charge as <strong>MOKA Loyalty</strong>, not as guest money. The guest pays the cleaning fee and the deposit as usual, and any room rate above RM {{ number_format($reward->value_cap, 2) }}.</li>
                <li>After the next sync, find the booking below by its RES number and press "Use the free night here".</li>
            </ol>
        @elseif($state === 'used')
            <div class="ly-num">RM {{ number_format($reward->moka_pays, 2) }}</div>
            <p class="ly-sub">MOKA pays this for the night of {{ $reward->night->format('j M Y') }}, {{ $reward->unit }}, {{ $reward->res }} (room rate RM {{ number_format($reward->night_rate, 2) }}). Recorded {{ $reward->used_at->format('j M Y') }}.
                {{ $reward->finance_at ? 'Finance recorded it on ' . $reward->finance_at->format('j M Y') . '.' : 'Finance has not recorded it yet.' }}</p>
            @if($reward->override_reason)<p class="ly-why">Confirmed by a manager: {{ $reward->override_reason }}</p>@endif
            @if($canOverride && !$reward->finance_at)
            <form method="post" action="/admin/loyalty/cards/{{ $card->id }}/undo" onsubmit="return confirm('Undo this free night? It goes back to ready.')" style="margin-top:10px">@csrf<button class="btn btn-secondary btn-sm">Undo (wrong stay)</button></form>
            @endif
        @elseif($state === 'expired')
            <p class="ly-sub">The free night was not used by {{ $reward->use_by->format('j M Y') }} and has expired.</p>
        @elseif($state === 'cancelled')
            <p class="ly-sub">The free night was cancelled when the card was closed.</p>
        @else
            <p class="ly-sub">Not earned yet: {{ $need - $filled }} more {{ $need - $filled === 1 ? 'night' : 'nights' }} to go. Stamps appear by themselves each morning after the guest checks out, as long as the mobile is keyed in eZee.</p>
        @endif
    </div>
</div>

{{-- 3. Stays on the card --}}
<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h2>3. Stays on this card</h2>
        @if($canManage && $open && !$state)
        <form method="post" action="/admin/loyalty/cards/{{ $card->id }}/recount">@csrf<button class="btn btn-secondary btn-sm">Count again now</button></form>
        @endif
    </div>
    @if($stamps->isEmpty())
        <div class="empty-state"><p>No stays counted yet. Direct daily stays since {{ $card->count_from->format('j M Y') }} count once the guest has checked out.</p></div>
    @else
    <div class="table-wrap">
    <table class="ly-table" data-raw-dates>
        <thead><tr><th>Unit</th><th>RES</th><th>Stay</th><th>Stamps</th><th>Rate a night</th><th>How</th><th></th></tr></thead>
        <tbody>
        @foreach($stamps as $s)
        <tr>
            <td>{{ $s->unit }}</td>
            <td>@if($s->booking_id)<a href="/admin/book/{{ $s->booking_id }}/edit">{{ $s->res }}</a>@else{{ $s->res }}@endif</td>
            <td>{{ $s->check_in->format('j M') }} to {{ $s->check_out->format('j M Y') }} ({{ $s->nights }} {{ $s->nights === 1 ? 'night' : 'nights' }})</td>
            <td><strong>{{ $s->counted }}</strong>@if($s->counted < $s->nights)<div class="ly-sub">{{ $s->counted === 0 ? 'adds none' : 'not all nights' }}: same night as another room, the 4-stamp head start, or the card was full</div>@endif</td>
            <td>RM {{ number_format($s->rate, 2) }}</td>
            <td>{{ $s->how === 'staff' ? 'Added by staff' : 'By mobile' }}@if($s->note)<div class="ly-sub">{{ $s->note }}</div>@endif</td>
            <td>@if($s->how === 'staff' && $canManage && !$state)
                <form method="post" action="/admin/loyalty/cards/{{ $card->id }}/stays/{{ $s->id }}/remove" onsubmit="return confirm('Remove this stay from the card?')">@csrf<button class="btn btn-secondary btn-sm">Remove</button></form>
            @endif</td>
        </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
    <div class="ly-pad ly-sub" style="border-top:1px solid #f1f5f9">Counted {{ $card->counted_at ? $card->counted_at->format('j M Y, g:i a') : 'not yet' }}. A night counts when the stay is direct, 1 to 6 nights, has no discount, and the guest has checked out. Two rooms on the same night are one stamp.</div>
</div>

{{-- 4. Find a booking: add a stay, or use the free night --}}
@if($canManage && $open && $on && $state !== 'used' && $state !== 'expired')
<div class="card ly-pad" style="margin-bottom:16px" id="find">
    <h2 style="margin:0 0 6px;font-size:15px">4. {{ $state === 'ready' ? 'Use the free night' : 'Add a stay that was keyed without the mobile' }}</h2>
    <p class="ly-sub" style="margin-bottom:10px">Type the RES number from eZee. The booking must already show in Homemoka.</p>
    <form method="get" action="/admin/loyalty/cards/{{ $card->id }}#find" class="ly-row">
        <input class="form-input" style="max-width:220px;text-transform:uppercase" type="text" name="res" value="{{ $res }}" placeholder="RES31640" maxlength="30" required autocomplete="off">
        <button class="btn btn-primary btn-sm">Find booking</button>
    </form>

    @if($res !== '' && $rows->isEmpty())
        <p class="ly-why">No booking found for {{ $res }}. Check the number, or wait for the next sync.</p>
    @endif

    @foreach($rows as $s)
    @php
        $why     = $state === 'ready' ? $s->why_free : $s->why_stamp;
        $doubts  = $state === 'ready'
            ? ($s->mobile_doubt ? array_filter([$s->mobile_doubt, $s->name_doubt]) : [])
            : array_filter([$s->mobile ? $s->mobile_doubt : null, $s->name_doubt]);
        $nights  = $s->night_list->where('peak', null);
        $blocked = $why || ($doubts && !$canOverride) || ($state === 'ready' && $nights->isEmpty());
    @endphp
    <div class="ly-stay">
        <h3>{{ $s->unit ?: 'No unit yet' }} · {{ $s->res }}</h3>
        <div class="ly-sub">{{ $d($s->start) }} to {{ $d($s->end) }} ({{ $s->nights }} {{ $s->nights === 1 ? 'night' : 'nights' }}) · {{ trim($s->first . ' ' . $s->last) ?: 'no guest name' }} · {{ \App\Support\Channel::canonical($s->source) ?: 'no source' }} · RM {{ number_format($s->rate, 2) }} a night{{ $s->cur ? ' · eZee: ' . $s->cur : '' }}</div>

        @if($why)
            <div class="ly-why">{{ $why }}</div>
        @else
            @foreach($doubts as $doubt)<div class="ly-why">{{ $doubt }}</div>@endforeach
            @if($doubts && !$canOverride)<div class="ly-why">Ask a manager to confirm this one{{ $state === 'ready' ? ', or key the guest\'s mobile in eZee and try again after the next sync' : '' }}.</div>@endif
            @if($state === 'ready' && $nights->isEmpty())<div class="ly-why">Every night of this stay is a peak night ({{ $s->night_list->first()['peak'] ?? '' }}). A free night cannot be used on a peak night.</div>@endif
        @endif

        @if(!$blocked)
            @if($state === 'ready')
            <form method="post" action="/admin/loyalty/cards/{{ $card->id }}/redeem" style="margin-top:10px" onsubmit="return confirm('Record the free night on {{ $s->res }}? Finance will see it.')">
                @csrf
                <input type="hidden" name="ezee_id" value="{{ $s->ezee_id }}">
                <div class="ly-row">
                    <label class="form-label" style="margin:0">Free night</label>
                    <select class="form-select" name="night" style="max-width:200px">
                        @foreach($s->night_list as $n)<option value="{{ $n['date'] }}" {{ $n['peak'] ? 'disabled' : '' }}>{{ $d($n['date']) }}{{ $n['peak'] ? ' (peak)' : '' }}</option>@endforeach
                    </select>
                    <span class="ly-sub">MOKA pays RM {{ number_format(min($s->rate, $reward->value_cap), 2) }}@if($s->rate > $reward->value_cap), the guest pays RM {{ number_format($s->rate - $reward->value_cap, 2) }} of the room rate @endif</span>
                </div>
                @if($doubts)<div class="form-group" style="margin:10px 0 0"><input class="form-input" type="text" name="reason" maxlength="255" placeholder="Manager: why is this the card holder's stay?" required></div>@endif
                <label class="ly-check"><input type="checkbox" name="keyed" value="1" required> <span>In eZee this night is keyed at the normal rate with no discount, and its room charge is settled as MOKA Loyalty.</span></label>
                <button class="btn btn-primary btn-sm">Use the free night here</button>
            </form>
            @else
            <form method="post" action="/admin/loyalty/cards/{{ $card->id }}/stays" style="margin-top:10px">
                @csrf
                <input type="hidden" name="ezee_id" value="{{ $s->ezee_id }}">
                @if($doubts)<div class="form-group" style="margin:0 0 10px"><input class="form-input" type="text" name="reason" maxlength="255" placeholder="Manager: why is this the card holder's stay?" required></div>@endif
                <button class="btn btn-primary btn-sm">Add this stay to the card</button>
            </form>
            @endif
        @endif
    </div>
    @endforeach
</div>
@endif

<div class="ly-grid">
    <div class="card ly-pad">
        <h2 style="margin:0 0 10px;font-size:15px">History</h2>
        @forelse($log as $l)
            <div style="font-size:13.5px;padding:6px 0;border-bottom:1px solid #f1f5f9"><strong>{{ ucfirst($l->action) }}</strong>{{ $l->detail ? ': ' . $l->detail : '' }}
                <div class="ly-sub">{{ \Carbon\Carbon::parse($l->created_at)->format('j M Y, g:i a') }} · {{ $l->user_id ? ($names[$l->user_id] ?? 'Staff') : 'Homemoka' }}</div></div>
        @empty
            <p class="ly-sub">Nothing yet.</p>
        @endforelse
    </div>
    @if($canOverride && $open)
    <div class="card ly-pad">
        <h2 style="margin:0 0 6px;font-size:15px">Close this card</h2>
        <p class="ly-sub" style="margin-bottom:10px">For a guest who asks to stop, or a number that turns out to book for other people. The guest's link then says the card is closed, and a free night not yet used is cancelled. This cannot be undone here.</p>
        <form method="post" action="/admin/loyalty/cards/{{ $card->id }}/close" onsubmit="return confirm('Close this card?')">
            @csrf
            <div class="form-group"><input class="form-input" type="text" name="reason" maxlength="255" placeholder="Reason" required></div>
            <button class="btn btn-danger btn-sm">Close card</button>
        </form>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var btn = document.getElementById('ly-copy'), box = document.getElementById('ly-msg'), ok = document.getElementById('ly-copied');
    function mark() {
        fetch('/admin/loyalty/cards/{{ $card->id }}/copied', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' } });
    }
    if (btn) btn.addEventListener('click', function () {
        var done = function () { ok.style.display = ''; mark(); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(box.value).then(done); }
        else { box.select(); document.execCommand('copy'); done(); }
    });
    var wa = document.getElementById('ly-wa');
    if (wa) wa.addEventListener('click', mark);
})();
</script>
@endpush
