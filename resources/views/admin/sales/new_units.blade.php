@extends('admin.layout')
@section('title', 'New units')
@section('page-title', 'New units')

@push('styles')
@include('admin.revenue._style')
<style>
.nu-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap}
.nu-form{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;padding:4px 16px 16px}
.nu-form label{display:grid;gap:4px;font-size:11.5px;color:var(--mute);font-weight:600;text-transform:uppercase;letter-spacing:.03em;min-width:0}
.nu-form input,.nu-form select,.nu-form textarea{padding:8px 10px;border:1px solid var(--line);border-radius:8px;font:inherit;font-size:14px;background:#fff;min-width:0;width:100%;text-transform:none;letter-spacing:0;color:var(--text,#1d1d1f);font-weight:400}
.nu-form .w2{grid-column:span 2}.nu-form .w4{grid-column:1 / -1}
.nu-form .nu-acts{grid-column:1 / -1;display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.nu-form small{font-size:11.5px;font-weight:400;text-transform:none;letter-spacing:0;color:var(--mute)}
.nu-edit td{background:#fafcfb;padding:12px 0 0!important}
.nu-link{background:none;border:0;padding:0;font:inherit;font-size:12.5px;color:var(--teal);cursor:pointer;text-decoration:underline}
.nu-link.grey{color:var(--mute)}
.nu-more{display:flex;gap:12px;flex-wrap:wrap;align-items:center}
.nu-more form{display:inline}
@media (max-width:900px){.nu-form{grid-template-columns:repeat(2,minmax(0,1fr))}.nu-form .w2{grid-column:1 / -1}}
@media (max-width:520px){.nu-form{grid-template-columns:minmax(0,1fr)}}
</style>
@endpush

@section('content')
@php
    use App\Support\UnitLaunches as U;
    $d    = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('j M Y') : null;
    $gap  = fn ($a, $b) => $a && $b ? (int) \Carbon\Carbon::parse(substr((string) $a, 0, 10))->diffInDays(\Carbon\Carbon::parse(substr((string) $b, 0, 10)), false) : null;
    $days = fn ($n) => $n === null ? '' : ($n === 0 ? 'same day' : abs($n) . ' day' . (abs($n) === 1 ? '' : 's') . ($n < 0 ? ' before' : ' later'));
    $val  = fn ($v) => $v ? substr((string) $v, 0, 10) : '';
@endphp

<div class="rd">
<div class="rd-head nu-top">
    <div>
        <h1>New units</h1>
        <p>From the day an owner signs to the day the unit earns: date signed, date live, first booking, and the weeks it took to reach {{ U::TARGET }}% occupancy.</p>
    </div>
    <button type="button" class="btn btn-primary" id="nu-add-btn">Add a unit</button>
</div>

<div class="rd-kpis">
    <div class="rd-kpi"><div class="l">Signed this month</div><div class="v">{{ $kpi['signed'] }}</div><div class="s">{{ $today->format('F Y') }}@if($kpi['waiting']) · {{ $kpi['waiting'] }} signed, not yet live @endif</div></div>
    <div class="rd-kpi"><div class="l">Went live this month</div><div class="v">{{ $kpi['live'] }}</div><div class="s">{{ $today->format('F Y') }}</div></div>
    <div class="rd-kpi"><div class="l">Typical weeks to {{ U::TARGET }}%</div><div class="v">{{ $kpi['weeks'] === null ? '–' : number_format($kpi['weeks'], 1) }}@if($kpi['weeks'] !== null)<small>weeks</small>@endif</div><div class="s">{{ $kpi['weeksOf'] ? 'middle figure of ' . $kpi['weeksOf'] . ' unit' . ($kpi['weeksOf'] === 1 ? '' : 's') : 'no unit has reached it yet' }}</div></div>
    <div class="rd-kpi"><div class="l">Live, not yet at {{ U::TARGET }}%</div><div class="v">{{ $kpi['ramping'] }}</div><div class="s">still filling</div></div>
</div>

@if($drafts > 0 && $show === 'open')
<div class="rd-insight"><b>{{ $drafts }} record{{ $drafts === 1 ? ' needs' : 's need' }} a person to check the dates.</b> The system opened {{ $drafts === 1 ? 'it' : 'them' }} for new listings and used the day the listing was created as the date live. Press Edit, type the date signed, correct the date live, and save.</div>
@endif

<div class="rd-card" id="nu-add" @if(old('building') === null || old('_edit')) hidden @endif>
    <h2>Add a unit</h2>
    <p class="sub">Add it on the day the owner signs, even if the listing does not exist yet. It is tied to the listing by name once that is created.</p>
    <form method="POST" action="/admin/sales/new-units" class="nu-form">
        @csrf
        <label>Building<input name="building" list="nu-buildings" maxlength="60" required value="{{ old('building') }}" placeholder="EkoCheras"></label>
        <label>Unit<input name="unit" maxlength="60" required value="{{ old('unit') }}" placeholder="H-12-08"></label>
        <label class="w2">Room type <small>as eZee names it; may be left empty</small><input name="room_type" maxlength="100" value="{{ old('room_type') }}" placeholder="Duplex with Balcony"></label>
        <label>Date signed<input type="date" name="signed_on" value="{{ old('signed_on') }}"></label>
        <label>Date live <small>empty until it is on sale</small><input type="date" name="live_on" value="{{ old('live_on') }}"></label>
        <label class="w2">Listing <small>if it already exists</small>
            <select name="listing_id"><option value="">Not created yet</option>@foreach($free as $l)<option value="{{ $l->id }}" {{ (string) old('listing_id') === (string) $l->id ? 'selected' : '' }}>{{ $l->name }}</option>@endforeach</select>
        </label>
        <label class="w4">Note<textarea name="note" rows="2" maxlength="2000">{{ old('note') }}</textarea></label>
        <div class="nu-acts"><button type="submit" class="btn btn-primary">Save</button><button type="button" class="btn btn-secondary" id="nu-add-cancel">Cancel</button></div>
    </form>
    <datalist id="nu-buildings">@foreach($buildings as $b)<option value="{{ $b }}">@endforeach</datalist>
</div>

<div class="rd-card">
    <h2>{{ $show === 'open' ? 'Units' : 'Not new units' }}</h2>
    <p class="sub">@if($show === 'open')Newest first. First booking and weeks to {{ U::TARGET }}% are counted from the bookings every morning.@else Records taken off the list. Nothing is deleted. <a href="/admin/sales/new-units">Back to the list</a>@endif</p>
    @if($rows->isEmpty())
    <div class="rd-empty">{{ $show === 'open' ? 'No new units recorded yet. Press "Add a unit" on the day an owner signs.' : 'Nothing here.' }}</div>
    @else
    <div class="rd-wrap">
        <table class="rd-table cards" style="min-width:0">
            <thead><tr><th>Unit</th><th>Signed</th><th>Live</th><th>First booking</th><th>Reached {{ U::TARGET }}%</th><th></th></tr></thead>
            <tbody>
            @foreach($rows as $u)
            @php
                $toLive = $gap($u->signed_on, $u->live_on); $toBook = $gap($u->live_on, $u->first_booked_on); $n = $now[$u->id] ?? null;
                $open = (string) old('_edit') === (string) $u->id;
            @endphp
            <tr>
                <td class="wide">
                    <span class="rd-b">{{ $u->building }} {{ $u->unit }}</span>
                    @if(!$u->confirmed_at)<span class="rd-chip warm" style="margin-left:6px">Check the dates</span>@endif
                    <div class="rd-sub">{{ $u->room_type ?: 'Room type not set' }} · {{ $u->listing_id ? ($names[$u->listing_id] ?? 'listing #' . $u->listing_id) : 'no listing yet' }}</div>
                    @if($u->note)<div class="rd-sub">{{ \Illuminate\Support\Str::limit($u->note, 140) }}</div>@endif
                </td>
                <td data-l="Signed">@if($u->signed_on)<span class="rd-num">{{ $d($u->signed_on) }}</span>@else<span class="rd-mute">Not typed in</span>@endif</td>
                <td data-l="Live">@if($u->live_on)<span class="rd-num">{{ $d($u->live_on) }}</span>@if($toLive !== null)<div class="rd-sub">{{ $toLive < 0 ? abs($toLive) . ' days before signing' : $toLive . ' day' . ($toLive === 1 ? '' : 's') . ' after signing' }}</div>@endif @else<span class="rd-mute">Not live yet</span>@endif</td>
                <td data-l="First booking">@if($u->first_booked_on)<span class="rd-num">{{ $d($u->first_booked_on) }}</span><div class="rd-sub">@if($toBook !== null){{ $toBook <= 0 ? 'before or on the live date' : $toBook . ' day' . ($toBook === 1 ? '' : 's') . ' after live' }} · @endif first night {{ $d($u->first_stay_on) }}</div>@else<span class="rd-mute">{{ $u->listing_id ? 'None yet' : '–' }}</span>@endif</td>
                <td data-l="Reached {{ U::TARGET }}%">
                    @if($u->reached_60_on)
                        <span class="rd-num">{{ number_format((float) $u->weeks_to_60, 1) }} weeks</span>
                        <div class="rd-sub">on {{ $d($u->reached_60_on) }}@if($u->by_long_stay) · <span class="rd-chip grey">Long stay</span>@endif</div>
                    @elseif($n && $n['last28'] !== null)
                        <span class="rd-num">Not yet</span>
                        <div class="rd-sub">{{ $n['last28'] }}% of the last {{ min(U::WINDOW, $n['nights_live']) }} night{{ $n['nights_live'] === 1 ? '' : 's' }} sold · {{ number_format($n['nights_live'] / 7, 1) }} weeks live</div>
                    @else
                        <span class="rd-mute">–</span>
                    @endif
                </td>
                <td><button type="button" class="nu-link" data-edit="{{ $u->id }}">Edit</button></td>
            </tr>
            <tr class="nu-edit" id="nu-edit-{{ $u->id }}" @if(!$open) hidden @endif>
                <td class="wide" colspan="6">
                    <form method="POST" action="/admin/sales/new-units/{{ $u->id }}" class="nu-form">
                        @csrf
                        <input type="hidden" name="_edit" value="{{ $u->id }}">
                        <label>Building<input name="building" list="nu-buildings" maxlength="60" required value="{{ $open ? old('building') : $u->building }}"></label>
                        <label>Unit<input name="unit" maxlength="60" required value="{{ $open ? old('unit') : $u->unit }}"></label>
                        <label class="w2">Room type<input name="room_type" maxlength="100" value="{{ $open ? old('room_type') : $u->room_type }}"></label>
                        <label>Date signed<input type="date" name="signed_on" value="{{ $open ? old('signed_on') : $val($u->signed_on) }}"></label>
                        <label>Date live<input type="date" name="live_on" value="{{ $open ? old('live_on') : $val($u->live_on) }}"></label>
                        <label class="w2">Listing
                            <select name="listing_id">
                                <option value="">Not created yet</option>
                                @if($u->listing_id)<option value="{{ $u->listing_id }}" selected>{{ $names[$u->listing_id] ?? 'listing #' . $u->listing_id }}</option>@endif
                                @foreach($free as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="w4">Note<textarea name="note" rows="2" maxlength="2000">{{ $open ? old('note') : $u->note }}</textarea></label>
                        <div class="nu-acts">
                            <button type="submit" class="btn btn-primary btn-sm">Save</button>
                            <button type="button" class="btn btn-secondary btn-sm" data-edit="{{ $u->id }}">Cancel</button>
                            <small>Saving marks the dates as checked. If a date changes, first booking and weeks to {{ U::TARGET }}% are counted again.</small>
                        </div>
                    </form>
                    <div class="nu-more" style="padding:0 16px 14px">
                        @if($u->listing_id)
                        <form method="POST" action="/admin/sales/new-units/{{ $u->id }}/recount">@csrf<button type="submit" class="nu-link grey">Count again from the bookings</button></form>
                        @endif
                        <form method="POST" action="/admin/sales/new-units/{{ $u->id }}/dismiss">@csrf
                            @if($u->status === 'open')<button type="submit" class="nu-link grey">Not a new unit: take it off the list</button>
                            @else<input type="hidden" name="restore" value="1"><button type="submit" class="nu-link grey">Put it back on the list</button>@endif
                        </form>
                    </div>
                </td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>

<div class="rd-card">
    <details class="rd-note">
        <summary>How to read this page</summary>
        <ul>
            <li><strong>Date signed and date live</strong> are typed by a person. Homemoka holds them nowhere else, so type them on the day. Date live is the first night the unit could be sold.</li>
            <li><strong>First booking</strong> is the day the unit's first booking arrived in Homemoka, and the first night of that stay.</li>
            <li><strong>Reached {{ U::TARGET }}%</strong> is the first {{ U::WINDOW }} nights in a row, on or after the live date, with at least {{ U::NEED }} nights sold. The weeks run from the live date to the end of those {{ U::WINDOW }} nights, so the lowest possible figure is 4.0 weeks.</li>
            <li><strong>Long stay:</strong> the unit reached {{ U::TARGET }}% only because of one stay of {{ \App\Support\RevenueDesk::LONG_STAY }} nights or more. It is left out of the typical figure at the top, which describes short-stay ramp-up.</li>
            <li><strong>Check the dates:</strong> the system opened the record itself when a new listing appeared, and guessed the live date from the day the listing was created. A record you have saved keeps its counted figures; press "Count again from the bookings" to redo them.</li>
        </ul>
    </details>
    @if($dismissed > 0 && $show === 'open')<p class="sub" style="padding-top:0"><a href="/admin/sales/new-units?show=dismissed">Not new units ({{ $dismissed }})</a></p>@endif
</div>
</div>
@endsection

@push('scripts')
<script>
(function(){
    var add = document.getElementById('nu-add'), btn = document.getElementById('nu-add-btn'), cancel = document.getElementById('nu-add-cancel');
    if (btn && add) {
        btn.addEventListener('click', function(){ add.hidden = !add.hidden; if (!add.hidden) { add.querySelector('input[name=building]').focus(); } });
        cancel.addEventListener('click', function(){ add.hidden = true; });
    }
    document.addEventListener('click', function(e){
        var b = e.target.closest('[data-edit]'); if (!b) return;
        var row = document.getElementById('nu-edit-' + b.dataset.edit); if (row) { row.hidden = !row.hidden; }
    });
})();
</script>
@endpush
