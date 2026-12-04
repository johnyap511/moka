<?php

namespace App\Support;

use App\EzeeRoom;
use App\EzeeRoomMapping;
use App\Listing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps the room mapping working when a room is renamed in EZEE.
 *
 * A booking is matched to a unit on its room name, and Operations change the
 * label when they need to: "H-10-02" became "H-10-02 (Premium)". The room is the
 * same one — EZEE keeps its unit id — but the new name had no mapping, so on
 * 2 to 4 Dec 2026 twenty-two EkoCheras rooms stopped matching and 47 bookings
 * were left unplaced until someone noticed.
 *
 * Two things follow from the daily room sync:
 *  - a known unit id that comes back under a new name takes over the mapping of
 *    its earlier name, so a rename needs nobody;
 *  - a room with no mapping at all is counted, so a genuinely new room is seen
 *    on the admin pages the same morning.
 *
 * Nothing here guesses from names that look alike. A pair is the same hotel and
 * the same EZEE unit id, or it is not a pair.
 */
class EzeeRoomRenames
{
    private const CACHE_KEY = 'ezee:rooms-need-mapping';

    /** A sync writes every row of a hotel within seconds; an hour is generous. */
    private const SAME_SYNC_SECONDS = 3600;

    /**
     * Give each renamed room the mapping its earlier name had.
     *
     * @return array{carried: array<int,array{hotel:string,old:string,new:string,listing_id:int,archived:bool}>, skipped: array<int,string>}
     */
    public static function carryOver(bool $dryRun = false): array
    {
        $carried = [];
        $skipped = [];

        $mappings = EzeeRoomMapping::all();
        $rowsFor  = $mappings->groupBy(fn ($m) => $m->ezee_group_id . '|' . EzeeUnitMap::key($m->room_name));
        $active   = Listing::active()->pluck('id')->flip();
        $units    = EzeeUnitMap::make();

        foreach (self::liveByUnit() as $set) {
            /** @var EzeeRoom $now */
            $now = $set['live'];

            // Someone has already dealt with this name — mapped it, archived it,
            // or it resolves some other way. Never second-guess a person.
            if ($rowsFor->has($now->ezee_group_id . '|' . EzeeUnitMap::key($now->room_name))
                || $units->listingForRoom((string) $now->hotel_code, (string) $now->room_name)) {
                continue;
            }

            $earlier = collect();

            foreach ($set['earlier'] as $old) {
                foreach ($rowsFor->get($old->ezee_group_id . '|' . EzeeUnitMap::key($old->room_name), []) as $row) {
                    if ($row->listing_id) {
                        $earlier->push($row);
                    }
                }
            }

            if ($earlier->isEmpty()) {
                continue; // never mapped under any name: a new room, counted by needMapping()
            }

            // A unit still in use decides; an archived line only counts when no
            // live one exists, so a retired room stays retired under its new name.
            $live   = $earlier->filter(fn ($row) => $row->archived_at === null);
            $source = $live->isNotEmpty() ? $live : $earlier;
            $ids    = $source->pluck('listing_id')->unique();

            if ($ids->count() !== 1) {
                $skipped[] = "{$now->hotel_code} {$now->room_name}: its earlier names point to different units";
                continue;
            }

            $listingId = (int) $ids->first();
            $archived  = $live->isEmpty();

            if (!$archived && !$active->has($listingId)) {
                $skipped[] = "{$now->hotel_code} {$now->room_name}: the unit it was mapped to is archived";
                continue;
            }

            $from = $source->sortByDesc('id')->first();

            if (!$dryRun) {
                $row = new EzeeRoomMapping([
                    'ezee_group_id'  => $now->ezee_group_id,
                    'room_type_name' => $now->room_type_name,
                    'room_name'      => $now->room_name,
                    'listing_id'     => $listingId,
                ]);
                $row->archived_at = $archived ? $from->archived_at : null;

                // One room that will not save must not stop the others.
                try {
                    $row->save();
                } catch (\Throwable $e) {
                    $skipped[] = "{$now->hotel_code} {$now->room_name}: could not save the mapping";
                    continue;
                }
            }

            $carried[] = [
                'hotel'      => (string) $now->hotel_code,
                'old'        => (string) $from->room_name,
                'new'        => (string) $now->room_name,
                'listing_id' => $listingId,
                'archived'   => $archived,
            ];
        }

        if (!$dryRun) {
            self::forgetCount();
        }

        return ['carried' => $carried, 'skipped' => $skipped];
    }

    /**
     * Rooms EZEE listed in its latest sync that no booking could be matched to:
     * no mapping line of any kind, and no other way to resolve the name.
     * Archive a room on the Room Mapping page to take it off this list.
     *
     * @return Collection<int,EzeeRoom>
     */
    public static function needMapping(): Collection
    {
        $handled = EzeeRoomMapping::all()
            ->filter(fn ($m) => $m->listing_id || $m->archived_at !== null)
            ->map(fn ($m) => $m->ezee_group_id . '|' . EzeeUnitMap::key($m->room_name))
            ->flip();

        $units = EzeeUnitMap::make();

        return self::liveRooms()
            ->reject(fn ($room) => $handled->has($room->ezee_group_id . '|' . EzeeUnitMap::key($room->room_name)))
            ->reject(fn ($room) => $units->listingForRoom((string) $room->hotel_code, (string) $room->room_name) !== null)
            ->sortBy(fn ($room) => $room->hotel_code . '|' . $room->room_name)
            ->values();
    }

    /**
     * The count for the sidebar. Every admin page draws it, so it is kept for a
     * few minutes and can never be the reason a page fails to load.
     */
    public static function needMappingCount(): int
    {
        try {
            return (int) Cache::remember(self::CACHE_KEY, 600, fn () => self::needMapping()->count());
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function forgetCount(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // the count refreshes by itself within minutes
        }
    }

    /** Rooms seen in their own hotel's latest sync. */
    private static function liveRooms(): Collection
    {
        $rooms  = EzeeRoom::all();
        $latest = $rooms->groupBy('hotel_code')->map(fn ($set) => $set->max('last_seen_at'));

        return $rooms->filter(function ($room) use ($latest) {
            $last = $latest->get($room->hotel_code);

            return $room->last_seen_at && $last
                && Carbon::parse($last)->diffInSeconds(Carbon::parse($room->last_seen_at), true) <= self::SAME_SYNC_SECONDS;
        })->values();
    }

    /**
     * For each hotel and EZEE unit id: the name in use now, and the names the
     * same unit carried before. A unit with two names in one sync is left out —
     * that is not a rename, and a person should look at it.
     *
     * @return array<int,array{live:EzeeRoom,earlier:Collection<int,EzeeRoom>}>
     */
    private static function liveByUnit(): array
    {
        $liveIds = self::liveRooms()->pluck('id')->flip();
        $out     = [];

        $byUnit = EzeeRoom::all()
            ->filter(fn ($room) => (string) $room->ezee_unit_id !== '')
            ->groupBy(fn ($room) => $room->hotel_code . '|' . $room->ezee_unit_id);

        foreach ($byUnit as $set) {
            $live = $set->filter(fn ($room) => $liveIds->has($room->id));

            if ($live->count() !== 1 || $set->count() < 2) {
                continue;
            }

            $now = $live->first();

            $out[] = [
                'live'    => $now,
                'earlier' => $set->filter(fn ($room) => $room->id !== $now->id)->sortByDesc('last_seen_at')->values(),
            ];
        }

        return $out;
    }
}
