{{--
    Rooms EZEE lists that Homemoka cannot match to a unit. Bookings in such a
    room stay unassigned until it is mapped, so this is shown where staff will
    see it the same morning. Pass ['names' => true] to list the rooms.
--}}
@php
    $roomsToMap = collect();
    try {
        if (admin_can('ezee.manage') && \App\Support\EzeeRoomRenames::needMappingCount() > 0) {
            $roomsToMap = \App\Support\EzeeRoomRenames::needMapping();
        }
    } catch (\Throwable $e) {
        $roomsToMap = collect();
    }
@endphp
@if($roomsToMap->isNotEmpty())
<div class="alert alert-warning" style="margin-bottom:16px;align-items:flex-start">
    <div>
        <strong>{{ $roomsToMap->count() }} {{ $roomsToMap->count() === 1 ? 'room needs' : 'rooms need' }} mapping.</strong>
        Bookings in {{ $roomsToMap->count() === 1 ? 'this room' : 'these rooms' }} stay unassigned until {{ $roomsToMap->count() === 1 ? 'it is' : 'they are' }} mapped to a unit, or archived if we do not manage {{ $roomsToMap->count() === 1 ? 'it' : 'them' }}.
        @if(!empty($names))
            <div style="margin-top:6px">{{ $roomsToMap->take(30)->map(fn ($r) => $r->room_name)->implode(', ') }}{{ $roomsToMap->count() > 30 ? ' and more' : '' }}</div>
        @else
            <a href="/admin/ezee/room-mapping" style="color:inherit;text-decoration:underline;font-weight:600">Open Room Mapping</a>
        @endif
    </div>
</div>
@endif
