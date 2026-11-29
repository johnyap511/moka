@extends('loyalty._shell')
@section('title', 'Your MOKA Card')
@section('head')
<link rel="manifest" href="/card/{{ $card->token }}/app.webmanifest">
@endsection

@section('body')
@php
    $left  = max(0, $need - $filled);
    $state = $reward->status ?? null;   // ready, used, expired, cancelled, or none yet
    $tick  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
    $wa    = '<svg viewBox="0 0 24 24"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.6.8-.8 1-.3.2-.5.1a6.7 6.7 0 01-3.3-2.9c-.3-.4.3-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 00-.7.3 3 3 0 00-.9 2.2 5.2 5.2 0 001.1 2.7 11.9 11.9 0 004.5 4c1.7.7 2.3.8 3.1.7a2.7 2.7 0 001.8-1.3 2.2 2.2 0 00.1-1.2c0-.1-.2-.2-.4-.3z"/></svg>';
@endphp

<div class="card">
    <h1>Hi {{ $card->first_name }}</h1>
    <div class="who">Your MOKA card · mobile {{ $card->maskedPhone() }}</div>

    <div class="stamps" role="img" aria-label="{{ $filled }} of {{ $need }} stamps">
        @for($i = 1; $i <= $need; $i++)
            <div class="stamp {{ $i <= $filled ? 'on' : '' }}">{!! $i <= $filled ? $tick : $i !!}</div>
        @endfor
        <div class="gift {{ $filled >= $need ? 'on' : '' }}" title="Free night">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v8H4v-8M2 7h20v5H2zM12 20V7M12 7H8.5a2.5 2.5 0 110-5C11 2 12 7 12 7zm0 0h3.5a2.5 2.5 0 100-5C13 2 12 7 12 7z"/></svg>
        </div>
    </div>
    <div class="legend"><span>1 night = 1 stamp</span><span>Free night</span></div>

    @if($state === 'ready')
        <div class="ready">
            <b>Your free night is ready.</b>
            It covers the room rate up to RM {{ number_format($reward->value_cap, 0) }}. Use it by {{ $reward->use_by->format('j M Y') }}.
        </div>
        <p class="muted">Message us with your dates and say you would like to use your free night.</p>
    @elseif($state === 'used')
        <p class="state">You used your free night{{ $reward->night ? ' on ' . $reward->night->format('j M Y') : '' }}.</p>
        <p class="muted">Thank you for staying with MOKA. We hope to see you again soon.</p>
    @elseif($state === 'expired')
        <p class="state">Your free night was not used by {{ $reward->use_by->format('j M Y') }}.</p>
        <p class="muted">Message us and we will see how we can help.</p>
    @elseif($filled === 0)
        <p class="state">Collect {{ $need }} stamps for a free night.</p>
        <p class="muted">Your first stamp shows here after your next direct stay.</p>
    @else
        <p class="state">{{ $filled }} of {{ $need }} stamps. {{ $left }} more {{ $left === 1 ? 'night' : 'nights' }} to your free night.</p>
        <p class="muted">New stamps show here after you check out.</p>
    @endif

    <a class="btn" href="{{ $whatsapp }}" rel="noopener">{!! $wa !!} Book on WhatsApp</a>
</div>

<div class="card">
    <h2>How it works</h2>
    <ol class="how">
        <li>Book directly with MOKA: WhatsApp, phone or walk-in. Give us this mobile number.</li>
        <li>Each night of a stay of 1 to {{ $maxStay }} nights is one stamp.</li>
        <li>{{ $need }} stamps give you 1 free night.</li>
    </ol>
</div>

<div class="card">
    <h2>Good to know</h2>
    <ul class="small">
        <li>Bookings made on Booking.com, Agoda, Airbnb or any other site do not earn stamps.</li>
        <li>A night booked with a discount or a promo code does not earn a stamp.</li>
        <li>Two rooms on the same night are one stamp.</li>
        <li>The free night covers the room rate, up to the average rate of your {{ $need }} stamped nights. The cleaning fee and the refundable deposit are paid as usual.</li>
        <li>The free night cannot be used on public holidays and festive dates, and depends on a room being free.</li>
        <li>MOKA may change or end the card. A free night you have already earned stays yours until its date.</li>
    </ul>
</div>

<p class="tip">Tip: add this page to your home screen and it opens like an app. In your browser menu, choose "Add to Home Screen".</p>
@endsection
