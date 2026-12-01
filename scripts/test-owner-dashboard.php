<?php
/*
 * Owner dashboard tests (1 Dec 2026). Run: php scripts/test-owner-dashboard.php
 * Uses a database in memory only: it never opens the local copy or the live system,
 * and mail is faked. Prints one line per check and exits 1 if any check fails.
 *
 * The rule under test: an owner's dashboard shows the figures of that owner's own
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

/* ── The few tables the dashboard reads, as small as they need to be ── */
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
    $t->string('type')->nullable(); $t->decimal('pool_weight', 6, 2)->default(1); $t->timestamp('archived_at')->nullable(); $t->timestamps();
});
Schema::create('bookings', function ($t) {
    $t->id(); $t->unsignedBigInteger('listing_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(5);
    $t->date('check_in')->nullable(); $t->date('check_out')->nullable(); $t->integer('nights')->default(1); $t->string('source')->nullable();
    $t->string('category')->nullable(); $t->decimal('price_night', 9, 2)->default(0); $t->decimal('cleaning_fee', 9, 2)->default(0);
    $t->decimal('price', 9, 2)->default(0); $t->timestamps();
});
Schema::create('pms_reconcile_runs', function ($t) { $t->id(); $t->string('scope')->nullable(); $t->string('month')->nullable(); $t->timestamp('ran_at')->nullable(); $t->timestamps(); });

$roleOwner = DB::table('roles')->insertGetId(['name' => 'owner']);
$owner = function (string $name) use ($roleOwner) {
    $id = DB::table('users')->insertGetId(['name' => $name, 'email' => strtolower($name) . '@example.test']);
    DB::table('role_user')->insert(['role_id' => $roleOwner, 'user_id' => $id, 'user_type' => 'App\User']);
    return User::find($id);
};
$unit = fn (User $o, string $name, bool $archived = false) => DB::table('listings')->insertGetId(
    ['name' => $name, 'user_id' => $o->id, 'status' => 1, 'archived_at' => $archived ? '2026-06-01 00:00:00' : null]);
/* Two nights in December 2026 at a nightly price no other booking has, so each unit's revenue is a figure of its own. */
$stay = fn (int $unit, string $price) => DB::table('bookings')->insertGetId(['listing_id' => $unit, 'status' => 5, 'check_in' => '2026-12-10',
    'check_out' => '2026-12-12', 'nights' => 2, 'source' => 'Website', 'price_night' => $price, 'price' => $price]);

$ownerA = $owner('OwnerA');
$ownerB = $owner('OwnerB');
$a1 = $unit($ownerA, 'Tower A-01');               $stay($a1, '111.11');   // revenue RM 222.22
$a2 = $unit($ownerA, 'Tower A-02', true);          $stay($a2, '150.50');   // revenue RM 301.00
$b1 = $unit($ownerB, 'Tower B-01');               $stay($b1, '987.65');   // revenue RM 1,975.30
$b2 = $unit($ownerB, 'Tower B-02', true);          $stay($b2, '876.54');   // revenue RM 1,753.08

$send = function (?User $as, string $path) use ($kernel, $app) {
    Cache::flush();
    $app['session.store']->flush();
    $as ? Auth::guard()->setUser($as->fresh()) : Auth::guard()->forgetUser();
    return $kernel->handle(Request::create($path, 'GET'));
};
/* True when the page gives away none of owner B's figures or unit names. */
$quiet = fn ($r) => !preg_match('/1,?975\.3|987\.65|1,?753\.08|876\.54|Tower B/', (string) $r->getContent());
$m = '&date=2026-12';

echo "\n1. Your own units\n";
$r = $send($ownerA, '/owner/dashboard?date=2026-12');
check('the dashboard opens (200)', $r->getStatusCode() === 200, $r->getStatusCode());
check("it shows the first unit's own revenue", str_contains($r->getContent(), 'RM 222.22'));
check('and nothing of another owner', $quiet($r));
$r = $send($ownerA, "/owner/dashboard?listing_id=$a1$m");
check('choosing your own unit works', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'RM 222.22'), $r->getStatusCode());
$r = $send($ownerA, "/owner/dashboard?listing_id=$a2$m");
check('your own archived unit still shows its figures', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'RM 301.00'), $r->getStatusCode());
$r = $send($ownerA, "/owner/dashboard?listing_id=$m");
check('an empty unit number falls back to your first unit', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'RM 222.22'), $r->getStatusCode());

echo "\n2. Somebody else's unit\n";
$r = $send($ownerA, "/owner/dashboard?listing_id=$b2$m");
check("another owner's ARCHIVED unit number shows none of their figures", $quiet($r));
check('and the page is not shown', $r->getStatusCode() !== 200, $r->getStatusCode());
$r = $send($ownerA, "/owner/dashboard?listing_id=$b1$m");
check("another owner's live unit is refused, as before", $quiet($r) && $r->getStatusCode() !== 200, $r->getStatusCode());
$r = $send($ownerA, "/owner/dashboard?listing_id=999999$m");
check('a unit number that does not exist is refused', $r->getStatusCode() !== 200, $r->getStatusCode());
$r = $send($ownerA, "/owner/dashboard?listing_id[]=$b2&listing_id[]=$a1$m");
check('a list of unit numbers gives nothing away', $quiet($r) && !in_array($r->getStatusCode(), [200, 500], true), $r->getStatusCode());
$r = $send($ownerA, "/owner/dashboard?listing_id=$b2%20OR%201=1$m");
check('a tampered unit number gives nothing away', $quiet($r) && $r->getStatusCode() !== 200, $r->getStatusCode());

echo "\n3. The other way round, and signed out\n";
$r = $send($ownerB, "/owner/dashboard?listing_id=$b2$m");
check('owner B sees their own archived unit', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'RM 1,753.08'), $r->getStatusCode());
check("owner B cannot open owner A's archived unit", $send($ownerB, "/owner/dashboard?listing_id=$a2$m")->getStatusCode() !== 200);
$r = $send(null, "/owner/dashboard?listing_id=$b2$m");
check('a signed-out visitor is sent away and sees nothing', in_array($r->getStatusCode(), [302, 401, 403], true) && $quiet($r), $r->getStatusCode());

echo "\n4. Data safety\n";
check('the page only reads: bookings and units are as they were', DB::table('bookings')->count() === 4 && DB::table('listings')->count() === 4
    && DB::table('bookings')->where('listing_id', $b2)->value('price_night') == '876.54');
check('no mail was sent', Mail::sent(\Illuminate\Mail\Mailable::class)->count() === 0 && Mail::queued(\Illuminate\Mail\Mailable::class)->count() === 0);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
