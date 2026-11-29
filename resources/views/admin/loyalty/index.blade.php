@extends('admin.layout')
@section('title', 'Loyalty Cards')
@section('page-title', 'Loyalty Cards')

@section('content')
<div class="page-header">
    <div>
        <h1>Loyalty Cards</h1>
        <p>Test version: {{ $need }} direct nights, then 1 free night that MOKA pays for. By invitation only. Homemoka counts the nights by itself from the guest's mobile number.</p>
    </div>
</div>

@include('admin.loyalty._head', ['tab' => 'cards'])

<div class="stats-grid">
    <div class="stat-card"><div class="val">{{ $open }}<span style="font-size:16px;color:#6b7280"> of {{ $max }}</span></div><div class="lbl">Open cards (the test limit is {{ $max }})</div></div>
    <div class="stat-card"><div class="val">{{ $ready }}</div><div class="lbl">Free nights ready, not used yet</div></div>
    <div class="stat-card"><div class="val">{{ $share['pct'] === null ? '–' : $share['pct'] . '%' }}</div><div class="lbl">Direct daily stays with the mobile keyed, last 30 days ({{ $share['with'] }} of {{ $share['stays'] }}). No mobile, no stamp.</div></div>
</div>

<div class="card ly-pad" style="margin-bottom:16px">
    <form method="get" action="/admin/loyalty" class="ly-row">
        <input class="form-input" style="max-width:320px" type="text" name="q" value="{{ $q }}" placeholder="Guest's mobile number or name" autocomplete="off">
        <button class="btn btn-primary btn-sm">Find card</button>
        @if($q !== '')<a class="btn btn-secondary btn-sm" href="/admin/loyalty">Show all</a>@endif
    </form>
    @if($q !== '' && $cards->isEmpty())
        <p class="ly-why" style="margin-bottom:0">No card for "{{ $q }}". The card is by invitation in this test: only a manager can make one.</p>
    @endif
</div>

<div class="card">
    <div class="card-header">
        <h2>Cards</h2>
        <span class="badge badge-blue">{{ $cards->count() }} shown</span>
    </div>
    @if($cards->isEmpty())
        <div class="empty-state"><p>{{ $q !== '' ? 'Nothing found.' : 'No cards yet. A manager draws the test group on the Test group tab.' }}</p></div>
    @else
    <div class="table-wrap">
    <table class="ly-table" data-raw-dates>
        <thead><tr><th>Guest</th><th>Stamps</th><th>Status</th><th></th><th>Message</th><th>Opened by guest</th></tr></thead>
        <tbody>
        @foreach($cards as $c)
        @php
            $state  = $c->reward->status ?? null;
            $filled = $state ? $need : min($need, (int) $c->filled);
        @endphp
        <tr>
            <td><a href="/admin/loyalty/cards/{{ $c->id }}" style="font-weight:600;color:#111827">{{ $c->full_name ?: $c->first_name }}</a><div class="ly-sub">{{ $c->phone_e164 }}</div></td>
            <td style="white-space:nowrap">
                <span class="ly-dots">@for($i = 1; $i <= $need; $i++)<span class="ly-dot {{ $i <= $filled ? 'on' : '' }}"></span>@endfor<span class="ly-dot gift {{ $state ? 'on' : '' }}"></span></span>
                <span class="ly-sub" style="margin-left:6px">{{ $filled }} of {{ $need }}</span>
            </td>
            <td>
                @if($c->status === 'closed')<span class="badge badge-gray">Closed</span>
                @elseif($state === 'ready')<span class="badge badge-orange">Free night ready</span><div class="ly-sub">use by {{ $c->reward->use_by->format('j M Y') }}</div>
                @elseif($state === 'used')<span class="badge badge-green">Free night used</span>
                @elseif($state === 'expired')<span class="badge badge-gray">Free night expired</span>
                @else<span class="badge badge-teal">Collecting</span>@endif
            </td>
            <td><a class="btn btn-secondary btn-sm" href="/admin/loyalty/cards/{{ $c->id }}">Open</a></td>
            <td>{{ $c->message_copied_at ? 'Copied ' . $c->message_copied_at->format('j M') : 'Not sent yet' }}</td>
            <td>{{ $c->opened_at ? $c->opened_at->format('j M') . ' (' . $c->opens . ' ' . ($c->opens === 1 ? 'visit' : 'visits') . ')' : 'Not yet' }}</td>
        </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>

@if(admin_can('loyalty.override'))
<div class="ly-grid" style="margin-top:16px">
    <div class="card ly-pad">
        <h2 style="margin:0 0 6px;font-size:15px">Make one card by hand</h2>
        <p class="ly-sub" style="margin-bottom:12px">For a manager, for example to replace an invited guest who cannot be reached. The guest's direct nights of the last 12 months count, up to 4 stamps.</p>
        <form method="post" action="/admin/loyalty/cards">
            @csrf
            <div class="form-group"><label class="form-label">Mobile number</label><input class="form-input" type="text" name="phone" value="{{ old('phone') }}" placeholder="012-345 6789" required></div>
            <div class="form-group"><label class="form-label">Name as on the booking</label><input class="form-input" type="text" name="name" value="{{ old('name') }}" required></div>
            <button class="btn btn-primary btn-sm" {{ $on ? "" : "disabled" }}>Make card</button>
        </form>
    </div>
    <div class="card ly-pad">
        <h2 style="margin:0 0 6px;font-size:15px">Switch</h2>
        <p class="ly-sub" style="margin-bottom:12px">The card is <strong>{{ $on ? 'on' : 'off' }}</strong>. Off stops the daily count and makes every guest link show "not available". Cards and stamps are kept.</p>
        <form method="post" action="/admin/loyalty/switch" onsubmit="return confirm('{{ $on ? 'Switch the loyalty card off? Guest links will show not available.' : 'Switch the loyalty card on?' }}')">
            @csrf<input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
            <button class="btn {{ $on ? 'btn-danger' : 'btn-primary' }} btn-sm">{{ $on ? 'Switch off' : 'Switch on' }}</button>
        </form>
    </div>
</div>
@endif
@endsection
