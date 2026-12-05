<?php
/*
 * Price hold tests (5 Dec 2026). Run: php scripts/test-price-hold.php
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

use App\Support\PriceHold;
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

echo "Before the table exists\n";
check('no table: nothing is held, and nothing breaks', PriceHold::any([70467, 1]) === false);

echo "The migration\n";
Schema::create('bookings', function ($t) { $t->id(); $t->string('source')->nullable(); $t->date('check_in')->nullable(); $t->timestamps(); });
DB::table('bookings')->insert([
    ['id' => 70467, 'source' => 'Airbnb',      'check_in' => '2026-11-02'],   // on the list: held
    ['id' => 72483, 'source' => 'Airbnb',      'check_in' => '2026-11-20'],   // on the list: held
    ['id' => 71886, 'source' => 'Booking.com', 'check_in' => '2026-11-07'],   // same id in another copy, not Airbnb: left out
    ['id' => 73066, 'source' => 'Airbnb',      'check_in' => '2026-10-30'],   // same id, not a November stay: left out
    ['id' => 5,     'source' => 'Airbnb',      'check_in' => '2026-11-05'],   // not on the list
]);
$migration = require __DIR__ . '/../database/migrations/2026_12_05_000001_create_booking_price_holds.php';
$migration->up();
PriceHold::forget();
$rows = DB::table('booking_price_holds')->orderBy('booking_id')->pluck('booking_id')->all();
check('only listed bookings that are November Airbnb stays here are held', $rows == [70467, 72483], $rows);
$migration->up();
check('running it twice adds nothing', DB::table('booking_price_holds')->count() === 2);

echo "Reading the list\n";
check('a held booking is held', PriceHold::any([70467]));
check('a booking not on the list is not', !PriceHold::any([5]));
check('one held segment holds the whole stay', PriceHold::any(collect([5, 72483, 9])));
check('ids as strings and nulls are handled', PriceHold::any(['70467', null]) && !PriceHold::any([null]));
check('an empty stay is not held', !PriceHold::any([]));

echo "Adding and releasing\n";
PriceHold::hold(5, 'checked by hand', 3175);
check('a new hold takes effect at once', PriceHold::any([5]));
PriceHold::hold(5, str_repeat('a long reason ', 60), 3175);
check('holding the same booking again keeps one row, and a long reason fits', DB::table('booking_price_holds')->where('booking_id', 5)->count() === 1
    && strlen(DB::table('booking_price_holds')->where('booking_id', 5)->value('reason')) > 255);
DB::table('booking_price_holds')->where('booking_id', 5)->update(['released_at' => now()]);
PriceHold::forget();
check('a released hold no longer holds', !PriceHold::any([5]));
PriceHold::hold(5, 'held again', null);
check('holding it again clears the release', PriceHold::any([5]) && DB::table('booking_price_holds')->where('booking_id', 5)->value('released_at') === null);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
