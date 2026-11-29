@extends('admin.layout')
@section('title', 'Newsletter Lists')
@section('page-title', 'Newsletter Lists')

@push('styles')
<style>
.nl-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;margin-bottom:16px}
.nl-card{padding:20px}.nl-card h2{margin:0 0 4px;font-size:16px}.nl-num{font-size:30px;font-weight:700;color:#111827;line-height:1.1;margin:10px 0 2px}
.nl-sub{font-size:13px;color:#6b7280;margin:0 0 14px;line-height:1.45}
.nl-rules{padding:18px 20px}.nl-rules h2{margin:0 0 8px;font-size:15px}.nl-rules ol{margin:0;padding-left:20px;font-size:14px;line-height:1.6;color:#374151}
.nl-play{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px 28px}.nl-play h3{margin:0 0 6px;font-size:13px;text-transform:uppercase;letter-spacing:.04em;color:#6b7280}
.nl-lim{width:100%;border-collapse:collapse;font-size:13.5px;min-width:0}.nl-lim th{font-weight:600;color:#6b7280;font-size:12px;text-align:left;padding:4px 8px 4px 0}.nl-lim td{padding:5px 8px 5px 0;border-top:1px solid #e5e7eb}
</style>
@endpush

@section('content')
<div class="page-header">
    <div>
        <h1>Newsletter Lists</h1>
        <p>One owner list and one guest list. These are the only two that go into the email service. Download a fresh copy before each newsletter.</p>
    </div>
</div>

<div class="nl-grid">
    <div class="card nl-card">
        <h2>Owners</h2>
        <div class="nl-num">{{ number_format($owners) }}</div>
        <p class="nl-sub">owners with a live unit, {{ number_format($ownerUnits) }} units between them. One row per email address, with their buildings.
            @if($skipped['no_email'] || $skipped['ours'])<br>Left out: {{ $skipped['no_email'] }} with no usable email, {{ $skipped['ours'] }} of our own addresses.@endif</p>
        <a class="btn btn-primary btn-sm" href="/admin/sales/lists/owners">Download owners (Excel)</a>
    </div>
    <div class="card nl-card">
        <h2>Guests</h2>
        <div class="nl-num">{{ number_format($guests) }}</div>
        <p class="nl-sub">guests in one list: {{ number_format($fromRefund) }} ticked "Send me MOKA offers and news" on the deposit refund form, {{ number_format($fromWebsite) }} signed up on the website{{ $fromEarlier ? ', and ' . number_format($fromEarlier) . ' are earlier guests from the old refund form (2022 to 2026)' : '' }}. {{ number_format($guestsMonth) }} asked to join in the last 30 days.</p>
        @if($fromEarlier)
        @php $stayParts = collect(['A: last 6 months', 'B: 6 to 12 months', 'C: 1 to 2 years', 'D: 2 to 3 years', 'E: over 3 years', 'Not known'])->filter(fn ($k) => !empty($byStay[$k]))
            ->map(fn ($k) => e(\Illuminate\Support\Str::contains($k, ': ') ? \Illuminate\Support\Str::after($k, ': ') : 'last stay not known') . ' <strong>' . number_format($byStay[$k]) . '</strong>')->implode(', '); @endphp
        <p class="nl-sub" style="margin-top:-6px">By last stay, for sending in stages: {!! $stayParts !!}. The file has a "Last stay" column, so each group can be sent on its own.</p>
        @endif
        <a class="btn btn-primary btn-sm" href="/admin/sales/lists/guests">Download guests (Excel)</a>
        @php $bl = $brevo['last'] ?? []; @endphp
        <p class="nl-sub" style="margin:10px 0 0">Link to Brevo: <strong>{{ ['off' => 'off', 'show' => 'show only (passes nobody)', 'on' => 'on'][$brevo['mode']] }}</strong>.
            @if($brevo['mode'] === 'off') New guests are loaded into Brevo by hand from the download.
            @else Each night at 3:30 am, new and changed guests on this list are passed to the Brevo list. No email is sent by the link. @endif
            @if($brevo['when'])<br>Last run {{ $brevo['when']->format('j M Y, g:i a') }}: {{ $bl['result'] ?? '' }}{{ !empty($bl['new']) || !empty($bl['changed']) ? ' New ' . ($bl['new'] ?? 0) . ', changed ' . ($bl['changed'] ?? 0) . '.' : '' }}{{ !empty($bl['failed']) ? ' Failed ' . $bl['failed'] . '.' : '' }}@endif</p>
    </div>
</div>

<div class="card nl-rules">
    <h2>Newsletter playbook: check every item before sending</h2>
    <p class="nl-sub" style="margin-bottom:10px">Set by Sam on 29 November 2026, so our emails reach the inbox and our email account is never suspended. If one item is not met, do not send.</p>
    <div class="nl-play">
        <div>
            <h3>Before every send</h3>
            <ol>
                <li>The list is a fresh download from this page. Nobody is added by hand.</li>
                <li>The subject is 30 to 40 characters and says the benefit. No capitals, no "!!!", no "free" or "urgent".</li>
                <li>The sender name is MOKA, and replies go to a real inbox.</li>
                <li>The footer shows why they are getting it, our company address and the unsubscribe link.</li>
                <li>One purpose and one button in the email.</li>
                <li>A test went to our own Gmail first, did not land in spam, and every link was opened on a phone.</li>
            </ol>
        </div>
        <div>
            <h3>Who gets it, and how fast</h3>
            <ol>
                <li>Guests who ticked the offers box: any time.</li>
                <li>Earlier guests who were never asked: newest stays first, at most 300 a day. Group A, then B, then C.</li>
                <li>Groups D and E (over 2 years): only after their addresses have been checked.</li>
                <li>At most one newsletter a month to the same person.</li>
                <li>After every batch, check the three stop lines. If one is crossed, stop.</li>
            </ol>
        </div>
        <div>
            <h3>Stop lines</h3>
            <table class="nl-lim">
                <tr><th></th><th>Our stop line</th><th>The service pauses us at</th></tr>
                <tr><td>Dead addresses (bounces)</td><td>1.5%</td><td>2%</td></tr>
                <tr><td>Unsubscribes</td><td>0.7%</td><td>1%</td></tr>
                <tr><td>Spam complaints</td><td>one complaint</td><td>0.2%</td></tr>
            </table>
            <h3 style="margin-top:14px">Never</h3>
            <ol>
                <li>Send a newsletter from a staff mailbox.</li>
                <li>Buy or borrow a list, or use booking-site relay addresses.</li>
                <li>Remove the unsubscribe link, or email someone who said no.</li>
                <li>Load bank details or other private data into the email service.</li>
            </ol>
        </div>
    </div>
</div>
@endsection
