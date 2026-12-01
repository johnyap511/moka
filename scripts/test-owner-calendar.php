<?php
/*
 * Owner calendar tests (1 Dec 2026). Run: php scripts/test-owner-calendar.php
 * Uses a database in memory only: it never opens the local copy or the live system,
 * and mail is faked. Prints one line per check and exits 1 if any check fails.
 *
 * The rule under test: an owner's calendar shows the bookings of that owner's own
 * units and nobody else's, whatever unit number is put in the address.
 */
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array',
    'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'] as $k => $v) {
    putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
    fwrite(STDERR, "Refusing to run: the database is not the in-memory one.\n");
    exit(2);
}
Mail::fake();

$pass = 0; $fail = 0;
function check(string $what, bool $ok, $got = null) {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $what . ($ok || $got === null ? '' : '  → got ' . json_encode($got)) . "\n";
}

/* ── The few tables the calendar reads, as small as they need to be ── */
Schema::create('users', function ($t) {
    $t->id(); $t->string('name')->nullable(); $t->string('last_name')->nullable(); $t->string('email')->nullable();
    $t->string('password')->nullable(); $t->string('admin_role')->nullable(); $t->tinyInteger('status')->default(1);
    $t->string('remember_token')->nullable(); $t->timestamp('email_verified_at')->nullable(); $t->timestamps();
});
Schema::create('roles', function ($t) { $t->id(); $t->string('name'); $t->string('display_name')->nullable(); $t->string('description')->nullable(); $t->timestamps(); });
Schema::create('role_user', function ($t) { $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('user_id'); $t->string('user_type'); });
Schema::create('permissions', function ($t) { $t->id(); $t->string('name'); $t->string('display_name')->nullable(); $t->string('description')->nullable(); $t->timestamps(); });
Schema::create('permission_user', function ($t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('user_id'); $t->string('user_type'); });
Schema::create('permission_role', function ($t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
Schema::create('listings', function ($t) {
    $t->id(); $t->string('name'); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(1);
    $t->timestamp('archived_at')->nullable(); $t->timestamps();
});
Schema::create('bookings', function ($t) {
    $t->id(); $t->unsignedBigInteger('listing_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(5);
    $t->date('check_in')->nullable(); $t->date('check_out')->nullable(); $t->integer('nights')->default(1); $t->string('source')->nullable();
    $t->integer('adult')->default(2); $t->integer('infant')->default(0);
    $t->decimal('price_night', 9, 2)->default(0); $t->decimal('sst', 9, 2)->default(0); $t->decimal('sst_cf', 9, 2)->default(0);
    $t->decimal('cleaning_fee', 9, 2)->default(0); $t->decimal('ota_fee', 9, 2)->default(0); $t->decimal('price', 9, 2)->default(0); $t->timestamps();
});
Schema::create('ezee_bookings', function ($t) { $t->id(); $t->unsignedBigInteger('book_id')->nullable(); $t->string('FirstName')->nullable(); $t->string('LastName')->nullable(); });

$roleOwner = DB::table('roles')->insertGetId(['name' => 'owner']);
$owner = function (string $name) use ($roleOwner) {
    $id = DB::table('users')->insertGetId(['name' => $name, 'email' => strtolower($name) . '@example.test']);
    DB::table('role_user')->insert(['role_id' => $roleOwner, 'user_id' => $id, 'user_type' => 'App\User']);
    return User::find($id);
};
$unit = fn (User $o, string $name, bool $archived = false) => DB::table('listings')->insertGetId(
    ['name' => $name, 'user_id' => $o->id, 'status' => 1, 'archived_at' => $archived ? '2026-06-01 00:00:00' : null]);
/* A booking with a made-up guest; the nightly price is a figure no other booking has, so a leak is easy to spot. */
$stay = function (int $unit, string $first, string $last, string $price) {
    $guest = DB::table('users')->insertGetId(['name' => $first, 'last_name' => $last]);
    return DB::table('bookings')->insertGetId(['listing_id' => $unit, 'user_id' => $guest, 'status' => 5, 'check_in' => '2026-12-10',
        'check_out' => '2026-12-12', 'nights' => 2, 'source' => 'Website', 'price_night' => $price, 'price' => $price]);
};

$ownerA = $owner('OwnerA');
$ownerB = $owner('OwnerB');
$a1 = $unit($ownerA, 'Tower A-01');
$a2 = $unit($ownerA, 'Tower A-02 (archived)', true);
$b1 = $unit($ownerB, 'Tower B-01');
$b2 = $unit($ownerB, 'Tower B-02 (archived)', true);
$stayA1 = $stay($a1, 'Alpha', 'Guestone', '111.11');
$stayA2 = $stay($a2, 'Delta', 'Pastguest', '222.22');
$stayB1 = $stay($b1, 'Bravo', 'Private', '987.65');
$stayB2 = $stay($b2, 'Charlie', 'Hidden', '876.54');

$send = function (?User $as, string $path) use ($kernel, $app) {
    Cache::flush();
    $app['session.store']->flush();
    $as ? Auth::guard()->setUser($as->fresh()) : Auth::guard()->forgetUser();
    return $kernel->handle(Request::create($path, 'GET'));
};
/* True when the page gives away nothing about owner B's guests or prices. */
$quiet = fn ($r) => !preg_match('/Bravo|Private|987\.65|Charlie|Hidden|876\.54|Tower B/', (string) $r->getContent());

echo "\n1. Your own units\n";
$r = $send($ownerA, '/owner/calendar');
check('the calendar opens (200)', $r->getStatusCode() === 200, $r->getStatusCode());
check("it shows the owner's own booking", str_contains($r->getContent(), 'Alpha Guestone') && str_contains($r->getContent(), '111.11'));
check('and nothing of another owner', $quiet($r));
$r = $send($ownerA, "/owner/calendar?listing_id=$a1");
check('choosing your own unit works', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'Alpha Guestone'), $r->getStatusCode());
$r = $send($ownerA, "/owner/calendar?listing_id=$a2");
check('your own archived unit still shows its past bookings', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'Delta Pastguest'), $r->getStatusCode());
$r = $send($ownerA, '/owner/calendar?listing_id=');
check('an empty unit number falls back to your first unit', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'Alpha Guestone'), $r->getStatusCode());

echo "\n2. Somebody else's unit\n";
$r = $send($ownerA, "/owner/calendar?listing_id=$b1");
check("another owner's unit number shows none of their guests or prices", $quiet($r));
check('and the page is refused (403)', $r->getStatusCode() === 403, $r->getStatusCode());
$r = $send($ownerA, "/owner/calendar?listing_id=$b2");
check("the same for another owner's archived unit", $quiet($r) && $r->getStatusCode() === 403, $r->getStatusCode());
$r = $send($ownerA, '/owner/calendar?listing_id=999999');
check('a unit number that does not exist is refused', $r->getStatusCode() === 403, $r->getStatusCode());
$r = $send($ownerA, "/owner/calendar?listing_id[]=$b1&listing_id[]=$a1");
check('a list of unit numbers gives nothing away', $quiet($r) && $r->getStatusCode() !== 500, $r->getStatusCode());
$r = $send($ownerA, "/owner/calendar?listing_id=$b1%20OR%201=1");
check('a tampered unit number gives nothing away', $quiet($r) && in_array($r->getStatusCode(), [403, 404], true), $r->getStatusCode());
$r = $send($ownerA, "/owner/listing/$b1/calendar");
$to = (string) $r->headers->get('Location');
check('the old per-unit address leads to the same refusal', $r->isRedirect() && $send($ownerA, parse_url($to, PHP_URL_PATH) . '?' . parse_url($to, PHP_URL_QUERY))->getStatusCode() === 403, $to);
$r = $send($ownerA, "/owner/book/$stayB1");
check("another owner's booking page is refused (403)", $r->getStatusCode() === 403 && $quiet($r), $r->getStatusCode());

echo "\n3. The other way round, and signed out\n";
$r = $send($ownerB, '/owner/calendar');
check('owner B sees their own booking', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'Bravo Private'), $r->getStatusCode());
check("owner B cannot open owner A's unit", $send($ownerB, "/owner/calendar?listing_id=$a1")->getStatusCode() === 403);
$r = $send(null, "/owner/calendar?listing_id=$b1");
check('a signed-out visitor is sent away and sees nothing', in_array($r->getStatusCode(), [302, 401, 403], true) && $quiet($r), $r->getStatusCode());

echo "\n4. Data safety\n";
check('the page only reads: bookings and units are as they were', DB::table('bookings')->count() === 4 && DB::table('listings')->count() === 4
    && DB::table('bookings')->where('id', $stayB1)->value('price_night') == '987.65');
check('no mail was sent', Mail::sent(\Illuminate\Mail\Mailable::class)->count() === 0 && Mail::queued(\Illuminate\Mail\Mailable::class)->count() === 0);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
