@extends('admin.layout')
@section('title', $t->exists ? 'Edit tenancy' : 'Add a tenancy')
@section('page-title', 'Rental tracker')
@include('admin.rentals._styles')

@section('content')
@php
    $v = fn ($k, $d = '') => old($k, $t->exists ? ($t->$k instanceof \Carbon\Carbon ? $t->$k->format('d/m/Y') : $t->$k) : $d);
@endphp
<div class="page-header">
    <div>
        <h1>{{ $t->exists ? 'Edit tenancy' : 'Add a tenancy' }}</h1>
        <p>{{ $t->exists ? $t->unit_label . ' · ' . $t->tenant_name : 'One record for one tenant in one unit, from the start date to the end date of the agreement.' }}</p>
    </div>
    <a class="btn btn-secondary" href="{{ $t->exists ? route('admin.rentals.show', $t) : route('admin.rentals.index') }}">Back</a>
</div>

@if($t->exists && $paid > 0)
<div class="alert alert-error"><div>This tenancy already has {{ $paid }} {{ $paid === 1 ? 'payment' : 'payments' }}. Changing the rent or the due day here changes how <b>every</b> month is judged, the past ones too. When the rent changes on a renewal, close this tenancy and add a new one from the renewal date.</div></div>
@endif

<div class="card rt-pad">
<form method="post" action="{{ $t->exists ? route('admin.rentals.update', $t) : route('admin.rentals.store') }}" autocomplete="off">
    @csrf
    <div class="rt-form">
        <div class="form-group">
            <label class="form-label" for="rt-unit">Unit</label>
            <select class="form-select" id="rt-unit" name="listing_id">
                <option value="">Choose the unit</option>
                @foreach($units as $u)<option value="{{ $u->id }}" @selected((string) $v('listing_id') === (string) $u->id)>{{ $u->name }}</option>@endforeach
            </select>
            <div class="rt-hint">Not in Homemoka yet? Leave this as it is and type the unit's name on the right.</div>
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-label">Unit name as it should show</label>
            <input class="form-input" id="rt-label" type="text" name="unit_label" value="{{ $v('unit_label') }}" maxlength="160">
            <div class="rt-hint">Leave blank to use the name of the unit chosen on the left.</div>
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-name">Tenant's name</label>
            <input class="form-input" id="rt-name" type="text" name="tenant_name" value="{{ $v('tenant_name') }}" maxlength="160" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-phone">Tenant's phone</label>
            <input class="form-input" id="rt-phone" type="text" name="tenant_phone" value="{{ $v('tenant_phone') }}" maxlength="40">
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-start">Start date</label>
            <input class="form-input" id="rt-start" type="text" name="start_date" value="{{ $v('start_date') }}" placeholder="dd/mm/yyyy" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-end">End date</label>
            <input class="form-input" id="rt-end" type="text" name="end_date" value="{{ $v('end_date') }}" placeholder="dd/mm/yyyy" required>
            <div class="rt-hint">The last day of the agreement. On a renewal at the same rent, move this date forward.</div>
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-rent">Monthly rent (RM)</label>
            <input class="form-input" id="rt-rent" type="number" step="0.01" min="0.01" name="monthly_rent" value="{{ $v('monthly_rent') }}" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-due">Due day of the month</label>
            <input class="form-input" id="rt-due" type="number" step="1" min="1" max="31" name="due_day" value="{{ $v('due_day') }}" required>
            <div class="rt-hint">1 to 31. In a shorter month the rent falls due on its last day.</div>
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-dep">Deposit held (RM)</label>
            <input class="form-input" id="rt-dep" type="number" step="0.01" min="0" name="deposit" value="{{ $v('deposit') }}">
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-agent">Agent</label>
            <input class="form-input" id="rt-agent" type="text" name="agent" value="{{ $v('agent') }}" maxlength="160">
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-email">Tenant's email</label>
            <input class="form-input" id="rt-email" type="text" name="tenant_email" value="{{ $v('tenant_email') }}" maxlength="160">
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-note">Take note</label>
            <input class="form-input" id="rt-note" type="text" name="take_note" value="{{ $v('take_note') }}" maxlength="60" placeholder="AGENT, NEW TENANT …">
            <div class="rt-hint">The short label from the workbook's first column. Shows beside the unit on the tracker.</div>
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-res">eZee reservation no. (if there is one)</label>
            <input class="form-input" id="rt-res" type="text" name="ezee_res" value="{{ $v('ezee_res') }}" maxlength="40" placeholder="RES…">
        </div>
        <div class="form-group">
            <label class="form-label" for="rt-folio">eZee folio no. (if there is one)</label>
            <input class="form-input" id="rt-folio" type="text" name="ezee_folio" value="{{ $v('ezee_folio') }}" maxlength="40" placeholder="FN…">
        </div>
        <div class="form-group rt-wide">
            <label class="form-label" for="rt-rem">Remarks</label>
            <textarea class="form-textarea" id="rt-rem" name="remarks" rows="3" maxlength="4000">{{ $v('remarks') }}</textarea>
        </div>
    </div>
    <button class="btn btn-primary">{{ $t->exists ? 'Save tenancy' : 'Add tenancy' }}</button>
</form>
</div>
@endsection
