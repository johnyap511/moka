@extends('loyalty._shell')
@section('title', $closed ? 'Card closed' : 'Card not available')

@section('body')
<div class="card center">
    @if($closed)
        <h1>This card is closed.</h1>
        <p class="muted" style="margin-top:8px">If you think this is a mistake, please message our front desk on WhatsApp or call +603 6789 2288.</p>
    @else
        <h1>This card is not available.</h1>
        <p class="muted" style="margin-top:8px">Please check the link in your message, or ask our front desk to send it again.</p>
    @endif
</div>
@endsection
