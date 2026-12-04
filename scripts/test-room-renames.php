<?php
/*
 * Room rename tests (4 Dec 2026). Run: php scripts/test-room-renames.php
 * Uses a database in memory only: it never opens the local copy or the live system,
 * and never calls EZEE. Prints one line per check and exits 1 if any check fails.
 */
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array',
    'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'null'] as $k => $v) {
    putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\EzeeRoomRenames;
use App\Support\EzeeUnitMap;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
    fwrite(STDERR, "Refusing to run: the database is not the in-memory one.\n");
    exit(2);
}

$pass = 0; $fail = 0;
function check(string $what, bool $ok, $got = null) {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $what . ($ok || $got === null ? '' : '  → got ' . json_encode($got)) . "\n";
}

/* ── The few tables the mapping reads, as small as they need to be ── */
Schema::create('listings', function ($t) { $t->id(); $t->string('name'); $t->string('ezee_room_id')->nullable(); $t->timestamp('archived_at')->nullable(); $t->timestamps(); });
Schema::create('ezee_groups', function ($t) { $t->id(); $t->string('name'); $t->string('hotel_code'); $t->string('auth_key')->nullable(); $t->timestamps(); });
Schema::create('ezee_rooms', function ($t) {
    $t->id(); $t->unsignedBigInteger('ezee_group_id')->nullable(); $t->string('hotel_code', 32); $t->string('ezee_room_id', 64)->nullable();
    $t->string('ezee_unit_id', 64)->nullable(); $t->string('room_name'); $t->string('room_type_name')->nullable();
    $t->boolean('is_blocked')->default(false); $t->timestamp('last_seen_at')->nullable(); $t->timestamps();
    $t->unique(['hotel_code', 'room_name']);
});
Schema::create('ezee_room_mappings', function ($t) {
    $t->id(); $t->unsignedBigInteger('ezee_group_id')->nullable(); $t->string('room_type_name')->nullable(); $t->string('room_name')->nullable();
    $t->unsignedBigInteger('listing_id')->nullable(); $t->timestamp('archived_at')->nullable(); $t->timestamps();
    $t->unique(['ezee_group_id', 'room_name']);
});

$today = date('Y-m-d 05:30:00'); $yesterday = date('Y-m-d 05:30:00', strtotime('-1 day')); $longAgo = date('Y-m-d 05:30:00', strtotime('-40 days'));
$eko = DB::table('ezee_groups')->insertGetId(['name' => 'EkoCheras', 'hotel_code' => '19676']);
$bell = DB::table('ezee_groups')->insertGetId(['name' => 'Bell Suites', 'hotel_code' => '20317']);
$L = fn (string $name, $archived = null) => DB::table('listings')->insertGetId(['name' => $name, 'archived_at' => $archived]);
$room = fn (int $group, string $hotel, string $unitId, string $name, string $seen) => DB::table('ezee_rooms')->insertGetId([
    'ezee_group_id' => $group, 'hotel_code' => $hotel, 'ezee_unit_id' => $unitId, 'room_name' => $name, 'room_type_name' => 'Duplex Room', 'last_seen_at' => $seen]);
$map = fn (int $group, string $name, ?int $listing, $archived = null) => DB::table('ezee_room_mappings')->insertGetId([
    'ezee_group_id' => $group, 'room_name' => $name, 'listing_id' => $listing, 'archived_at' => $archived]);
$rowFor = fn (int $group, string $name) => DB::table('ezee_room_mappings')->where('ezee_group_id', $group)->where('room_name', $name)->first();

// 1. An ordinary rename: same unit id, new label.
$l1 = $L('EkoCheras H-10-02');              $room($eko, '19676', 'U1', 'H-10-02', $yesterday);           $room($eko, '19676', 'U1', 'H-10-02 (Premium)', $today);       $map($eko, 'H-10-02', $l1);
// 2. Renamed twice: the mapping sits on the oldest name.
$l2 = $L('EkoCheras J-28-06');              $room($eko, '19676', 'U2', 'J-28-06', $longAgo);             $room($eko, '19676', 'U2', 'J-28-06 (Rental Unit)', $yesterday); $room($eko, '19676', 'U2', 'J-28-06 (Premium) - R', $today); $map($eko, 'J-28-06', $l2);
// 3. A new room nobody has mapped.
$room($eko, '19676', 'U3', 'H-29-19 (Rental)', $today);
// 4. A retired room, archived under its old name, then relabelled.
$l4 = $L('EkoCheras H-01-01');              $room($eko, '19676', 'U4', 'H-01-01', $yesterday);           $room($eko, '19676', 'U4', 'H-01-01 (Closed)', $today);        $map($eko, 'H-01-01', $l4, $longAgo);
// 5. Earlier names disagree about the unit: a person must decide.
$l5a = $L('EkoCheras H-05-05'); $l5b = $L('EkoCheras H-05-06');
$room($eko, '19676', 'U5', 'H-05-05', $longAgo); $room($eko, '19676', 'U5', 'H-05-05 (A)', $yesterday); $room($eko, '19676', 'U5', 'H-05-05 (B)', $today); $map($eko, 'H-05-05', $l5a); $map($eko, 'H-05-05 (A)', $l5b);
// 6. The new name was already dealt with by a person (archived, no unit): leave it.
$l6 = $L('EkoCheras H-06-06');              $room($eko, '19676', 'U6', 'H-06-06', $yesterday);           $room($eko, '19676', 'U6', 'H-06-06 (Store)', $today);         $map($eko, 'H-06-06', $l6); $map($eko, 'H-06-06 (Store)', null, $yesterday);
// 7. The unit it pointed to has been handed back.
$l7 = $L('EkoCheras H-07-07', $longAgo);    $room($eko, '19676', 'U7', 'H-07-07', $yesterday);           $room($eko, '19676', 'U7', 'H-07-07 (Premium)', $today);       $map($eko, 'H-07-07', $l7);
// 8. A hotel whose sync failed today: its last good list still counts as current.
$l8 = $L('Bell Suites 02-20');              $room($bell, '20317', 'B1', 'BS 02-20', $longAgo);           $room($bell, '20317', 'B1', 'BS 02-20 (No Monthly)', $yesterday); $map($bell, 'BS 02-20', $l8);
$room($bell, '20317', 'B2', 'BS 10-09', $yesterday);
// 9. Same unit id in another hotel is another room: never paired across hotels.
$room($bell, '20317', 'U1', 'BS 99-99', $yesterday);
// 10. A room mapped all along is left alone.
$l10 = $L('EkoCheras J-01-01');             $room($eko, '19676', 'U10', 'J-01-01', $today);              $map($eko, 'J-01-01', $l10);

$before = DB::table('ezee_room_mappings')->count();
$dry = EzeeRoomRenames::carryOver(true);
check('a dry run writes nothing', DB::table('ezee_room_mappings')->count() === $before);
check('a dry run reports the four renames it would follow', count($dry['carried']) === 4, $dry['carried']);
check('before the fix, the renamed room cannot be matched', EzeeUnitMap::make()->listingForRoom('19676', 'H-10-02 (Premium)') === null);

$run = EzeeRoomRenames::carryOver();
$new = collect($run['carried'])->keyBy('new');
check('four renames followed', count($run['carried']) === 4, $new->keys());
check('H-10-02 (Premium) now points to the same unit', optional($rowFor($eko, 'H-10-02 (Premium)'))->listing_id == $l1);
check('the old line is kept', optional($rowFor($eko, 'H-10-02'))->listing_id == $l1);
check('a booking in the renamed room now matches', optional(EzeeUnitMap::make()->listingForRoom('19676', 'H-10-02 (Premium)'))->id == $l1);
check('renamed twice: the newest name gets the unit of the oldest', optional($rowFor($eko, 'J-28-06 (Premium) - R'))->listing_id == $l2);
check('a retired room stays retired under its new name', ($r = $rowFor($eko, 'H-01-01 (Closed)')) && $r->listing_id == $l4 && $r->archived_at !== null, $r);
check('a retired room is not matched to a unit', EzeeUnitMap::make()->listingForRoom('19676', 'H-01-01 (Closed)') === null);
check('disagreeing earlier names are not followed', $rowFor($eko, 'H-05-05 (B)') === null && collect($run['skipped'])->contains(fn ($s) => str_contains($s, 'H-05-05 (B)')), $run['skipped']);
check('a name a person already dealt with is left alone', ($r = $rowFor($eko, 'H-06-06 (Store)')) && $r->listing_id === null);
check('a unit handed back is not mapped again', $rowFor($eko, 'H-07-07 (Premium)') === null && collect($run['skipped'])->contains(fn ($s) => str_contains($s, 'H-07-07 (Premium)')), $run['skipped']);
check('the hotel whose sync failed today is still followed', optional($rowFor($bell, 'BS 02-20 (No Monthly)'))->listing_id == $l8);
check('the same unit id in another hotel is never paired', $rowFor($bell, 'BS 99-99') === null);
check('the new mapping carries the property', optional($rowFor($eko, 'H-10-02 (Premium)'))->ezee_group_id == $eko);

$again = EzeeRoomRenames::carryOver();
check('a second run changes nothing', count($again['carried']) === 0 && DB::table('ezee_room_mappings')->count() === $before + 4, $again['carried']);

$need = EzeeRoomRenames::needMapping()->map(fn ($r) => $r->room_name)->values()->all();
sort($need);
$expect = ['BS 10-09', 'BS 99-99', 'H-05-05 (B)', 'H-07-07 (Premium)', 'H-29-19 (Rental)'];
check('rooms that need mapping: the new ones and the ones a person must decide', $need === $expect, $need);
check('old names no longer in EZEE are not listed', !in_array('H-10-02', $need, true) && !in_array('J-28-06', $need, true));
check('the sidebar count agrees', EzeeRoomRenames::needMappingCount() === 5, EzeeRoomRenames::needMappingCount());

$map($eko, 'H-29-19 (Rental)', $l10);
check('the count is kept for a few minutes', EzeeRoomRenames::needMappingCount() === 5);
EzeeRoomRenames::forgetCount();
check('after a save the count is refreshed', EzeeRoomRenames::needMappingCount() === 4, EzeeRoomRenames::needMappingCount());
$map($bell, 'BS 10-09', null, $today);
EzeeRoomRenames::forgetCount();
check('archiving a room takes it off the list', EzeeRoomRenames::needMappingCount() === 3, EzeeRoomRenames::needMappingCount());

// The command, with every hotel filtered out so EZEE is never called: only the rename step runs.
$code = Artisan::call('ezee:sync-rooms', ['--hotel' => 'none', '--dry-run' => true]);
$out = Artisan::output();
check('the room sync runs the rename step and reports rooms that need mapping', $code === 0 && str_contains($out, '3 room(s) need mapping'), $out);

Schema::drop('ezee_rooms');
check('a broken table cannot break an admin page', (function () { EzeeRoomRenames::forgetCount(); return EzeeRoomRenames::needMappingCount() === 0; })());
$code = Artisan::call('ezee:sync-rooms', ['--hotel' => 'none', '--dry-run' => true]);
check('and cannot fail the room sync', $code === 0 && str_contains(Artisan::output(), 'Could not follow renames'));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
