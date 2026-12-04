@extends('admin.layout')
@section('title', 'Owner Estimate Requests')
@section('page-title', 'Owner Estimate Requests')

@push('styles')
@include('admin.sales._style')
@endpush

@section('content')
@php
    // A Malaysian mobile number gets a WhatsApp link beside it.
    $wa = function ($phone) { $d = preg_replace('/\D/', '', (string) $phone); if (preg_match('/^01\d{8,9}$/', $d)) { $d = '6' . $d; } return preg_match('/^601\d{8,9}$/', $d) ? $d : null; };
@endphp

<div class="page-header">
    <div>
        <h1>Owner Estimate Requests</h1>
        <p>Requests sent by owners from the estimate form on the website. After each call, pick the outcome, write a short note and press Save.</p>
    </div>
</div>

@php $tabLabels = ['new' => 'New', 'contacted' => 'Contacted', 'meeting' => 'Meeting set', 'signed' => 'Signed', 'unsuitable' => 'Not suitable', 'all' => 'All']; @endphp
<div class="sl-filters">
    @foreach($tabLabels as $key => $label)
        <a href="/admin/setting/estimate{{ $key === 'new' ? '' : '?show=' . $key }}"
           class="btn btn-sm {{ $show === $key ? 'btn-primary' : 'btn-secondary' }}">{{ $label }} ({{ $counts[$key] }})</a>
    @endforeach
</div>

<div class="card">
    <div class="card-header">
        <h2>{{ $show === 'all' ? 'All requests' : $tabLabels[$show] }}</h2>
        <span class="badge badge-blue">{{ $estimates->count() }} shown</span>
    </div>
    @if($estimates->isEmpty())
        <div class="empty-state">
            <p>{{ $show === 'new' ? 'No new requests. All caught up.' : 'No requests here.' }}</p>
        </div>
    @else
    <div class="sl-list">
        @foreach($estimates as $estimate)
        @php
            $status  = (int) $estimate->status;
            $outcome = \App\OtherModel\PropertyEstimate::OUTCOMES[$status] ?? \App\OtherModel\PropertyEstimate::OUTCOMES[\App\OtherModel\PropertyEstimate::STATUS_NEW];
            // Who set the present outcome and when; a row marked before 4 Dec 2026 has only the follow-up record.
            $by   = $estimate->outcome_by ?: $estimate->followed_up_by;
            $when = $estimate->outcome_at ?: $estimate->followed_up_at;
            $w = $wa($estimate->phone);
        @endphp
        <div class="sl-row" id="e{{ $estimate->id }}">
            <div class="sl-who">
                <div class="sl-name">{{ $estimate->name ?: 'No name given' }}</div>
                @if($estimate->phone)<div class="sl-line"><a href="tel:{{ preg_replace('/[^\d+]/', '', $estimate->phone) }}">{{ $estimate->phone }}</a>@if($w)<a class="sl-wa" href="https://wa.me/{{ $w }}" target="_blank" rel="noopener">WhatsApp</a>@endif</div>@endif
                @if($estimate->email)<div class="sl-line"><a href="mailto:{{ $estimate->email }}">{{ $estimate->email }}</a></div>@endif
                <div class="sl-when">{{ optional($estimate->created_at)->format('j M Y, g:i a') }}</div>
            </div>
            <div class="sl-mid">
                <div class="sl-body"><span class="sl-label">Property</span>{{ trim((string) $estimate->address) ?: 'No address given' }}@if($estimate->bedroom)<span class="sl-sub">{{ is_numeric($estimate->bedroom) ? $estimate->bedroom . ' bedroom' . ((int) $estimate->bedroom === 1 ? '' : 's') : $estimate->bedroom }}</span>@endif</div>
                <label class="sl-label sl-note-label" for="note{{ $estimate->id }}">Note</label>
                <textarea class="form-textarea sl-note" id="note{{ $estimate->id }}" name="note" form="eo{{ $estimate->id }}" rows="2" maxlength="{{ \App\OtherModel\PropertyEstimate::NOTE_MAX }}" placeholder="What was said, and the next step">{{ $estimate->note }}</textarea>
            </div>
            <div class="sl-do">
                <span class="badge {{ $outcome['badge'] }}">{{ $outcome['label'] }}</span>
                @if($status !== \App\OtherModel\PropertyEstimate::STATUS_NEW && ($by || $when))
                    <span class="sl-by">{{ $names[$by] ?? 'Staff' }}{{ $when ? ', ' . $when->format('j M, g:i a') : '' }}</span>
                @endif
                <form class="sl-outcome" id="eo{{ $estimate->id }}" action="/admin/setting/estimate/{{ $estimate->id }}/outcome" method="POST">
                    @csrf
                    <label class="sl-label" for="status{{ $estimate->id }}">Outcome</label>
                    <select class="form-select" id="status{{ $estimate->id }}" name="status">
                        @foreach(\App\OtherModel\PropertyEstimate::OUTCOMES as $value => $o)
                            <option value="{{ $value }}" @if($value === $status) selected @endif>{{ $o['label'] }}</option>
                        @endforeach
                    </select>
                </form>
                <div class="sl-btns">
                    <button type="submit" form="eo{{ $estimate->id }}" class="btn btn-primary btn-sm">Save</button>
                    <form action="/admin/setting/estimate/{{ $estimate->id }}" method="POST">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Delete this request? This cannot be undone.')">Delete</button>
                    </form>
                </div>
            </div>
        </div>
        @endforeach
    </div>
    @endif
</div>

@endsection
