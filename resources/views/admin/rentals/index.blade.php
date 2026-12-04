@extends('admin.layout')
@section('title', 'Rental tracker')
@section('page-title', 'Rental tracker')
@include('admin.rentals._styles')

@section('content')
@php
    $tot = $board['totals'];
    $rm  = fn ($v) => 'RM ' . number_format((float) $v, 2);
    $day = fn ($ymd) => \Carbon\Carbon::parse($ymd)->format('j M');
@endphp
<div class="page-header">
    <div>
        <h1>Rental tracker</h1>
        <p>Every long-term tenant, the rent, the day it falls due and the day each month was paid. This page only reads units and bookings; it never changes them.</p>
    </div>
    @if(admin_can('rentals.manage'))
    <a href="{{ route('admin.rentals.create') }}" class="btn btn-primary">+ Add a tenancy</a>
    @endif
</div>

<div class="stats-grid">
    <div class="stat-card"><div class="val">{{ $tot['live'] }}</div><div class="lbl">Tenancies running today · {{ $rm($tot['rent_roll']) }} rent a month</div></div>
    <div class="stat-card"><div class="val" style="{{ $tot['overdue_n'] ? 'color:#991b1b' : '' }}">{{ $rm($tot['overdue_rm']) }}</div><div class="lbl">Overdue · {{ $tot['overdue_n'] }} {{ $tot['overdue_n'] === 1 ? 'month' : 'months' }} of rent not fully paid</div></div>
    <div class="stat-card"><div class="val">{{ $rm($tot['soon_rm']) }}</div><div class="lbl">Due this week · {{ $tot['soon_n'] }} {{ $tot['soon_n'] === 1 ? 'rent' : 'rents' }} due today or in the next {{ \App\Support\RentalTracker::SOON_DAYS }} days</div></div>
    <div class="stat-card"><div class="val">{{ count($board['ending']) }}</div><div class="lbl">Agreements ending in the next {{ \App\Support\RentalTracker::ENDING_DAYS }} days</div></div>
</div>

@if($board['skipped'])
<div class="alert alert-error"><div>{{ count($board['skipped']) }} {{ count($board['skipped']) === 1 ? 'tenancy' : 'tenancies' }} could not be worked out and {{ count($board['skipped']) === 1 ? 'is' : 'are' }} left off this page:
    @foreach($board['skipped'] as $s)<a href="{{ route('admin.rentals.show', $s) }}">{{ $s->unit_label }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach Open each one and check its dates and rent.</div></div>
@endif

<div class="rt-two">
    <div class="card">
        <div class="card-header"><h2>Overdue</h2><span class="badge {{ $board['overdue'] ? 'badge-red' : 'badge-green' }}">{{ count($board['overdue']) }}</span></div>
        @if(!$board['overdue'])
            <div class="rt-none">Nothing is overdue.</div>
        @else
        <div class="table-wrap" style="max-height:340px;overflow-y:auto">
        <table class="rt-list" data-raw-dates>
            <thead><tr><th>Unit · tenant</th><th>Rent for</th><th>Was due</th><th class="rt-num">Still owed</th><th></th></tr></thead>
            <tbody>
            @foreach($board['overdue'] as $o)
            <tr>
                <td><a class="rt-name" href="{{ route('admin.rentals.show', $o['t']) }}">{{ $o['t']->unit_label }}</a><div class="rt-sub">{{ $o['t']->tenant_name }}</div></td>
                <td>{{ \Carbon\Carbon::parse($o['m']['ym'] . '-01')->format('M Y') }}</td>
                <td>{{ $day($o['m']['due']) }}<div class="rt-sub">{{ $o['m']['days_late'] }} {{ $o['m']['days_late'] === 1 ? 'day' : 'days' }} late</div></td>
                <td class="rt-num">{{ $rm($o['m']['balance']) }}@if($o['m']['part'])<div class="rt-sub">{{ $rm($o['m']['paid']) }} paid</div>@endif</td>
                <td>@if(admin_can('rentals.manage'))<a class="btn btn-secondary btn-sm" href="{{ route('admin.rentals.show', $o['t']) }}?month={{ $o['m']['ym'] }}#pay">Record</a>@endif</td>
            </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
    </div>
    <div class="card">
        <div class="card-header"><h2>Due this week</h2><span class="badge badge-orange">{{ count($board['soon']) }}</span></div>
        @if(!$board['soon'])
            <div class="rt-none">No rent falls due today or in the next {{ \App\Support\RentalTracker::SOON_DAYS }} days.</div>
        @else
        <div class="table-wrap" style="max-height:340px;overflow-y:auto">
        <table class="rt-list" data-raw-dates>
            <thead><tr><th>Unit · tenant</th><th>Due</th><th class="rt-num">To collect</th><th></th></tr></thead>
            <tbody>
            @foreach($board['soon'] as $o)
            <tr>
                <td><a class="rt-name" href="{{ route('admin.rentals.show', $o['t']) }}">{{ $o['t']->unit_label }}</a><div class="rt-sub">{{ $o['t']->tenant_name }}</div></td>
                <td>{{ $day($o['m']['due']) }}<div class="rt-sub">{{ $o['m']['due'] === $today->format('Y-m-d') ? 'today' : \Carbon\Carbon::parse($o['m']['due'])->format('l') }}</div></td>
                <td class="rt-num">{{ $rm($o['m']['balance']) }}@if($o['m']['part'])<div class="rt-sub">{{ $rm($o['m']['paid']) }} paid</div>@endif</td>
                <td>@if(admin_can('rentals.manage'))<a class="btn btn-secondary btn-sm" href="{{ route('admin.rentals.show', $o['t']) }}?month={{ $o['m']['ym'] }}#pay">Record</a>@endif</td>
            </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
    </div>
</div>

@if($board['ended'] || $board['ending'])
<div class="card rt-pad" style="margin-bottom:16px">
    @if($board['ended'])
    <p style="margin:0 0 4px;font-size:13px"><b>Agreement over, tenant not marked as left ({{ count($board['ended']) }}).</b> Open each one: either give it the new end date, or close it with the day the tenant left. No rent is counted after the end date until then.</p>
    <p style="margin:0 0 10px;font-size:13px">@foreach($board['ended'] as $e)<a class="rt-name" href="{{ route('admin.rentals.show', $e) }}">{{ $e->unit_label }}</a> <span class="rt-sub">ended {{ $e->end_date->format('j M Y') }}</span>{{ $loop->last ? '' : ' · ' }}@endforeach</p>
    @endif
    @if($board['ending'])
    <p style="margin:0 0 4px;font-size:13px"><b>Ending in the next {{ \App\Support\RentalTracker::ENDING_DAYS }} days ({{ count($board['ending']) }}).</b></p>
    <p style="margin:0;font-size:13px">@foreach($board['ending'] as $e)<a class="rt-name" href="{{ route('admin.rentals.show', $e) }}">{{ $e->unit_label }}</a> <span class="rt-sub">{{ $e->end_date->format('j M Y') }}, {{ $today->diffInDays($e->end_date) }} days</span>{{ $loop->last ? '' : ' · ' }}@endforeach</p>
    @endif
</div>
@endif

<div class="card">
    <div class="card-header" style="flex-wrap:wrap">
        <h2>Rent paid, month by month · {{ $year }}</h2>
        <form method="get" action="{{ route('admin.rentals.index') }}" class="rt-bar">
            <input class="form-input" type="search" name="q" value="{{ $q }}" placeholder="Unit, tenant, agent…" style="min-width:200px">
            <select class="form-select" name="year" onchange="this.form.submit()">@foreach($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select>
            <select class="form-select" name="show" onchange="this.form.submit()">
                <option value="live" @selected($show === 'live')>Not closed</option>
                <option value="closed" @selected($show === 'closed')>Closed</option>
                <option value="all" @selected($show === 'all')>All</option>
            </select>
            <button class="btn btn-secondary btn-sm">Show</button>
            @if($q !== '' || $show !== 'live')<a class="btn btn-secondary btn-sm" href="{{ route('admin.rentals.index') }}?year={{ $year }}">Clear</a>@endif
        </form>
    </div>
    @if(!$rows)
        <div class="empty-state"><p>{{ $count ? 'No tenancy matches for ' . $year . '.' : 'No tenancies yet.' }}</p>
            <small>{{ $count ? 'Change the year, the search or the filter.' : 'Add the first one with the button above.' }}</small></div>
    @else
    <div class="rt-pad" style="padding-bottom:10px">
        <div class="rt-key">
            <span class="rt-cell rt-paid">5 Dec</span> paid, with the date
            <span class="rt-cell rt-overdue">Overdue</span> due date passed, not fully paid
            <span class="rt-cell rt-soon">Due</span> due this week
            <span class="rt-cell rt-later">15th</span> due later
            <span class="rt-cell rt-out">–</span> no rent due that month
        </div>
    </div>
    <div class="table-wrap">
    <table class="rt-grid" data-raw-dates>
        <thead><tr><th>Unit · tenant</th><th class="rt-num">Rent</th>@foreach($months as $ym)<th>{{ \Carbon\Carbon::parse($ym . '-01')->format('M') }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach($rows as $row)
        @php $t = $row['t']; @endphp
        <tr>
            <td>
                <a class="rt-name" href="{{ route('admin.rentals.show', $t) }}">{{ $t->unit_label }}</a>
                @if($row['status'] === 'closed')<span class="badge badge-gray">Closed</span>
                @elseif($row['status'] === 'ended')<span class="badge badge-red">Agreement over</span>
                @elseif($row['status'] === 'ending')<span class="badge badge-orange">Ending soon</span>
                @elseif($row['status'] === 'upcoming')<span class="badge badge-blue">Not started</span>@endif
                @if($t->take_note)<span class="badge badge-gray">{{ $t->take_note }}</span>@endif
                <div class="rt-sub">{{ $t->tenant_name }}</div>
                <div class="rt-sub">{{ $t->start_date->format('j M Y') }} to {{ $t->end_date->format('j M Y') }} · due day {{ $t->due_day }}</div>
            </td>
            <td class="rt-num">{{ number_format($t->monthly_rent, 2) }}</td>
            @foreach($months as $ym)
                @php $m = $row['ledger']['months'][$ym] ?? null; $link = route('admin.rentals.show', $t) . '?month=' . $ym . '#pay'; @endphp
                <td>
                @if(!$m || $m['state'] === 'out')<span class="rt-cell rt-out">–</span>
                @elseif($m['state'] === 'paid')<a class="rt-cell rt-paid" href="{{ $link }}" title="Paid {{ $rm($m['paid']) }}">{{ $day($m['last']) }}@if($m['count'] > 1)<small>{{ $m['count'] }} payments</small>@endif</a>
                @elseif($m['state'] === 'extra')<a class="rt-cell rt-extra" href="{{ $link }}" title="No rent was due this month, yet {{ $rm($m['paid']) }} is recorded">{{ $day($m['last']) }}<small>not due</small></a>
                @elseif($m['state'] === 'overdue')<a class="rt-cell rt-overdue" href="{{ $link }}" title="Due {{ $day($m['due']) }}, {{ $rm($m['balance']) }} still owed">Overdue<small>{{ $m['part'] ? number_format($m['balance'], 2) . ' left' : $m['days_late'] . ' d' }}</small></a>
                @elseif($m['state'] === 'soon')<a class="rt-cell rt-soon" href="{{ $link }}" title="{{ $rm($m['balance']) }} to collect">Due<small>{{ $day($m['due']) }}{{ $m['part'] ? ' · ' . number_format($m['balance'], 2) . ' left' : '' }}</small></a>
                @else<a class="rt-cell rt-later" href="{{ $link }}" title="Due {{ $day($m['due']) }}">{{ $m['part'] ? number_format($m['balance'], 2) . ' left' : $day($m['due']) }}</a>@endif
                </td>
            @endforeach
        </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
@endsection
