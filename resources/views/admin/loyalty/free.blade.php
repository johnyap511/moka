@extends('admin.layout')
@section('title', 'Loyalty Free Nights')
@section('page-title', 'Loyalty Cards')

@section('content')
@php $m = \Carbon\Carbon::parse($month . '-01'); @endphp
<div class="page-header">
    <div>
        <h1>Free nights</h1>
        <p>The free nights MOKA pays for. The owner is paid the normal night, so nothing changes in the owner report: this list is MOKA's marketing cost.</p>
    </div>
    <div class="ly-row ly-nowrap">
        <a class="btn btn-secondary btn-sm" href="/admin/loyalty/free-nights?month={{ $m->copy()->subMonth()->format('Y-m') }}">‹ {{ $m->copy()->subMonth()->format('M') }}</a>
        <strong>{{ $m->format('F Y') }}</strong>
        <a class="btn btn-secondary btn-sm" href="/admin/loyalty/free-nights?month={{ $m->copy()->addMonth()->format('Y-m') }}">{{ $m->copy()->addMonth()->format('M') }} ›</a>
    </div>
</div>

@include('admin.loyalty._head', ['tab' => 'free', 'on' => \App\Support\Loyalty::on()])

<div class="stats-grid">
    <div class="stat-card"><div class="val">{{ $rows->count() }}</div><div class="lbl">Free nights in {{ $m->format('F Y') }}</div></div>
    <div class="stat-card"><div class="val">RM {{ number_format($total, 2) }}</div><div class="lbl">Room charges MOKA pays (before SST)</div></div>
    <div class="stat-card"><div class="val">RM {{ number_format($total * $sst, 2) }}</div><div class="lbl">SST ({{ $sst * 100 }}%) on those charges. Finance to decide who bears it.</div></div>
    <div class="stat-card"><div class="val">{{ $ready->count() }}</div><div class="lbl">Earned, not used yet: up to RM {{ number_format($ready->sum('value_cap'), 2) }} still to come</div></div>
</div>

<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h2>Used in {{ $m->format('F Y') }}</h2>
        @if(admin_can('finance.view') && $rows->isNotEmpty())<a class="btn btn-secondary btn-sm" href="/admin/loyalty/free-nights/export?month={{ $month }}">Download (CSV)</a>@endif
    </div>
    @if($rows->isEmpty())
        <div class="empty-state"><p>No free night was used in {{ $m->format('F Y') }}.</p></div>
    @else
    <div class="table-wrap">
    <table class="ly-table" data-raw-dates>
        <thead><tr><th>Night</th><th>Unit</th><th>RES</th><th>MOKA pays</th><th>Guest</th><th>Room rate</th><th>Recorded by</th><th>Finance</th></tr></thead>
        <tbody>
        @foreach($rows as $r)
        <tr>
            <td style="white-space:nowrap">{{ $r->night->format('j M Y') }}</td>
            <td>{{ $r->unit }}</td>
            <td>@if($r->booking_id)<a href="/admin/book/{{ $r->booking_id }}/edit">{{ $r->res }}</a>@else{{ $r->res }}@endif</td>
            <td><strong>RM {{ number_format($r->moka_pays, 2) }}</strong>@if($r->night_rate > $r->moka_pays)<div class="ly-sub">guest pays RM {{ number_format($r->night_rate - $r->moka_pays, 2) }}</div>@endif</td>
            <td>@if($r->card)<a href="/admin/loyalty/cards/{{ $r->card_id }}">{{ $r->card->first_name }}</a><div class="ly-sub">{{ $r->card->maskedPhone() }}</div>@endif</td>
            <td>RM {{ number_format($r->night_rate, 2) }}</td>
            <td>{{ $names[$r->used_by] ?? 'Staff' }}<div class="ly-sub">{{ optional($r->used_at)->format('j M Y') }}</div>@if($r->override_reason)<div class="ly-sub">Manager: {{ $r->override_reason }}</div>@endif</td>
            <td>
                @if($r->finance_at)
                    <span class="badge badge-green">Recorded</span><div class="ly-sub">{{ $names[$r->finance_by] ?? 'Finance' }}, {{ $r->finance_at->format('j M') }}</div>
                    @if($canRecord)<form method="post" action="/admin/loyalty/free-nights/{{ $r->id }}/recorded" style="margin-top:4px">@csrf<input type="hidden" name="done" value="0"><button class="btn btn-secondary btn-sm">Remove mark</button></form>@endif
                @elseif($canRecord)
                    <form method="post" action="/admin/loyalty/free-nights/{{ $r->id }}/recorded">@csrf<input type="hidden" name="done" value="1"><button class="btn btn-primary btn-sm">Mark recorded</button></form>
                @else
                    <span class="badge badge-orange">Not yet</span>
                @endif
            </td>
        </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
    <div class="ly-pad ly-sub" style="border-top:1px solid #f1f5f9">Check in eZee that each of these nights is at the normal rate with no discount and settled as MOKA Loyalty. "Mark recorded" is Finance's own tick once the cost is in the accounts; it changes no booking.</div>
</div>

@if($ready->isNotEmpty())
<div class="card">
    <div class="card-header"><h2>Earned, not used yet</h2></div>
    <div class="table-wrap">
    <table class="ly-table" data-raw-dates>
        <thead><tr><th>Guest</th><th>Worth up to</th><th>Use by</th><th>Earned</th></tr></thead>
        <tbody>
        @foreach($ready as $r)
        <tr>
            <td>@if($r->card)<a href="/admin/loyalty/cards/{{ $r->card_id }}">{{ $r->card->first_name }}</a> <span class="ly-sub">{{ $r->card->maskedPhone() }}</span>@endif</td>
            <td>RM {{ number_format($r->value_cap, 2) }}</td>
            <td>{{ $r->use_by->format('j M Y') }}</td>
            <td>{{ $r->earned_at->format('j M Y') }}</td>
        </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
@endif
@endsection
