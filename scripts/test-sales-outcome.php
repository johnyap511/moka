<?php
/*
 * Sales > Estimates: outcome and note (4 Dec 2026). Run: php scripts/test-sales-outcome.php
 * Uses a database in memory only: it never opens the local copy or the live system,
 * and mail is faked. Every person and enquiry below is made up.
 * Prints one line per check and exits 1 if any check fails.
 *
 * The rules under test: an enquiry is New, Contacted, Meeting set, Signed or Not suitable; the page keeps
 * who set it and when; the first contact date is kept; a note of any sensible length is saved; rows marked
 * "followed up" before this change read "Contacted" without being touched.
 */
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array',
    'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'] as $k => $v) {
    putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\OtherModel\PropertyEstimate as E;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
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

/* ── The few tables a staff sign-in reads, as small as they need to be ── */
Schema::create('users', function ($t) {
    $t->id(); $t->string('name')->nullable(); $t->string('last_name')->nullable(); $t->string('email')->nullable();
    $t->string('password')->nullable(); $t->string('admin_role')->nullable(); $t->tinyInteger('status')->default(1);
    $t->timestamp('archived_at')->nullable();
    $t->string('remember_token')->nullable(); $t->timestamp('email_verified_at')->nullable(); $t->timestamps();
});
Schema::create('roles', function ($t) { $t->id(); $t->string('name'); $t->string('display_name')->nullable(); $t->string('description')->nullable(); $t->timestamps(); });
Schema::create('role_user', function ($t) { $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('user_id'); $t->string('user_type'); });
Schema::create('permissions', function ($t) { $t->id(); $t->string('name'); $t->string('display_name')->nullable(); $t->string('description')->nullable(); $t->timestamps(); });
Schema::create('permission_user', function ($t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('user_id'); $t->string('user_type'); });
Schema::create('permission_role', function ($t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });

$roleAdmin = DB::table('roles')->insertGetId(['name' => 'admin']);
$roleOwner = DB::table('roles')->insertGetId(['name' => 'owner']);
$person = function (string $name, int $role) {
    $id = DB::table('users')->insertGetId(['name' => $name, 'email' => strtolower($name) . '@example.test', 'password' => 'x']);
    DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $id, 'user_type' => 'App\User']);
    return User::find($id);
};
$louiss = $person('Louiss', $roleAdmin);
$other  = $person('Aina', $roleAdmin);
$owner  = $person('SomeOwner', $roleOwner);

/* ── The estimate table as it stands on the server today (2020 table + name + follow-up record) ── */
Schema::create('property_estimates', function ($t) {
    $t->bigIncrements('id'); $t->string('name', 120)->nullable(); $t->string('address')->nullable(); $t->string('email')->nullable();
    $t->string('phone')->nullable(); $t->string('bedroom', 60)->nullable(); $t->string('type', 50)->nullable();
    $t->unsignedTinyInteger('status')->default(1); $t->timestamps();
    $t->timestamp('followed_up_at')->nullable(); $t->unsignedBigInteger('followed_up_by')->nullable();
});
$add = fn (string $name, array $more = []) => DB::table('property_estimates')->insertGetId($more + [
    'name' => $name, 'address' => 'Made-up Residence, Block A', 'email' => strtolower(str_replace(' ', '', $name)) . '@example.test',
    'phone' => '0123456789', 'bedroom' => '2', 'type' => 'Condo', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
]);
$old = $add('Old Followed', ['status' => 2, 'followed_up_at' => '2026-11-20 10:00:00', 'followed_up_by' => $other->id]);
$a   = $add('Owner A');
$b   = $add('Owner B');
$c   = $add('Owner C');
$before = (array) DB::table('property_estimates')->find($old);

/* ── The new columns, added by the real migration file ── */
$migration = require __DIR__ . '/../database/migrations/2026_12_04_000003_property_estimates_outcome.php';
$migration->up();
$migration->up();   // a second run must be harmless

$row  = fn (int $id) => DB::table('property_estimates')->find($id);
$send = function (?User $as, string $method, string $path, array $data = []) use ($kernel, $app) {
    $app['session.store']->flush();
    $as ? Auth::guard()->setUser($as->fresh()) : Auth::guard()->forgetUser();
    return $kernel->handle(Request::create($path, $method, $data));
};
$said = fn (string $key) => (string) $app['session.store']->get($key);
$errs = fn () => optional($app['session.store']->get('errors'))->all() ?: [];

echo "\n1. The new columns, and the rows already there\n";
check('note, outcome_at, outcome_by and source exist', Schema::hasColumns('property_estimates', ['note', 'outcome_at', 'outcome_by', 'source']));
$after = (array) $row($old);
check('a row marked followed up before the change is not touched', array_intersect_key($after, $before) == $before, $after);
check('every existing request reads source "website"', DB::table('property_estimates')->where('source', '!=', 'website')->count() === 0);
check('the five outcomes are 1 to 5 in the agreed order', array_column(E::OUTCOMES, 'label') === ['New', 'Contacted', 'Meeting set', 'Signed', 'Not suitable'] && array_keys(E::OUTCOMES) === [1, 2, 3, 4, 5]);

echo "\n2. The page\n";
$r = $send($louiss, 'GET', '/admin/setting/estimate');
$html = $r->getContent();
check('opens for staff (200)', $r->getStatusCode() === 200, $r->getStatusCode());
check('opens on New: the three new requests, not the old one', substr_count($html, 'class="sl-row"') === 3 && ! str_contains($html, 'Old Followed'));
check('tabs carry the counts', str_contains($html, 'New (3)') && str_contains($html, 'Contacted (1)') && str_contains($html, 'Meeting set (0)') && str_contains($html, 'Signed (0)') && str_contains($html, 'Not suitable (0)') && str_contains($html, 'All (4)'));
check('each row has an outcome list, a note box and Save', substr_count($html, 'name="status"') === 3 && substr_count($html, 'name="note"') === 3 && substr_count($html, '>Save<') === 3);
$html = $send($louiss, 'GET', '/admin/setting/estimate?show=contacted')->getContent();
check('the old followed-up row sits under Contacted, with who and when', str_contains($html, 'Old Followed') && str_contains($html, 'Aina, 20 Nov'));
check('the old "?show=done" link still lands on Contacted', str_contains($send($louiss, 'GET', '/admin/setting/estimate?show=done')->getContent(), 'Old Followed'));
check('an unknown tab falls back to New', substr_count($send($louiss, 'GET', '/admin/setting/estimate?show=nonsense')->getContent(), 'class="sl-row"') === 3);

echo "\n3. Saving an outcome\n";
Carbon::setTestNow('2026-12-05 09:00:00');
$r = $send($louiss, 'POST', "/admin/setting/estimate/$a/outcome", ['status' => E::STATUS_CONTACTED, 'note' => '  Called. Wants numbers for a 2-bedroom.  ']);
$x = $row($a);
check('Contacted is saved and the page says so', (int) $x->status === 2 && $r->getStatusCode() === 302 && str_contains($said('success'), 'Owner A is now Contacted'), $said('success'));
check('the note is saved, trimmed', $x->note === 'Called. Wants numbers for a 2-bedroom.', $x->note);
check('first contact and outcome carry the person and the time', (int) $x->followed_up_by === $louiss->id && (int) $x->outcome_by === $louiss->id && $x->followed_up_at === '2026-12-05 09:00:00' && $x->outcome_at === '2026-12-05 09:00:00', $x);

Carbon::setTestNow('2026-12-09 15:30:00');
$send($other, 'POST', "/admin/setting/estimate/$a/outcome", ['status' => E::STATUS_MEETING, 'note' => 'Meeting Friday 3pm at the unit.']);
$x = $row($a);
check('Meeting set by someone else: outcome moves on', (int) $x->status === 3 && (int) $x->outcome_by === $other->id && $x->outcome_at === '2026-12-09 15:30:00');
check('but the first contact stays Louiss on 5 Dec', (int) $x->followed_up_by === $louiss->id && $x->followed_up_at === '2026-12-05 09:00:00', $x);

Carbon::setTestNow('2026-12-20 11:00:00');
$send($louiss, 'POST', "/admin/setting/estimate/$a/outcome", ['status' => E::STATUS_SIGNED, 'note' => 'Signed.']);
$x = $row($a);
check('Signed keeps its own date (for "signed this month")', (int) $x->status === 4 && $x->outcome_at === '2026-12-20 11:00:00' && $x->followed_up_at === '2026-12-05 09:00:00');

Carbon::setTestNow('2026-12-21 08:00:00');
$send($other, 'POST', "/admin/setting/estimate/$a/outcome", ['status' => E::STATUS_SIGNED, 'note' => 'Signed. Keys on 2 Jan.']);
$x = $row($a);
check('editing only the note does not move the outcome date or the name', $x->note === 'Signed. Keys on 2 Jan.' && $x->outcome_at === '2026-12-20 11:00:00' && (int) $x->outcome_by === $louiss->id, $x);

$send($louiss, 'POST', "/admin/setting/estimate/$b/outcome", ['status' => E::STATUS_NOT_SUITABLE, 'note' => 'Landed house in Ipoh, outside our area.']);
$x = $row($b);
check('Not suitable straight from New counts as contacted too', (int) $x->status === 5 && $x->followed_up_at !== null && $x->outcome_at !== null);
$send($louiss, 'POST', "/admin/setting/estimate/$b/outcome", ['status' => E::STATUS_NEW, 'note' => '']);
$x = $row($b);
check('back to New clears who and when, and an emptied note is stored as nothing', (int) $x->status === 1 && $x->followed_up_at === null && $x->followed_up_by === null && $x->outcome_at === null && $x->outcome_by === null && $x->note === null, $x);

echo "\n4. What is refused\n";
$keep = (array) $row($c);
$send($louiss, 'POST', "/admin/setting/estimate/$c/outcome", ['status' => 9, 'note' => 'x']);
check('an outcome that does not exist', (array) $row($c) == $keep && $errs() !== []);
$send($louiss, 'POST', "/admin/setting/estimate/$c/outcome", ['note' => 'x']);
check('no outcome at all', (array) $row($c) == $keep && $errs() !== []);
$send($louiss, 'POST', "/admin/setting/estimate/$c/outcome", ['status' => 2, 'note' => str_repeat('a', E::NOTE_MAX + 1)]);
check('a note over the limit, with a plain message', (array) $row($c) == $keep && str_contains(implode(' ', $errs()), 'too long'), $errs());
$send($louiss, 'POST', "/admin/setting/estimate/$c/outcome", ['status' => 2, 'note' => str_repeat('é', E::NOTE_MAX)]);
check('a note exactly at the limit is saved whole', mb_strlen((string) $row($c)->note) === E::NOTE_MAX);
$r = $send($louiss, 'POST', '/admin/setting/estimate/99999/outcome', ['status' => 2]);
check('a request that does not exist is a 404, not a crash', $r->getStatusCode() === 404, $r->getStatusCode());
$keep = (array) $row($b);
$r = $send(null, 'POST', "/admin/setting/estimate/$b/outcome", ['status' => 4]);
check('a signed-out visitor is sent away and nothing changes', in_array($r->getStatusCode(), [302, 401, 403], true) && (array) $row($b) == $keep, $r->getStatusCode());
$r = $send($owner, 'POST', "/admin/setting/estimate/$b/outcome", ['status' => 4]);
check('an owner login cannot save an outcome', in_array($r->getStatusCode(), [302, 401, 403, 404], true) && (array) $row($b) == $keep, $r->getStatusCode());

echo "\n5. The older button and the page after saving\n";
Carbon::setTestNow('2026-12-22 10:00:00');
$send($louiss, 'POST', "/admin/setting/estimate/$b/follow-up", ['done' => 1]);
$x = $row($b);
check('"Mark followed up" from a page left open still works, as Contacted', (int) $x->status === 2 && $x->outcome_at === '2026-12-22 10:00:00' && $x->followed_up_at === '2026-12-22 10:00:00');
$send($louiss, 'POST', "/admin/setting/estimate/$b/follow-up", ['done' => 0]);
check('and its Undo puts the request back to New', (int) $row($b)->status === 1 && $row($b)->followed_up_at === null);
$html = $send($louiss, 'GET', '/admin/setting/estimate?show=all')->getContent();
check('All shows the four requests with their outcomes', substr_count($html, 'class="sl-row"') === 4 && str_contains($html, 'badge-green">Signed') && str_contains($html, 'badge-orange">New') && str_contains($html, 'badge-blue">Contacted'));
check('the saved note is back in its box', str_contains($html, 'Signed. Keys on 2 Jan.'));
check('who and when show beside the outcome', str_contains($html, 'Louiss, 20 Dec'));
$send($louiss, 'POST', "/admin/setting/estimate/$c/outcome", ['status' => 2, 'note' => '<script>alert(1)</script> "quoted"']);
$html = $send($louiss, 'GET', '/admin/setting/estimate?show=contacted')->getContent();
check('a note is shown as typed, never run as code', str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;') && ! str_contains($html, '<script>alert(1)</script>'));
$counts = $send($louiss, 'GET', '/admin/setting/estimate')->getContent();
check('the tab counts follow the saves', str_contains($counts, 'New (1)') && str_contains($counts, 'Contacted (2)') && str_contains($counts, 'Signed (1)') && str_contains($counts, 'All (4)'));

// To look at the page with these made-up rows: SAVE_PAGE=/some/folder php scripts/test-sales-outcome.php
if ($dir = getenv('SAVE_PAGE')) {
    DB::table('property_estimates')->where('id', $c)->update(['note' => 'Called twice, no answer. Sent a WhatsApp. Try again Monday.']);
    DB::table('property_estimates')->where('id', $old)->update(['note' => 'Asked for the income estimate by email.']);
    foreach (['new' => '', 'all' => '?show=all'] as $name => $query) {
        file_put_contents(rtrim($dir, '/') . "/estimates-$name.html", $send($louiss, 'GET', '/admin/setting/estimate' . $query)->getContent());
    }
    echo "\nPages saved in $dir\n";
}

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
