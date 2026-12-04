@extends('admin.layout')
@section('title', $t->unit_label . ' · Rental tracker')
@section('page-title', 'Rental tracker')
@include('admin.rentals._styles')

@section('content')
@php
    $rm     = fn ($x) => 'RM ' . number_format((float) $x, 2);
    $can    = admin_can('rentals.manage');
    $picked = $pick !== '' ? $ledger['months'][$pick] : null;
@endphp
<div class="page-header">
    <div>
        <h1>{{ $t->unit_label }}
            @if($status === 'closed')<span class="badge badge-gray">Closed</span>
            @elseif($status === 'ended')<span class="badge badge-red">Agreement over</span>
            @elseif($status === 'ending')<span class="badge badge-orange">Ending soon</span>
            @elseif($status === 'upcoming')<span class="badge badge-blue">Not started</span>
            @else<span class="badge badge-green">Running</span>@endif
            @if($t->take_note)<span class="badge badge-gray">{{ $t->take_note }}</span>@endif
        </h1>
        <p>{{ $t->tenant_name }}</p>
    </div>
    <div class="rt-bar">
        <a class="btn btn-secondary" href="{{ route('admin.rentals.index') }}">Back to the tracker</a>
        @if($can)<a class="btn btn-secondary" href="{{ route('admin.rentals.edit', $t) }}">Edit</a>@endif
    </div>
</div>

@if($status === 'ended')
<div class="alert alert-error"><div>The agreement ended on {{ $t->end_date->format('j M Y') }} and the tenant is not marked as left. If the tenant stayed on, edit the end date. If the tenant left, close the tenancy below. No rent is counted after the end date until then.</div></div>
@endif

<div class="stats-grid">
    <div class="stat-card"><div class="val" style="font-size:24px;{{ $ledger['arrears'] > 0 ? 'color:#991b1b' : '' }}">{{ $rm($ledger['arrears']) }}</div><div class="lbl">Overdue now · {{ count($ledger['overdue']) }} {{ count($ledger['overdue']) === 1 ? 'month' : 'months' }}</div></div>
    <div class="stat-card"><div class="val" style="font-size:24px">{{ $rm($ledger['paid']) }}</div><div class="lbl">Paid so far, of {{ $rm($ledger['due_to_date']) }} due up to today</div></div>
    <div class="stat-card"><div class="val" style="font-size:24px">{{ $rm($t->monthly_rent) }}</div><div class="lbl">Monthly rent · due on day {{ $t->due_day }}</div></div>
</div>

<div class="card rt-pad" style="margin-bottom:16px">
    <div class="rt-facts">
        <div><span>Tenancy</span><b>{{ $t->start_date->format('j M Y') }} to {{ $t->end_date->format('j M Y') }}</b></div>
        <div><span>Unit in Homemoka</span><b>@if($t->listing){{ $t->listing->name }}@if($t->listing->archived_at) (archived)@endif @else Not linked to a unit @endif</b></div>
        <div><span>Phone</span><b>{{ $t->tenant_phone ?: '–' }}</b></div>
        <div><span>Email</span><b>{{ $t->tenant_email ?: '–' }}</b></div>
        <div><span>Deposit held</span><b>{{ $t->deposit !== null ? $rm($t->deposit) : '–' }}</b></div>
        <div><span>Agent</span><b>{{ $t->agent ?: '–' }}</b></div>
        <div><span>eZee reservation · folio</span><b>{{ $t->ezee_res ?: '–' }} · {{ $t->ezee_folio ?: '–' }}</b></div>
        <div><span>Record</span><b>{{ $t->origin === 'excel' ? 'Loaded from the workbook' : 'Keyed in' }}@if($t->creator) by {{ $t->creator->name }}@endif</b></div>
        @if($t->closed_on)<div><span>Closed · tenant left</span><b>{{ $t->closed_on->format('j M Y') }}</b>@if($t->closed_reason)<div class="rt-sub">{{ $t->closed_reason }}</div>@endif</div>@endif
    </div>
    @if($t->remarks)<p style="margin:14px 0 0;font-size:13px;white-space:pre-line">{{ $t->remarks }}</p>@endif
</div>

@if($can)
<div class="card rt-pad" id="pay" style="margin-bottom:16px">
    <h2 style="margin:0 0 4px;font-size:15px">Record a payment</h2>
    <p class="rt-sub" style="margin:0 0 12px">One line for each sum of money received. A tenant who pays a month in two parts gets two lines for that month.</p>
    <form method="post" action="{{ route('admin.rentals.pay', $t) }}" autocomplete="off">
        @csrf
        <div class="rt-form">
            <div class="form-group">
                <label class="form-label" for="rt-month">Rent for the month of</label>
                <select class="form-select" id="rt-month" name="month" required>
                    @foreach($ledger['months'] as $ym => $m)
                    <option value="{{ $ym }}" data-left="{{ $m['state'] === 'out' || $m['state'] === 'extra' ? '' : number_format($m['balance'], 2, '.', '') }}" @selected(old('month', $pick) === $ym)>
                        {{ \Carbon\Carbon::parse($ym . '-01')->format('F Y') }} —
                        @if($m['state'] === 'paid') paid
                        @elseif($m['state'] === 'out' || $m['state'] === 'extra') no rent due
                        @else {{ $rm($m['balance']) }} to pay, due {{ \Carbon\Carbon::parse($m['due'])->format('j M') }}@endif
                    </option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="rt-on">Date paid</label>
                <input class="form-input" id="rt-on" type="text" name="paid_on" value="{{ old('paid_on', $today->format('d/m/Y')) }}" placeholder="dd/mm/yyyy" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="rt-amt">Amount paid (RM)</label>
                <input class="form-input" id="rt-amt" type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount', $picked && $picked['balance'] > 0 ? number_format($picked['balance'], 2, '.', '') : '') }}" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="rt-how">Paid by</label>
                <select class="form-select" id="rt-how" name="method">
                    @foreach(['', 'Bank transfer', 'DuitNow', 'Cash', 'Cheque', 'Card', 'Other'] as $how)<option value="{{ $how }}" @selected(old('method') === $how)>{{ $how ?: 'Not stated' }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="rt-ref">Bank reference</label>
                <input class="form-input" id="rt-ref" type="text" name="reference" value="{{ old('reference') }}" maxlength="120">
            </div>
            <div class="form-group">
                <label class="form-label" for="rt-pnote">Note</label>
                <input class="form-input" id="rt-pnote" type="text" name="note" value="{{ old('note') }}" maxlength="2000">
            </div>
        </div>
        <button class="btn btn-primary">Record payment</button>
    </form>
</div>
@endif

<div class="card" style="margin-bottom:16px">
    <div class="card-header"><h2>Month by month</h2></div>
    <div class="table-wrap">
    <table class="rt-list" data-raw-dates>
        <thead><tr><th>Rent for</th><th>Due</th><th class="rt-num">Rent</th><th class="rt-num">Paid</th><th class="rt-num">Still owed</th><th>Where it stands</th><th>Payments</th></tr></thead>
        <tbody>
        @foreach($ledger['months'] as $ym => $m)
        <tr>
            <td style="white-space:nowrap"><b>{{ \Carbon\Carbon::parse($ym . '-01')->format('M Y') }}</b></td>
            <td style="white-space:nowrap">{{ $m['due'] ? \Carbon\Carbon::parse($m['due'])->format('j M Y') : '–' }}</td>
            <td class="rt-num">{{ $m['due'] ? number_format($m['rent'], 2) : '–' }}</td>
            <td class="rt-num">{{ $m['paid'] > 0 ? number_format($m['paid'], 2) : '–' }}</td>
            <td class="rt-num">{{ $m['balance'] > 0 ? number_format($m['balance'], 2) : '–' }}</td>
            <td>
                @if($m['state'] === 'paid')<span class="badge badge-green">Paid</span>
                @elseif($m['state'] === 'overdue')<span class="badge badge-red">Overdue {{ $m['days_late'] }} {{ $m['days_late'] === 1 ? 'day' : 'days' }}</span>@if($m['part']) <span class="badge badge-orange">Part paid</span>@endif
                @elseif($m['state'] === 'soon')<span class="badge badge-orange">Due this week</span>@if($m['part']) <span class="badge badge-orange">Part paid</span>@endif
                @elseif($m['state'] === 'later')<span class="badge badge-gray">Due later</span>@if($m['part']) <span class="badge badge-orange">Part paid</span>@endif
                @elseif($m['state'] === 'extra')<span class="badge badge-blue">No rent due, money recorded</span>
                @else<span class="rt-sub">No rent due</span>@endif
            </td>
            <td>
                @foreach($payments->get($ym, []) as $p)
                <div class="{{ $p->isVoid() ? 'rt-void' : '' }}" style="margin-bottom:4px">
                    {{ $p->paid_on->format('j M Y') }} · {{ $rm($p->amount) }}@if($p->method) · {{ $p->method }}@endif @if($p->reference) · {{ $p->reference }}@endif
                    @if($p->origin === 'excel')<span class="badge badge-gray" title="The workbook held the date only; the amount was taken as the monthly rent">from the workbook</span>@endif
                </div>
                @if($p->note)<div class="rt-sub" style="margin-bottom:4px">{{ $p->note }}</div>@endif
                @if($p->isVoid())
                    <div class="rt-sub" style="margin-bottom:6px">Void: {{ $p->void_reason }}</div>
                @elseif($can)
                    <details class="rt-more" style="margin-bottom:6px"><summary>Void this payment</summary>
                        <form method="post" action="{{ route('admin.rentals.payments.void', $p) }}" class="rt-bar">
                            @csrf
                            <input class="form-input" type="text" name="reason" placeholder="Reason" maxlength="1000" required style="min-width:200px">
                            <button class="btn btn-danger btn-sm">Void</button>
                        </form>
                    </details>
                @endif
                @endforeach
            </td>
        </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>

@if($t->listing_id)
<div class="card" style="margin-bottom:16px">
    <div class="card-header"><h2>Bookings Homemoka holds for this unit over the same dates</h2><span class="rt-sub">For reference. The tracker never changes a booking.</span></div>
    @if($bookings->isEmpty())
        <div class="rt-none">No booking on this unit between {{ $t->start_date->format('j M Y') }} and {{ $t->end_date->format('j M Y') }}.</div>
    @else
    <div class="table-wrap">
    <table class="rt-list" data-raw-dates>
        <thead><tr><th>Booking</th><th>Stay</th><th>Channel</th><th class="rt-num">Nights</th><th class="rt-num">Rate a night</th><th class="rt-num">Total</th><th>eZee folio</th></tr></thead>
        <tbody>
        @foreach($bookings as $b)
        <tr>
            <td>@if(admin_can('bookings.view'))<a class="rt-name" href="/admin/book/{{ $b->id }}/edit">#{{ $b->id }}</a>@else #{{ $b->id }}@endif</td>
            <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($b->check_in)->format('j M Y') }} to {{ \Carbon\Carbon::parse($b->check_out)->format('j M Y') }}</td>
            <td>{{ $b->source ?: '–' }}</td>
            <td class="rt-num">{{ $b->nights }}</td>
            <td class="rt-num">{{ number_format((float) $b->price_night, 2) }}</td>
            <td class="rt-num">{{ number_format((float) $b->price, 2) }}</td>
            <td>{{ $b->server_folio_no ?: '–' }}</td>
        </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
@endif

@if($can)
<div class="card rt-pad" style="margin-bottom:16px">
    @if($t->closed_on)
        <h2 style="margin:0 0 6px;font-size:15px">This tenancy is closed</h2>
        <p class="rt-sub" style="margin:0 0 12px">The tenant left on {{ $t->closed_on->format('j M Y') }}. Reopen it only if that was keyed by mistake.</p>
        <form method="post" action="{{ route('admin.rentals.reopen', $t) }}">@csrf<button class="btn btn-secondary btn-sm">Reopen tenancy</button></form>
    @else
        <h2 style="margin:0 0 6px;font-size:15px">The tenant has left</h2>
        <p class="rt-sub" style="margin:0 0 12px">Closing stops rent from falling due after that day. Months not fully paid before it stay on the overdue list. Nothing is deleted.</p>
        <form method="post" action="{{ route('admin.rentals.close', $t) }}" class="rt-bar" autocomplete="off">
            @csrf
            <input class="form-input" type="text" name="left_on" placeholder="Day the tenant left, dd/mm/yyyy" required style="min-width:230px">
            <input class="form-input" type="text" name="reason" placeholder="Note (optional)" maxlength="1000" style="min-width:230px">
            <button class="btn btn-danger btn-sm">Close tenancy</button>
        </form>
    @endif
</div>
@endif

<div class="card">
    <div class="card-header"><h2>History</h2></div>
    @if($history->isEmpty())
        <div class="rt-none">Nothing recorded yet.</div>
    @else
    <table class="rt-list" data-raw-dates>
        <tbody>
        @foreach($history as $h)
        @php $d = json_decode((string) $h->data, true) ?: []; @endphp
        <tr>
            <td style="white-space:nowrap">{{ $h->created_at?->format('j M Y H:i') }}</td>
            <td><b>{{ $h->title }}</b>
                <div class="rt-sub">
                @if(isset($d['month'])){{ \Carbon\Carbon::parse($d['month'] . '-01')->format('M Y') }} · {{ $rm($d['amount'] ?? 0) }}@endif
                @if(isset($d['left_on']))tenant left {{ \Carbon\Carbon::parse($d['left_on'])->format('j M Y') }}@endif
                @if(!empty($d['reason'])) · {{ $d['reason'] }}@endif
                @if(!empty($d['changed']))@foreach($d['changed'] as $k => $c){{ str_replace('_', ' ', $k) }}: {{ $c['from'] ?? '–' }} → {{ $c['to'] ?? '–' }}{{ $loop->last ? '' : '; ' }}@endforeach @endif
                </div>
            </td>
        </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>

@push('scripts')
<script>
// Choosing a month fills the amount still to pay for it; staff can type over it.
(function () {
    var month = document.getElementById('rt-month'), amount = document.getElementById('rt-amt');
    if (!month || !amount) return;
    month.addEventListener('change', function () {
        var left = month.options[month.selectedIndex].getAttribute('data-left');
        amount.value = left && parseFloat(left) > 0 ? left : '';
    });
})();
</script>
@endpush
@endsection
