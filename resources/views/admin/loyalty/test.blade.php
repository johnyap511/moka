@extends('admin.layout')
@section('title', 'Loyalty Test Group')
@section('page-title', 'Loyalty Cards')

@section('content')
<div class="page-header">
    <div>
        <h1>Test group</h1>
        <p>{{ $invites }} guests are invited by chance from those who already have 3 or 4 direct nights. The others like them are not invited, so the two can be compared.</p>
    </div>
</div>

@include('admin.loyalty._head', ['tab' => 'test'])

@if(!$drawn)
<div class="card ly-pad" style="margin-bottom:16px">
    <h2 style="margin:0 0 6px;font-size:15px">The draw has not been done</h2>
    <div class="ly-num">{{ number_format($eligible) }}</div>
    <p class="ly-sub" style="margin-bottom:12px">guests are eligible today: a Malaysian mobile, 3 or 4 direct daily nights in the last 12 months, the number used under one guest name only, and no card yet.</p>
    <ol class="ly-steps" style="margin-bottom:14px">
        <li>The draw picks {{ min($invites, $room, (int) $eligible) }} of them by chance and makes each a card, with their real past nights as stamps.</li>
        <li>Everyone else on the list is kept only to compare. They are not contacted.</li>
        <li><strong>Nothing is sent by the draw.</strong> Staff send each invited guest the card message by WhatsApp, one by one, from the Cards tab.</li>
        <li>The draw is done once.</li>
    </ol>
    @if($canDraw)
    <form method="post" action="/admin/loyalty/test/draw" onsubmit="return confirm('Draw the test group now? This is done once.')">
        @csrf
        <label class="ly-check"><input type="checkbox" name="sure" value="1" required> <span>Sam has agreed to start the test.</span></label>
        <button class="btn btn-primary btn-sm" {{ $on && $eligible ? '' : 'disabled' }}>Draw the test group</button>
        @if(!$on)<span class="ly-why" style="margin-left:8px">Switch the card on first.</span>@endif
    </form>
    @else
    <p class="ly-sub">A manager does the draw.</p>
    @endif
</div>
@else
@php $inv = $results['sides']['invite']; $cmp = $results['sides']['compare']; $c = $results['cards']; @endphp
<div class="card" style="margin-bottom:16px">
    <div class="card-header"><h2>Who booked direct again since the draw ({{ $results['drawn_at']->format('j M Y') }})</h2></div>
    <div class="table-wrap">
    <table class="ly-table">
        <thead><tr><th>Group</th><th>Guests</th><th>Booked direct again</th><th>Share</th><th>Nights booked</th></tr></thead>
        <tbody>
            <tr><td><strong>Invited</strong> (have a card)</td><td>{{ $inv['guests'] }}</td><td>{{ $inv['back'] }}</td><td><strong>{{ $inv['pct'] }}%</strong></td><td>{{ $inv['nights'] }}</td></tr>
            <tr><td><strong>Not invited</strong> (to compare)</td><td>{{ $cmp['guests'] }}</td><td>{{ $cmp['back'] }}</td><td><strong>{{ $cmp['pct'] }}%</strong></td><td>{{ $cmp['nights'] }}</td></tr>
        </tbody>
    </table>
    </div>
    <div class="ly-pad ly-sub" style="border-top:1px solid #f1f5f9">Counts a direct daily stay with no discount that starts on or after the day of the draw, under the same mobile. If the invited share is clearly higher than the other, the card is working. Guests come back after about 56 days, so read this at one month and again at three months.</div>
</div>

<div class="stats-grid">
    <div class="stat-card"><div class="val">{{ $c['sent'] }}<span style="font-size:16px;color:#6b7280"> of {{ $c['made'] }}</span></div><div class="lbl">Card messages copied to send</div></div>
    <div class="stat-card"><div class="val">{{ $c['opened'] }}</div><div class="lbl">Guests who opened their card</div></div>
    <div class="stat-card"><div class="val">{{ $c['earned'] }}</div><div class="lbl">Free nights earned ({{ $c['used'] }} used)</div></div>
    <div class="stat-card"><div class="val">RM {{ number_format($c['cost'], 0) }}</div><div class="lbl">Paid by MOKA for free nights so far</div></div>
</div>
@if($c['closed'])<p class="ly-sub">{{ $c['closed'] }} invited {{ $c['closed'] === 1 ? 'card was' : 'cards were' }} closed.</p>@endif
@endif
@endsection
