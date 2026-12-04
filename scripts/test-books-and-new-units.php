<?php
/*
 * Tests for the nightly on-the-books snapshot and the new-units record (4 Dec 2026).
 * Run: php scripts/test-books-and-new-units.php
 * Uses a database in memory only: it never opens the local copy or the live system.
 * Every unit, booking and date below is made up. Prints one line per check and exits 1
 * if any check fails.
 */
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array',
    'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'] as $k => $v) {
    putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\Admin\NewUnitsController;
use App\Support\BooksSnapshot;
use App\Support\UnitLaunches;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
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
$near = fn ($a, $b) => abs((float) $a - (float) $b) < 0.005;

/* ── Before the tables exist (a deploy without --migrate): the page must still open ── */
check('pickup() gives nothing, without an error, when the tables are missing', BooksSnapshot::pickup() === null);

/* ── The few existing tables these builds read, as small as they need to be ── */
Schema::create('listings', function ($t) {
    $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('name'); $t->string('room_type')->nullable();
    $t->tinyInteger('status')->default(1); $t->dateTime('archived_at')->nullable(); $t->timestamps();
});
Schema::create('bookings', function ($t) {
    $t->id(); $t->unsignedBigInteger('listing_id'); $t->string('folio_no')->nullable(); $t->string('source')->nullable();
    $t->decimal('price_night', 9, 2)->default(0); $t->decimal('cleaning_fee', 9, 2)->default(0);
    $t->tinyInteger('status')->default(5); $t->string('check_in')->nullable(); $t->string('check_out')->nullable(); $t->timestamps();
});
Schema::create('ezee_bookings', function ($t) {
    $t->id(); $t->unsignedBigInteger('book_id')->nullable(); $t->string('Start')->nullable(); $t->string('RoomTypeName', 300)->nullable();
});
Schema::create('users', function ($t) { $t->id(); $t->string('name')->nullable(); $t->string('admin_role')->nullable(); $t->timestamps(); });
Artisan::call('migrate', ['--path' => 'database/migrations/2026_12_04_000002_create_books_and_launch_tables.php', '--force' => true]);
check('the four new tables are created', Schema::hasTable('books_snapshots') && Schema::hasTable('books_forecasts') && Schema::hasTable('books_snapshot_runs') && Schema::hasTable('unit_launches'));

$unit = function (string $name, string $created, array $more = []) {
    return DB::table('listings')->insertGetId(['name' => $name, 'status' => 1, 'created_at' => $created, 'updated_at' => $created] + $more);
};
$book = function (int $listing, string $in, string $out, float $rate, array $more = []) {
    // what the test passes in $more (a status, a folio) wins over the defaults
    $id = DB::table('bookings')->insertGetId(array_diff_key($more, ['made' => 1, 'room' => 1]) + ['listing_id' => $listing, 'check_in' => $in, 'check_out' => $out,
        'price_night' => $rate, 'status' => 5, 'created_at' => $more['made'] ?? '2026-12-01 10:00:00', 'updated_at' => now()]);
    if (!empty($more['room'])) {
        DB::table('ezee_bookings')->insert(['book_id' => $id, 'Start' => $in, 'RoomTypeName' => $more['room']]);
    }
    return $id;
};

Carbon::setTestNow('2026-12-10 23:40:00');
$today = Carbon::parse('2026-12-10');

$eko1   = $unit('EkoCheras H-10-01', '2024-03-01');
$eko2   = $unit('Ekocheras H-10-02', '2024-03-01');           // typed with a small c: the same building
$studio = $unit('EkoCheras J-05-05', '2024-03-01');
$forum  = $unit('Forum RS-01-01', '2023-01-01');
$extra  = $unit('Forum Extra Room 1', '2023-01-01');           // company listing: never counted
$mesa1  = $unit('Mesahill PA-38-10', '2026-10-17');           // a new unit
$mesa2  = $unit('Mesahill PA-38-11', '2026-10-17');           // new, and nothing booked yet
$gone   = $unit('Forum RS-09-09', '2023-01-01', ['archived_at' => '2026-06-01 00:00:00']);
$longName = str_repeat('Very Long Room Type Name ', 8);        // 200 characters: longer than the column

$a = $book($eko1, '2026-12-12', '2026-12-14', 150, ['room' => 'EC- Duplex']);
$b = $book($eko2, '2026-12-12', '2026-12-13', 160, ['room' => 'EC- Duplex']);
$book($studio, '2026-11-20', '2026-12-01', 100, ['folio_no' => 'F3', 'room' => 'EC- Studio']);   // a tenancy keyed month by month:
$book($studio, '2026-12-01', '2026-12-31', 100, ['folio_no' => 'F3', 'room' => 'EC- Studio']);   // one stay of 41 nights
$book($forum, '2026-12-11', '2026-12-12', 200, ['room' => 'FR- ' . $longName]);
$book($forum, '2026-12-13', '2026-12-15', 999, ['status' => 1]);                                  // cancelled
$book($forum, '2026-12-20', '2026-12-20', 50);                                                    // day use: no night
$book($extra, '2026-12-12', '2026-12-13', 300);
$book($gone, '2026-12-12', '2026-12-13', 300);
// Mesahill PA-38-10, live 17 Oct: nights sold so that the 28 nights ending 14 Nov are the first with 17 sold
$book($mesa1, '2026-10-20', '2026-10-25', 90, ['made' => '2026-10-18 09:00:00']);
$book($mesa1, '2026-11-01', '2026-11-10', 90, ['made' => '2026-10-28 09:00:00']);
$book($mesa1, '2026-11-12', '2026-11-20', 90, ['made' => '2026-11-05 09:00:00']);

/* ── 1. The nightly snapshot ── */
echo "\nSnapshot\n";
check('a name longer than its column is cut, an empty one gets a word', mb_strlen(BooksSnapshot::fit($longName, 100)) === 100 && BooksSnapshot::fit('  ', 60, 'Other') === 'Other');
check('nothing saved yet: the page says so instead of failing', (BooksSnapshot::pickup($today)['state'] ?? null) === 'none');

$r = BooksSnapshot::take($today);
$groups = DB::table('books_snapshots')->where('snapshot_date', '2026-12-10')->select('building', 'room_type')->distinct()->get();
check('the run finished and skipped nothing', $r['ok'] && $r['failed'] === 0, $r);
check('four groups: EkoCheras Duplex, EkoCheras Studio, Forum, Mesahill', $groups->count() === 4, $groups);
check('97 stay dates a group: 7 nights back and 90 ahead', $r['rows'] === 4 * 97 && DB::table('books_snapshots')->count() === 4 * 97, $r['rows']);
check('the window runs from 3 Dec to 9 Mar', DB::table('books_snapshots')->min('stay_date') === '2026-12-03' && DB::table('books_snapshots')->max('stay_date') === '2027-03-09');
$cell = fn (string $snap, string $stay, string $b, string $room) => DB::table('books_snapshots')->where(['snapshot_date' => $snap, 'stay_date' => $stay, 'building' => $b, 'room_type' => $room])->first();
$c = $cell('2026-12-10', '2026-12-12', 'EkoCheras', 'Duplex');
check('12 Dec, EkoCheras Duplex: 2 short nights, RM 310, both spellings of the building together', $c && (int) $c->short_nights === 2 && $near($c->short_revenue, 310) && (int) $c->units_live === 2, $c);
$c = $cell('2026-12-10', '2026-12-13', 'EkoCheras', 'Duplex');
check('13 Dec, EkoCheras Duplex: 1 short night, RM 150', $c && (int) $c->short_nights === 1 && $near($c->short_revenue, 150), $c);
$c = $cell('2026-12-10', '2026-12-05', 'EkoCheras', 'Studio');
check('the month-by-month tenancy is a long stay, kept apart from short stays', $c && (int) $c->long_nights === 1 && $near($c->long_revenue, 100) && (int) $c->short_nights === 0, $c);
$forumRoom = DB::table('books_snapshots')->where('building', 'Forum')->value('room_type');
check('the 200-character room type is stored cut to 100', mb_strlen($forumRoom) === 100, mb_strlen($forumRoom));
$c = $cell('2026-12-10', '2026-12-11', 'Forum', $forumRoom);
check('11 Dec, Forum: 1 night, RM 200', $c && (int) $c->short_nights === 1 && $near($c->short_revenue, 200), $c);
$c = $cell('2026-12-10', '2026-12-13', 'Forum', $forumRoom);
check('a cancelled booking is not on the books', $c && (int) $c->short_nights === 0 && $near($c->short_revenue, 0), $c);
$c = $cell('2026-12-10', '2026-12-12', 'Forum', $forumRoom);
check('the extra room and the archived unit are left out', $c && (int) $c->short_nights === 0 && (int) $c->units_live === 1, $c);
$c = $cell('2026-12-10', '2026-12-12', 'Mesahill', 'Other');
check('Mesahill: 2 units live, 1 trading (one has never had a booking), room type unknown = Other', $c && (int) $c->units_live === 2 && (int) $c->units_trading === 1, $c);
$run = DB::table('books_snapshot_runs')->where('snapshot_date', '2026-12-10')->first();
check('the run is recorded: rows, groups, nothing skipped', $run && (int) $run->rows === 388 && (int) $run->groups === 4 && (int) $run->failed === 0 && $run->note === null, $run);

$f = DB::table('books_forecasts')->where('snapshot_date', '2026-12-10')->get()->keyBy('building');
check('the forecast is saved for the whole portfolio and each building', $f->count() === 4 && isset($f['All buildings'], $f['EkoCheras'], $f['Forum'], $f['Mesahill']), $f->keys());
// December on the books: 150×2 + 160 + 100×30 (studio) + 200 (Forum) = 3,660
check('December on the books, all buildings: RM 3,660', $near($f['All buildings']->on_books, 3660), $f['All buildings']->on_books);
check('likely finish = on the books + what normally still arrives', $near($f['All buildings']->likely_finish, $f['All buildings']->on_books + $f['All buildings']->expected_pickup) && $f['All buildings']->month === '2026-12' && (int) $f['All buildings']->days_left === 22, $f['All buildings']);

$before = DB::table('bookings')->get()->toJson();
BooksSnapshot::take($today);
check('running it twice on one day leaves no doubles', DB::table('books_snapshots')->count() === 388 && DB::table('books_snapshot_runs')->count() === 1 && DB::table('books_forecasts')->count() === 4);
check('the snapshot changes no booking', DB::table('bookings')->get()->toJson() === $before);

/* ── 2. The next night: pickup ── */
echo "\nPickup\n";
Carbon::setTestNow('2026-12-11 23:40:00');
$book($eko2, '2026-12-14', '2026-12-16', 170, ['room' => 'EC- Duplex']);      // a new booking: +2 nights, +RM 340
DB::table('bookings')->where('id', $b)->update(['status' => 1]);              // and one cancelled: −1 night, −RM 160
// One group is made to fail, to prove the rest is still saved.
DB::statement("CREATE TRIGGER made_up_failure BEFORE INSERT ON books_snapshots WHEN NEW.building = 'Forum' AND NEW.snapshot_date = '2026-12-11' BEGIN SELECT RAISE(ABORT, 'made-up failure'); END");
$r = BooksSnapshot::take(Carbon::parse('2026-12-11'));
check('one group fails: the run carries on and saves the other three', $r['ok'] && $r['failed'] === 1 && $r['rows'] === 3 * 97, $r);
$run = DB::table('books_snapshot_runs')->where('snapshot_date', '2026-12-11')->first();
check('the failed group is named in the run note', $run && (int) $run->failed === 1 && str_contains((string) $run->note, 'group Forum'), $run->note ?? null);
check('the page is told the last snapshot skipped something', (BooksSnapshot::pickup(Carbon::parse('2026-12-12'))['trouble'] ?? null) !== null);
DB::statement('DROP TRIGGER made_up_failure');
$r = BooksSnapshot::take(Carbon::parse('2026-12-11'));
check('run again once the fault is gone: all four groups, no doubles', $r['failed'] === 0 && DB::table('books_snapshots')->where('snapshot_date', '2026-12-11')->count() === 388 && DB::table('books_snapshot_runs')->count() === 2, $r);

$p = BooksSnapshot::pickup(Carbon::parse('2026-12-12'));
$eko = collect($p['rows'])->firstWhere('building', 'EkoCheras');
check('pickup reads the last snapshot (11 Dec) for the next 30 nights', $p['state'] === 'ok' && $p['asOf']->toDateString() === '2026-12-11' && $p['to']->toDateString() === '2027-01-09' && !$p['stale'] && !$p['trouble']);
check('EkoCheras since the night before: +1 night (2 booked, 1 cancelled), +RM 180', $eko && $eko['d1']['sn'] === 1 && $near($eko['d1']['sr'], 180), $eko['d1'] ?? null);
check('EkoCheras on the books: 4 short nights RM 640, long stay 20 nights', $eko && $eko['now']['sn'] === 4 && $near($eko['now']['sr'], 640) && $eko['now']['ln'] === 20, $eko['now'] ?? null);
check('the seven-night column waits until eight nights are saved', $p['has1'] && !$p['has7'] && $eko['d7'] === null && $p['total']['d7'] === null && $p['nights'] === 2);
check('the total row adds the buildings', $p['total']['d1']['sn'] === 1 && $p['total']['units'] === 5, $p['total']);
check('three days with no run: the page is told the snapshot is stale', BooksSnapshot::pickup(Carbon::parse('2026-12-14'))['stale'] === true);
check('the command runs and reports', Artisan::call('books:snapshot') === 0 && str_contains(Artisan::output(), '388 rows'));

/* ── 3. New units: signed to live ── */
echo "\nNew units\n";
Carbon::setTestNow('2026-12-10 07:20:00');
check('a unit name splits into building and unit', UnitLaunches::nameParts('Mesahill PA-38-10') === ['Mesahill', 'PA-38-10'] && UnitLaunches::nameParts('Ekocheras H-10-02') === ['EkoCheras', 'H-10-02']);
// Typed by a person on signing day, before anyone tied it to a listing.
$typed = DB::table('unit_launches')->insertGetId(['building' => 'EkoCheras', 'unit' => 'h 10 01', 'signed_on' => '2026-12-01', 'live_on' => '2026-12-05', 'status' => 'open', 'origin' => 'staff', 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
$r = UnitLaunches::sync($today);
check('a draft is opened for each new listing only (2 Mesahill), not for old units or the extra room', $r['drafted'] === 2 && DB::table('unit_launches')->where('origin', 'auto')->count() === 2, $r);
check('the hand-typed record is tied to its listing by name', $r['linked'] === 1 && (int) DB::table('unit_launches')->where('id', $typed)->value('listing_id') === $eko1, $r);
$m1 = DB::table('unit_launches')->where('listing_id', $mesa1)->first();
check('a draft starts with the listing\'s created date as the live date, and waits for a person', $m1->live_on === '2026-10-17' && $m1->confirmed_at === null && $m1->building === 'Mesahill' && $m1->unit === 'PA-38-10', $m1);
check('first booking: the day it came in (18 Oct) and its first night (20 Oct)', $m1->first_booked_on === '2026-10-18' && $m1->first_stay_on === '2026-10-20', $m1);
check('reached 60% on 14 Nov: 17 of the 28 nights sold, 4.1 weeks from the live date', $m1->reached_60_on === '2026-11-14' && $near($m1->weeks_to_60, 4.1) && !(int) $m1->by_long_stay, $m1);
$m2 = DB::table('unit_launches')->where('listing_id', $mesa2)->first();
check('a unit with no booking has nothing counted yet', $m2->first_booked_on === null && $m2->reached_60_on === null, $m2);
check('and shows 0% of its last 28 nights', UnitLaunches::figures($mesa2, null, '2026-10-17', $today)['last28'] === 0);
$r2 = UnitLaunches::sync($today);
check('running the count again opens nothing twice', $r2['drafted'] === 0 && $r2['linked'] === 0 && DB::table('unit_launches')->count() === 3, $r2);

// A unit that fills at once with a tenancy: reached, but marked as a long stay.
$f = UnitLaunches::figures($studio, null, '2026-11-20', Carbon::parse('2026-12-25'));
check('a tenancy from day one: 4.0 weeks, marked as a long stay', $f['reached_60_on'] === '2026-12-17' && $near($f['weeks_to_60'], 4.0) && $f['by_long_stay'] === true, $f);
$f = UnitLaunches::figures($studio, null, '2026-11-20', $today);
check('fewer than 28 nights live: not reached yet, however full', $f['reached_60_on'] === null && $f['last28'] === 100 && $f['nights_live'] === 20, $f);
check('no dates typed: nothing is counted, nothing fails', UnitLaunches::figures($eko1, null, null, $today)['first_booked_on'] === null);

// A confirmed record keeps its figures; a draft follows the bookings.
DB::table('unit_launches')->where('id', $m1->id)->update(['confirmed_at' => now()]);
DB::table('bookings')->where('listing_id', $mesa1)->update(['status' => 1]);
UnitLaunches::sync($today);
check('a confirmed record keeps its counted figures when bookings change later', DB::table('unit_launches')->where('id', $m1->id)->value('reached_60_on') === '2026-11-14');
UnitLaunches::count(DB::table('unit_launches')->where('id', $m1->id)->first(), $today, true);
check('"Count again" starts from the bookings as they are now', DB::table('unit_launches')->where('id', $m1->id)->value('reached_60_on') === null);
DB::table('bookings')->where('listing_id', $mesa1)->update(['status' => 5]);
UnitLaunches::count(DB::table('unit_launches')->where('id', $m1->id)->first(), $today, true);

// One bad record must not stop the others.
$bad = DB::table('unit_launches')->insertGetId(['listing_id' => $forum, 'building' => 'Forum', 'unit' => 'RS-01-01', 'live_on' => 'not a date', 'status' => 'open', 'origin' => 'staff', 'created_at' => now(), 'updated_at' => now()]);
$r = UnitLaunches::sync($today);
check('one unreadable record is skipped; the other three are still counted', $r['failed'] === 1 && $r['counted'] === 3 && str_contains($r['notes'][0] ?? '', 'record #' . $bad), $r);
DB::table('unit_launches')->where('id', $bad)->delete();
check('the command runs and reports', Artisan::call('units:launch-count') === 0 && str_contains(Artisan::output(), '3 counted'));

$sum = UnitLaunches::summary(DB::table('unit_launches')->where('status', 'open')->get(), $today);
check('top of the page: 1 signed this month, 1 went live this month, typical 4.1 weeks from 1 unit, 2 still filling', $sum['signed'] === 1 && $sum['live'] === 1 && $near($sum['weeks'], 4.1) && $sum['weeksOf'] === 1 && $sum['ramping'] === 2, $sum);

/* ── 4. The page's own rules ── */
echo "\nPage\n";
$user = new App\User(); $user->id = 1; $user->admin_role = 'business_development';
Auth::setUser($user);
$ctl = new NewUnitsController();
$post = function (string $method, array $data, ...$args) use ($ctl) {
    $req = Request::create('/admin/sales/new-units', 'POST', $data);
    $req->setLaravelSession(app('session')->driver('array'));
    app()->instance('request', $req);
    try {
        $ctl->$method($req, ...$args);
        return 'saved';
    } catch (Illuminate\Validation\ValidationException $e) {
        return 'refused: ' . implode(' ', array_keys($e->errors()));
    }
};
check('a new unit can be added before its listing exists', $post('store', ['building' => 'Forum', 'unit' => 'SS-40-01', 'signed_on' => '2026-12-09']) === 'saved'
    && DB::table('unit_launches')->where('unit', 'SS-40-01')->where('origin', 'staff')->whereNull('listing_id')->whereNotNull('confirmed_at')->count() === 1);
$n = DB::table('unit_launches')->count();
$post('store', ['building' => 'forum', 'unit' => 'ss 40 01', 'signed_on' => '2026-12-09']);
check('the same unit typed twice is not added twice', DB::table('unit_launches')->count() === $n);
check('a unit with no name is refused', str_starts_with($post('store', ['building' => '', 'unit' => '']), 'refused') && DB::table('unit_launches')->count() === $n);
check('a date that is not a date is refused', $post('store', ['building' => 'Forum', 'unit' => 'SS-40-02', 'signed_on' => '9 Dec']) === 'refused: signed_on');
check('a listing that already has a record is refused', $post('store', ['building' => 'Forum', 'unit' => 'SS-40-03', 'listing_id' => $mesa1]) === 'refused: listing_id');
$post('store', ['building' => str_repeat('B', 90), 'unit' => str_repeat('U', 90), 'room_type' => str_repeat('R', 150), 'note' => 'long names']);
$long = DB::table('unit_launches')->where('note', 'long names')->first();
check('names longer than their columns are cut, not refused', $long && mb_strlen($long->building) === 60 && mb_strlen($long->unit) === 60 && mb_strlen($long->room_type) === 100, $long);

// Sam corrects the Mesahill draft: signed 1 Oct, live 24 Oct. The figures are counted again from the new live date.
$post('update', ['building' => 'Mesahill', 'unit' => 'PA-38-10', 'signed_on' => '2026-10-01', 'live_on' => '2026-10-24', 'listing_id' => $mesa1], $m1->id);
$m1 = DB::table('unit_launches')->where('id', $m1->id)->first();
// From 24 Oct the first 28 nights with 17 sold end on 20 Nov: 20–24 Oct (1 night left in the window), 1–9 Nov (9), 12–19 Nov (8) = 18 ≥ 17 at 19 Nov
check('saving new dates confirms the record and counts again from the new live date', $m1->confirmed_at !== null && (int) $m1->confirmed_by === 1 && $m1->signed_on === '2026-10-01' && $m1->live_on === '2026-10-24'
    && $m1->reached_60_on !== null && $m1->reached_60_on > '2026-11-14' && (float) $m1->weeks_to_60 >= 4.0, $m1);
$kept = $m1->reached_60_on;
$post('update', ['building' => 'Mesahill', 'unit' => 'PA-38-10', 'signed_on' => '2026-10-01', 'live_on' => '2026-10-24', 'listing_id' => $mesa1, 'note' => 'first Mesahill unit'], $m1->id);
check('saving only a note keeps the counted figures', DB::table('unit_launches')->where('id', $m1->id)->value('reached_60_on') === $kept && DB::table('unit_launches')->where('id', $m1->id)->value('note') === 'first Mesahill unit');
$req = Request::create('/x', 'POST'); $req->setLaravelSession(app('session')->driver('array')); app()->instance('request', $req);
$ctl->dismiss($req, $m2->id);
check('"Not a new unit" hides the record and deletes nothing', DB::table('unit_launches')->where('id', $m2->id)->value('status') === 'dismissed');
UnitLaunches::sync($today);
check('a hidden record is not opened again by the daily count', DB::table('unit_launches')->where('listing_id', $mesa2)->count() === 1);
check('none of this changed a booking or a listing', DB::table('bookings')->where('status', 5)->count() === 11 && DB::table('listings')->count() === 8, [DB::table('bookings')->where('status', 5)->count(), DB::table('listings')->count()]);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
