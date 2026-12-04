<?php
/*
 * Rental tracker, stage 1 (4 Dec 2026). Run: php scripts/test-rental-tracker.php
 * Uses a database in memory only: it never opens the local copy or the live system,
 * and mail is faked. Every tenant, unit and figure below is made up.
 * Prints one line per check and exits 1 if any check fails.
 *
 * The rules under test (App\Support\RentalTracker): rent falls due once a month on the due day,
 * only while that day lies inside the tenancy; a month is paid when its payments add up to the
 * rent; overdue = due date passed and not fully paid; due soon = today or the next 7 days;
 * a payment is voided, never deleted; nothing touches a booking or a unit.
 */
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array',
    'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'] as $k => $v) {
    putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\RentalPayment;
use App\Models\RentalTenancy;
use App\Support\RentalTracker as RT;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
    fwrite(STDERR, "Refusing to run: the database is not the in-memory one.\n");
    exit(2);
}
Mail::fake();
Carbon::setTestNow('2026-12-04 10:00:00');   // "today" for every check below
$today = Carbon::today();

$pass = 0; $fail = 0;
function check(string $what, bool $ok, $got = null) {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $what . ($ok || $got === null ? '' : '  → got ' . json_encode($got)) . "\n";
}
function refused(callable $do): ?string {
    try { $do(); } catch (\DomainException $e) { return $e->getMessage(); }
    return null;
}

/* ── The few existing tables the tracker reads, as small as they need to be ── */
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
Schema::create('listings', function ($t) { $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('name'); $t->timestamp('archived_at')->nullable(); $t->timestamps(); });
Schema::create('bookings', function ($t) {
    $t->id(); $t->unsignedBigInteger('listing_id'); $t->tinyInteger('status')->default(5); $t->date('check_in'); $t->date('check_out');
    $t->integer('nights')->default(0); $t->decimal('price_night', 9, 2)->default(0); $t->decimal('price', 10, 2)->default(0);
    $t->string('source')->nullable(); $t->string('folio_no')->nullable(); $t->string('server_folio_no')->nullable(); $t->timestamps();
});
Schema::create('data_logs', function ($t) { $t->bigIncrements('id'); $t->unsignedBigInteger('related_id')->nullable(); $t->string('title')->nullable(); $t->text('data')->nullable(); $t->string('status')->nullable(); $t->timestamps(); });

/* ── The two new tables, made by the real migration file ── */
$migration = require __DIR__ . '/../database/migrations/2026_12_04_000004_create_rental_tracker_tables.php';
$migration->up();
check('the two tracker tables are created', Schema::hasTable('rental_tenancies') && Schema::hasTable('rental_payments'));

$roleAdmin = DB::table('roles')->insertGetId(['name' => 'admin']);
$roleOwner = DB::table('roles')->insertGetId(['name' => 'owner']);
$person = function (string $name, int $role, ?string $adminRole) {
    $id = DB::table('users')->insertGetId(['name' => $name, 'email' => strtolower($name) . '@example.test', 'password' => 'x', 'admin_role' => $adminRole]);
    DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $id, 'user_type' => 'App\User']);
    return User::find($id);
};
$finance = $person('Finance', $roleAdmin, 'finance');
$opsMgr  = $person('OpsManager', $roleAdmin, 'operations_manager');
$ops     = $person('FrontDesk', $roleAdmin, 'operations');
$owner   = $person('SomeOwner', $roleOwner, null);

$unitA = DB::table('listings')->insertGetId(['name' => 'Made-up Tower A-10-01']);
$unitB = DB::table('listings')->insertGetId(['name' => 'Made-up Tower B-05-02']);
$unitOld = DB::table('listings')->insertGetId(['name' => 'Made-up Tower C-01-01', 'archived_at' => '2026-06-01 00:00:00']);
$bookingId = DB::table('bookings')->insertGetId(['listing_id' => $unitA, 'status' => 5, 'check_in' => '2026-11-01', 'check_out' => '2026-12-01',
    'nights' => 30, 'price_night' => '50.00', 'price' => '1620.00', 'source' => 'Long Term Rental', 'server_folio_no' => 'FN9001']);
DB::table('bookings')->insert(['listing_id' => $unitA, 'status' => 1, 'check_in' => '2026-10-01', 'check_out' => '2026-10-05',
    'nights' => 4, 'price_night' => '77.77', 'price' => '311.08', 'source' => 'Website']);
$bookingsBefore = json_encode(DB::table('bookings')->orderBy('id')->get());
$listingsBefore = json_encode(DB::table('listings')->orderBy('id')->get());

/** A made-up tenancy, saved. */
function tenancy(array $o = []): RentalTenancy {
    return RentalTenancy::create($o + ['unit_label' => 'Made-up Tower A-10-01', 'tenant_name' => 'Test Tenant One', 'start_date' => '2026-03-15',
        'end_date' => '2027-03-14', 'monthly_rent' => 1500, 'due_day' => 15]);
}
$dueCount = fn (RentalTenancy $t) => count(array_filter(RT::span($t), fn ($ym) => RT::isDue($t, $ym)));

echo "\n1. When rent falls due\n";
$t = tenancy();
check('due day 15: December rent is due on 15 Dec', RT::dueDate($t, '2026-12')->format('Y-m-d') === '2026-12-15');
$t31 = tenancy(['due_day' => 31, 'start_date' => '2026-01-01', 'end_date' => '2028-12-31']);
check('due day 31 in February 2027 is the 28th', RT::dueDate($t31, '2027-02')->format('Y-m-d') === '2027-02-28');
check('due day 31 in February 2028 (leap year) is the 29th', RT::dueDate($t31, '2028-02')->format('Y-m-d') === '2028-02-29');
check('due day 31 in April is the 30th', RT::dueDate($t31, '2026-04')->format('Y-m-d') === '2026-04-30');
check('15 Mar 2026 to 14 Mar 2027, due day 15: twelve rents', $dueCount($t) === 12, $dueCount($t));
check('the first is March 2026, on the start day itself', RT::isDue($t, '2026-03'));
check('March 2027 has no rent (the 15th is after the end date)', !RT::isDue($t, '2027-03'));
$t1 = tenancy(['start_date' => '2026-03-20', 'end_date' => '2027-03-19', 'due_day' => 1]);
check('20 Mar 2026 to 19 Mar 2027, due day 1: twelve rents, April to March', $dueCount($t1) === 12 && !RT::isDue($t1, '2026-03') && RT::isDue($t1, '2026-04') && RT::isDue($t1, '2027-03'), $dueCount($t1));
$cal = tenancy(['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'due_day' => 1]);
check('1 Jan to 31 Dec, due day 1: twelve rents', $dueCount($cal) === 12);
check('a month before the tenancy is never due', !RT::isDue($t, '2026-02') && !RT::isDue($t, '2025-12'));

echo "\n2. Where a month stands (today is 4 Dec 2026)\n";
$none = [];
$m = RT::month($t, '2026-11', $none, $today);
check('November unpaid: overdue, 19 days late, RM 1,500 owed', $m['state'] === 'overdue' && $m['days_late'] === 19 && $m['balance'] === 1500.0, $m);
$m = RT::month($t, '2026-12', $none, $today);
check('December (due 15 Dec, 11 days away): due later', $m['state'] === 'later' && $m['balance'] === 1500.0, $m);
$t4 = tenancy(['due_day' => 4]);  $t11 = tenancy(['due_day' => 11]);  $t12 = tenancy(['due_day' => 12]);  $t3 = tenancy(['due_day' => 3]);
check('due today: due this week, not overdue', RT::month($t4, '2026-12', $none, $today)['state'] === 'soon');
check('due in 7 days: due this week', RT::month($t11, '2026-12', $none, $today)['state'] === 'soon');
check('due in 8 days: due later', RT::month($t12, '2026-12', $none, $today)['state'] === 'later');
check('due yesterday: overdue by 1 day', RT::month($t3, '2026-12', $none, $today)['state'] === 'overdue' && RT::month($t3, '2026-12', $none, $today)['days_late'] === 1);
$m = RT::month($t, '2026-11', ['2026-11' => ['paid' => 1500.0, 'last' => '2026-11-14', 'count' => 1]], $today);
check('paid in full: paid, nothing owed', $m['state'] === 'paid' && $m['balance'] === 0.0 && $m['last'] === '2026-11-14', $m);
$m = RT::month($t, '2026-11', ['2026-11' => ['paid' => 600.0, 'last' => '2026-11-14', 'count' => 1]], $today);
check('part paid and past due: overdue, RM 900 owed, marked part paid', $m['state'] === 'overdue' && $m['part'] && $m['balance'] === 900.0, $m);
$m = RT::month($t, '2026-11', ['2026-11' => ['paid' => 1600.0, 'last' => '2026-11-14', 'count' => 1]], $today);
check('overpaid: paid, never a negative balance', $m['state'] === 'paid' && $m['balance'] === 0.0, $m);
$m = RT::month($t, '2027-03', ['2027-03' => ['paid' => 200.0, 'last' => '2026-12-01', 'count' => 1]], $today);
check('money on a month with no rent due is shown, not hidden', $m['state'] === 'extra' && $m['paid'] === 200.0 && $m['balance'] === 0.0, $m);
check('a month with no rent due and no money: out', RT::month($t, '2027-03', $none, $today)['state'] === 'out');

echo "\n3. Recording payments\n";
$p1 = RT::pay($t, '2026-03', '15/03/2026', '1500', ['method' => 'Bank transfer', 'reference' => 'REF-MADE-UP-1'], $finance->id);
check('a payment is saved for its month', $p1->exists && $p1->period->format('Y-m-d') === '2026-03-01' && $p1->paid_on->format('Y-m-d') === '2026-03-15' && $p1->amount === 1500.0);
RT::pay($t, '2026-04', '2026-04-10', 333.33, [], $finance->id);
RT::pay($t, '2026-04', '12 Apr 2026', 333.33, [], $finance->id);
RT::pay($t, '2026-04', '14-4-26', 833.34, [], $finance->id);
$led = RT::ledger($t, $t->payments()->get(), $today);
check('three part payments that add up to the rent: April is paid', $led['months']['2026-04']['state'] === 'paid' && $led['months']['2026-04']['count'] === 3, $led['months']['2026-04']);
check('the date shown is the last payment', $led['months']['2026-04']['last'] === '2026-04-14');
$tSen = tenancy(['monthly_rent' => 0.30, 'tenant_name' => 'Sen Case']);
RT::pay($tSen, '2026-03', '2026-03-15', 0.10); RT::pay($tSen, '2026-03', '2026-03-15', 0.20);
check('0.10 + 0.20 pays a rent of 0.30 (counted in sen)', RT::ledger($tSen, $tSen->payments()->get(), $today)['months']['2026-03']['state'] === 'paid');
check('a month outside the tenancy is refused', str_contains((string) refused(fn () => RT::pay($t, '2025-12', '2026-01-01', 100)), 'outside this tenancy'));
check('a date in the future is refused', str_contains((string) refused(fn () => RT::pay($t, '2026-12', '05/12/2026', 100)), 'future'));
check('today is accepted as the date paid', RT::pay($t, '2026-05', '04/12/2026', 1500)->exists);
check('31 February is refused as not a real date', str_contains((string) refused(fn () => RT::pay($t, '2026-06', '31/02/2026', 100)), 'not a real date'));
check('a wrong year far before the tenancy is refused', str_contains((string) refused(fn () => RT::pay($t, '2026-06', '15/06/2016', 100)), 'Check the year'));
check('zero, a negative and words are refused as the amount', refused(fn () => RT::pay($t, '2026-06', '2026-06-15', 0)) && refused(fn () => RT::pay($t, '2026-06', '2026-06-15', -5)) && refused(fn () => RT::pay($t, '2026-06', '2026-06-15', 'abc')));
check('a month typed wrongly is refused', refused(fn () => RT::pay($t, '2026-13', '2026-06-15', 100)) && refused(fn () => RT::pay($t, 'June', '2026-06-15', 100)));
$long = RT::pay($t, '2026-06', '2026-06-15', 1500, ['method' => str_repeat('m', 300), 'reference' => str_repeat('r', 300), 'note' => str_repeat('n', 5000)]);
check('long text is cut to the column sizes (40, 120) and a long note is kept to 2,000', mb_strlen($long->method) === 40 && mb_strlen($long->reference) === 120 && mb_strlen($long->note) === 2000);
check('each payment is written to the log', DB::table('data_logs')->where('title', 'Rent payment recorded')->where('related_id', $t->id)->count() === 6);

echo "\n4. Voiding a payment\n";
$wrong = RT::pay($t, '2026-07', '2026-07-15', 1500);
check('a void without a reason is refused', str_contains((string) refused(fn () => RT::void($wrong, ' ', $finance->id)), 'reason'));
RT::void($wrong, 'Keyed on the wrong tenant', $finance->id);
check('the voided payment stays on file', RentalPayment::find($wrong->id)?->isVoid() === true && RentalPayment::find($wrong->id)->void_reason === 'Keyed on the wrong tenant');
check('and no longer counts: July is overdue again', RT::ledger($t, $t->payments()->get(), $today)['months']['2026-07']['state'] === 'overdue');
check('voiding it twice is refused', str_contains((string) refused(fn () => RT::void($wrong->fresh(), 'again')), 'already void'));
check('the void is written to the log', DB::table('data_logs')->where('title', 'Rent payment voided')->count() === 1);
check('no payment row is ever deleted', RentalPayment::where('tenancy_id', $t->id)->count() === 7);

echo "\n5. The whole tenancy\n";
$led = RT::ledger($t, $t->payments()->get(), $today);
// Due up to today: March to November = 9 rents. Paid: Mar, Apr, May, Jun = 4. Overdue: Jul to Nov = 5.
check('rent due up to today is nine months', $led['due_to_date'] === 13500.0, $led['due_to_date']);
check('paid so far is four months', $led['paid'] === 6000.0, $led['paid']);
check('overdue is five months, RM 7,500', count($led['overdue']) === 5 && $led['arrears'] === 7500.0, $led['arrears']);
check('status: running', RT::status($t, $today) === 'active');
check('status: not started', RT::status(tenancy(['start_date' => '2027-01-01', 'end_date' => '2027-12-31']), $today) === 'upcoming');
check('status: ending soon when the end is 60 days away', RT::status(tenancy(['start_date' => '2026-01-01', 'end_date' => '2027-02-02']), $today) === 'ending');
check('status: running when the end is 61 days away', RT::status(tenancy(['start_date' => '2026-01-01', 'end_date' => '2027-02-03']), $today) === 'active');
check('status: agreement over when the end date has passed', RT::status(tenancy(['start_date' => '2025-12-01', 'end_date' => '2026-11-30']), $today) === 'ended');

echo "\n6. Closing a tenancy\n";
$c = tenancy(['tenant_name' => 'Leaver', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'due_day' => 1]);
check('a close before the start date is refused', str_contains((string) refused(fn () => RT::close($c, '31/12/2025')), 'before the tenancy began'));
check('a close with no real date is refused', refused(fn () => RT::close($c, 'soon')) !== null);
RT::close($c, '20/09/2026', 'Moved out early', $finance->id);
$c->refresh();
check('closed on 20 Sep: status closed', RT::status($c, $today) === 'closed');
check('rent stops after that day: nine rents, January to September', $dueCount($c) === 9 && RT::isDue($c, '2026-09') && !RT::isDue($c, '2026-10'), $dueCount($c));
check('unpaid months before it are still overdue', count(RT::ledger($c, [], $today)['overdue']) === 9);
check('closing twice is refused', refused(fn () => RT::close($c, '21/09/2026')) !== null);
RT::reopen($c, $finance->id);
check('reopened: twelve rents again, and it is back among the live ones', $dueCount($c->refresh()) === 12 && RT::status($c, $today) === 'ending');
check('reopening an open tenancy is refused', refused(fn () => RT::reopen($c)) !== null);
check('close and reopen are in the log', DB::table('data_logs')->whereIn('title', ['Tenancy closed', 'Tenancy reopened'])->where('related_id', $c->id)->count() === 2);

echo "\n7. What staff key in for a tenancy\n";
$good = ['listing_id' => $unitB, 'tenant_name' => '  New Person  ', 'start_date' => '01/01/2027', 'end_date' => '31/12/2027', 'monthly_rent' => '1800.50', 'due_day' => '5'];
$clean = RT::clean($good);
check('a good entry is tidied', $clean['tenant_name'] === 'New Person' && $clean['start_date'] === '2027-01-01' && $clean['end_date'] === '2027-12-31' && $clean['monthly_rent'] === 1800.5 && $clean['due_day'] === 5 && $clean['deposit'] === null);
check('no name is refused', refused(fn () => RT::clean(['tenant_name' => ' '] + $good)) !== null);
check('no unit and no typed unit name is refused', refused(fn () => RT::clean(['listing_id' => ''] + $good)) !== null);
check('a typed unit name is enough when the unit is not in Homemoka', RT::clean(['listing_id' => '', 'unit_label' => 'Elsewhere 1-2'] + $good)['listing_id'] === null);
check('end before start is refused', str_contains((string) refused(fn () => RT::clean(['end_date' => '31/12/2026'] + $good)), 'before the start'));
check('a mistyped year (ten years or more) is refused', str_contains((string) refused(fn () => RT::clean(['end_date' => '31/12/2072'] + $good)), 'Check the years'));
check('rent of zero or words is refused', refused(fn () => RT::clean(['monthly_rent' => '0'] + $good)) && refused(fn () => RT::clean(['monthly_rent' => 'two thousand'] + $good)));
check('due day 0, 32 and 1.5 are refused', refused(fn () => RT::clean(['due_day' => 0] + $good)) && refused(fn () => RT::clean(['due_day' => 32] + $good)) && refused(fn () => RT::clean(['due_day' => '1.5'] + $good)));
check('a negative deposit is refused', refused(fn () => RT::clean(['deposit' => '-1'] + $good)) !== null);
check('a bad email is refused', refused(fn () => RT::clean(['tenant_email' => 'not-an-email'] + $good)) !== null);
$cut = RT::clean(['tenant_name' => str_repeat('a', 500), 'unit_label' => str_repeat('u', 500), 'take_note' => str_repeat('t', 500), 'agent' => str_repeat('g', 500),
    'tenant_phone' => str_repeat('1', 500), 'ezee_res' => str_repeat('R', 500), 'ezee_folio' => str_repeat('F', 500), 'remarks' => str_repeat('r', 9000)] + $good);
check('every long entry is cut to its column size', mb_strlen($cut['tenant_name']) === 160 && mb_strlen($cut['unit_label']) === 160 && mb_strlen($cut['take_note']) === 60
    && mb_strlen($cut['agent']) === 160 && mb_strlen($cut['tenant_phone']) === 40 && mb_strlen($cut['ezee_res']) === 40 && mb_strlen($cut['ezee_folio']) === 40 && mb_strlen($cut['remarks']) === 4000);
check('typed dates: 2026-12-04, 4/12/2026, 04-12-26, 4 Dec 2026 all read as 4 Dec 2026', RT::day('2026-12-04')?->format('Y-m-d') === '2026-12-04' && RT::day('4/12/2026')?->format('Y-m-d') === '2026-12-04'
    && RT::day('04-12-26')?->format('Y-m-d') === '2026-12-04' && RT::day('4 Dec 2026')?->format('Y-m-d') === '2026-12-04');
check('day comes before month: 3/4/2026 is 3 April', RT::day('3/4/2026')?->format('Y-m-d') === '2026-04-03');
check('nonsense dates read as nothing', RT::day('31/02/2026') === null && RT::day('hello') === null && RT::day('') === null && RT::day('13/13/2026') === null && RT::day(['x']) === null);

echo "\n8. The tracker board\n";
RentalPayment::query()->delete(); RentalTenancy::query()->delete(); DB::table('data_logs')->delete();   // start the page checks from a clean set (test data only)
$a = tenancy(['listing_id' => $unitA, 'tenant_name' => 'Alpha Tenant', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'due_day' => 1, 'monthly_rent' => 1000]);
foreach (['01', '02', '03', '04', '05', '06', '07', '08', '09'] as $mm) { RT::pay($a, "2026-$mm", "2026-$mm-01", 1000); }
RT::pay($a, '2026-10', '2026-10-03', 400);                                   // October part paid, November and December unpaid
$b = tenancy(['listing_id' => $unitB, 'unit_label' => 'Made-up Tower B-05-02', 'tenant_name' => 'Bravo Tenant', 'start_date' => '2026-06-10', 'end_date' => '2027-06-09', 'due_day' => 10, 'monthly_rent' => 2000]);
foreach (['06', '07', '08', '09', '10', '11'] as $mm) { RT::pay($b, "2026-$mm", "2026-$mm-10", 2000); }   // December due on the 10th: this week
$old = tenancy(['unit_label' => 'Elsewhere 9-9', 'tenant_name' => 'Charlie Tenant', 'start_date' => '2025-11-01', 'end_date' => '2026-10-31', 'due_day' => 1, 'monthly_rent' => 500]);
foreach (RT::span($old) as $ym) { RT::pay($old, $ym, $ym . '-01', 500); }                                   // all paid, agreement over, not closed
$broken = new RentalTenancy(['unit_label' => 'Broken row', 'tenant_name' => 'X', 'monthly_rent' => 1, 'due_day' => 1]); $broken->id = 999999;   // no dates at all
$board = RT::board(RentalTenancy::orderBy('id')->get()->push($broken), $today);
check('a row with no dates is set aside and named, and the rest still load', count($board['skipped']) === 1 && count($board['rows']) === 3);
check('overdue: three months of Alpha (Oct part, Nov, Dec), RM 2,600', $board['totals']['overdue_n'] === 3 && $board['totals']['overdue_rm'] === 2600.0, $board['totals']);
check('the longest overdue comes first (October)', $board['overdue'][0]['m']['ym'] === '2026-10' && $board['overdue'][0]['m']['balance'] === 600.0);
check('due this week: Bravo, 10 Dec, RM 2,000', $board['totals']['soon_n'] === 1 && $board['soon'][0]['t']->id === $b->id && $board['soon'][0]['m']['due'] === '2026-12-10');
check('running today: two tenancies, RM 3,000 rent a month', $board['totals']['live'] === 2 && $board['totals']['rent_roll'] === 3000.0, $board['totals']);
check('Alpha ends in 27 days: on the ending list', count($board['ending']) === 1 && $board['ending'][0]->id === $a->id);
check('Charlie: agreement over, not closed', count($board['ended']) === 1 && $board['ended'][0]->id === $old->id);

echo "\n9. The pages and who may do what\n";
$send = function (?User $as, string $method, string $path, array $data = []) use ($kernel, $app) {
    $app['session.store']->flush();
    $as ? Auth::guard()->setUser($as->fresh()) : Auth::guard()->forgetUser();
    return $kernel->handle(Request::create($path, $method, $data));
};
$said = fn (string $key) => (string) $app['session.store']->get($key);

$r = $send($finance, 'GET', '/admin/rental-tracker');
$html = (string) $r->getContent();
check('Finance opens the tracker (200)', $r->getStatusCode() === 200, $r->getStatusCode());
check('it shows the overdue total and the three tenants', str_contains($html, 'RM 2,600.00') && str_contains($html, 'Alpha Tenant') && str_contains($html, 'Bravo Tenant') && str_contains($html, 'Charlie Tenant'));
check('the grid has a paid cell with its date and an overdue cell', str_contains($html, 'rt-cell rt-paid') && str_contains($html, 'rt-cell rt-overdue') && str_contains($html, 'rt-cell rt-soon'));
check('the menu carries the Rental tracker link', str_contains($html, 'href="/admin/rental-tracker"'));
$r = $send($finance, 'GET', '/admin/rental-tracker?year=2027');
check('2027 shows Bravo only (the others do not touch that year)', $r->getStatusCode() === 200 && substr_count((string) $r->getContent(), 'class="rt-name" href="http://localhost/admin/rental-tracker/' . $b->id . '"') >= 1
    && !preg_match('/<table class="rt-grid".*Alpha Tenant/s', (string) $r->getContent()));
$r = $send($finance, 'GET', '/admin/rental-tracker?q=bravo');
check('search by tenant narrows the grid', $r->getStatusCode() === 200 && !preg_match('/<table class="rt-grid".*Alpha Tenant/s', (string) $r->getContent()) && preg_match('/<table class="rt-grid".*Bravo Tenant/s', (string) $r->getContent()) === 1);
check('odd page addresses do not break it', $send($finance, 'GET', '/admin/rental-tracker?year=abc&show[]=x&q[]=y')->getStatusCode() === 200
    && $send($finance, 'GET', '/admin/rental-tracker/abc')->getStatusCode() === 404 && $send($finance, 'GET', '/admin/rental-tracker/123456')->getStatusCode() === 404);

$r = $send($finance, 'GET', "/admin/rental-tracker/{$a->id}?month=2026-11");
$html = (string) $r->getContent();
check('a tenancy page opens (200) with its months and the payment form', $r->getStatusCode() === 200 && str_contains($html, 'Record a payment') && str_contains($html, 'Month by month'), $r->getStatusCode());
check('it lists the unit\'s Homemoka booking for reference, not the cancelled one', str_contains($html, '#' . $bookingId) && str_contains($html, 'FN9001') && !str_contains($html, '77.77'));
check('the form opens on the month asked for, with the amount still owed', preg_match('/<option value="2026-11"[^>]*selected/', $html) === 1 && str_contains($html, 'value="1000.00"'));
check('the add and edit forms open', $send($finance, 'GET', '/admin/rental-tracker/new')->getStatusCode() === 200 && $send($finance, 'GET', "/admin/rental-tracker/{$a->id}/edit")->getStatusCode() === 200);

$r = $send($finance, 'POST', "/admin/rental-tracker/{$a->id}/pay", ['month' => '2026-11', 'paid_on' => '04/12/2026', 'amount' => '1000', 'method' => 'DuitNow', 'reference' => 'REF-MADE-UP-2']);
check('Finance records a payment from the page', $r->getStatusCode() === 302 && $said('success') === 'Payment recorded.' && RentalPayment::where('tenancy_id', $a->id)->whereDate('period', '2026-11-01')->whereNull('voided_at')->count() === 1, $said('error'));
check('and the payment carries who keyed it', RentalPayment::where('tenancy_id', $a->id)->whereDate('period', '2026-11-01')->value('created_by') == $finance->id);
$r = $send($finance, 'POST', "/admin/rental-tracker/{$a->id}/pay", ['month' => '2026-12', 'paid_on' => '99/99/2026', 'amount' => '1000']);
check('a bad date comes back as a plain sentence, nothing saved', $r->getStatusCode() === 302 && str_contains($said('error'), 'not a real date') && RentalPayment::where('tenancy_id', $a->id)->whereDate('period', '2026-12-01')->count() === 0);
$pid = RentalPayment::where('tenancy_id', $a->id)->whereDate('period', '2026-11-01')->value('id');
$send($finance, 'POST', "/admin/rental-tracker/payments/$pid/void", ['reason' => 'Test void']);
check('Finance voids it from the page; the row stays', RentalPayment::find($pid)?->isVoid() === true);

$r = $send($finance, 'POST', '/admin/rental-tracker', ['listing_id' => $unitB, 'tenant_name' => 'Delta Tenant', 'start_date' => '01/01/2027', 'end_date' => '31/12/2027', 'monthly_rent' => '1800', 'due_day' => '5', 'take_note' => 'NEW TENANT']);
$d = RentalTenancy::where('tenant_name', 'Delta Tenant')->first();
check('Finance adds a tenancy; the unit name is taken from the unit', $r->getStatusCode() === 302 && $d && $d->unit_label === 'Made-up Tower B-05-02' && $d->origin === 'keyed' && $d->created_by == $finance->id, $said('error'));
$countBefore = RentalTenancy::count();
$r = $send($finance, 'POST', '/admin/rental-tracker', ['listing_id' => ['x' => 'y'], 'tenant_name' => ['a'], 'start_date' => ['b'], 'end_date' => '31/12/2027', 'monthly_rent' => ['1'], 'due_day' => '5']);
check('a tampered form (lists where single values belong) is refused in plain words, not an error page', $r->getStatusCode() === 302 && $said('error') !== '' && RentalTenancy::count() === $countBefore, $r->getStatusCode());
$r = $send($finance, 'POST', "/admin/rental-tracker/{$a->id}/pay", ['month' => ['2026-12'], 'paid_on' => ['x'], 'amount' => ['1000']]);
check('a tampered payment form is refused the same way', $r->getStatusCode() === 302 && $said('error') !== '' && RentalPayment::where('tenancy_id', $a->id)->whereDate('period', '2026-12-01')->count() === 0, $r->getStatusCode());
check('a tampered unit number never picks a unit by accident', RT::clean(['listing_id' => ['7'], 'unit_label' => 'Typed'] + $good)['listing_id'] === null && RT::clean(['listing_id' => '2 OR 1=1', 'unit_label' => 'Typed'] + $good)['listing_id'] === null);
$r = $send($finance, 'POST', '/admin/rental-tracker', ['listing_id' => 424242, 'tenant_name' => 'Ghost', 'start_date' => '01/01/2027', 'end_date' => '31/12/2027', 'monthly_rent' => '1', 'due_day' => '5']);
check('a unit number that does not exist is refused', str_contains($said('error'), 'not in Homemoka') && RentalTenancy::where('tenant_name', 'Ghost')->count() === 0);
$r = $send($finance, 'POST', '/admin/rental-tracker', ['listing_id' => $unitOld, 'tenant_name' => 'Echo Tenant', 'start_date' => '01/01/2026', 'end_date' => '31/05/2026', 'monthly_rent' => '900', 'due_day' => '1']);
check('a tenancy on a unit archived since can still be kept', RentalTenancy::where('tenant_name', 'Echo Tenant')->value('unit_label') === 'Made-up Tower C-01-01');
$r = $send($finance, 'POST', "/admin/rental-tracker/{$a->id}", ['listing_id' => $unitA, 'unit_label' => $a->unit_label, 'tenant_name' => 'Alpha Tenant', 'start_date' => '01/03/2026', 'end_date' => '31/12/2026', 'monthly_rent' => '1000', 'due_day' => '1']);
check('new dates that would strand a recorded payment are refused', str_contains($said('error'), 'Void that payment first') && $a->fresh()->start_date->format('Y-m-d') === '2026-01-01', $said('error'));
$r = $send($finance, 'POST', "/admin/rental-tracker/{$a->id}", ['listing_id' => $unitA, 'unit_label' => $a->unit_label, 'tenant_name' => 'Alpha Tenant', 'start_date' => '01/01/2026', 'end_date' => '31/12/2027', 'monthly_rent' => '1000', 'due_day' => '1', 'agent' => 'Made-up Agent']);
check('a renewal at the same rent: the end date moves forward and the change is logged', $a->fresh()->end_date->format('Y-m-d') === '2027-12-31' && $a->fresh()->agent === 'Made-up Agent'
    && str_contains((string) DB::table('data_logs')->where('title', 'Tenancy edited')->where('related_id', $a->id)->value('data'), 'end_date'), $said('error'));
$send($finance, 'POST', "/admin/rental-tracker/{$old->id}/close", ['left_on' => '31/10/2026', 'reason' => 'Agreement ended']);
check('Finance closes a tenancy from the page', $old->fresh()->closed_on?->format('Y-m-d') === '2026-10-31');
check('the closed tenancy leaves the default grid and shows under Closed', !preg_match('/<table class="rt-grid".*Charlie Tenant/s', (string) $send($finance, 'GET', '/admin/rental-tracker')->getContent())
    && preg_match('/<table class="rt-grid".*Charlie Tenant/s', (string) $send($finance, 'GET', '/admin/rental-tracker?show=closed')->getContent()) === 1);

$countP = RentalPayment::count(); $countT = RentalTenancy::count();
$r = $send($opsMgr, 'GET', '/admin/rental-tracker');
check('the Operation Manager can look (200) and sees no Add button', $r->getStatusCode() === 200 && !str_contains((string) $r->getContent(), '+ Add a tenancy'), $r->getStatusCode());
$r = $send($opsMgr, 'GET', "/admin/rental-tracker/{$a->id}");
check('and sees no payment form on a tenancy', $r->getStatusCode() === 200 && !str_contains((string) $r->getContent(), 'Record a payment') && !str_contains((string) $r->getContent(), 'Void this payment'));
check('but cannot key anything in (403 on every write)', $send($opsMgr, 'POST', "/admin/rental-tracker/{$a->id}/pay", ['month' => '2026-12', 'paid_on' => '04/12/2026', 'amount' => '1000'])->getStatusCode() === 403
    && $send($opsMgr, 'POST', '/admin/rental-tracker', $good)->getStatusCode() === 403 && $send($opsMgr, 'POST', "/admin/rental-tracker/{$a->id}", $good)->getStatusCode() === 403
    && $send($opsMgr, 'POST', "/admin/rental-tracker/payments/$pid/void", ['reason' => 'x y z'])->getStatusCode() === 403 && $send($opsMgr, 'POST', "/admin/rental-tracker/{$a->id}/close", ['left_on' => '01/12/2026'])->getStatusCode() === 403
    && $send($opsMgr, 'POST', "/admin/rental-tracker/{$old->id}/reopen")->getStatusCode() === 403 && $send($opsMgr, 'GET', '/admin/rental-tracker/new')->getStatusCode() === 403
    && $send($opsMgr, 'GET', "/admin/rental-tracker/{$a->id}/edit")->getStatusCode() === 403);
check('the front desk (Operation Team) cannot open it at all', $send($ops, 'GET', '/admin/rental-tracker')->getStatusCode() === 403 && $send($ops, 'GET', "/admin/rental-tracker/{$a->id}")->getStatusCode() === 403);
check('the permission list agrees: Finance keys, the Operation Manager looks, the front desk and Business Development neither',
    admin_can('rentals.manage', $finance) && admin_can('rentals.view', $opsMgr) && !admin_can('rentals.manage', $opsMgr) && !admin_can('rentals.view', $ops)
    && !in_array('rentals.view', config('admin_permissions.roles.business_development.permissions'), true));
$r = $send($owner, 'GET', '/admin/rental-tracker');
check('an owner login is turned away and sees no tenant', $r->getStatusCode() !== 200 && !str_contains((string) $r->getContent(), 'Alpha Tenant'), $r->getStatusCode());
$r = $send($owner, 'GET', "/admin/rental-tracker/{$a->id}");
check('an owner cannot open a tenancy either', $r->getStatusCode() !== 200 && !str_contains((string) $r->getContent(), 'Alpha Tenant'), $r->getStatusCode());
$r = $send(null, 'GET', '/admin/rental-tracker');
check('a signed-out visitor is sent to sign in and sees nothing', in_array($r->getStatusCode(), [302, 401, 403], true) && !str_contains((string) $r->getContent(), 'Alpha Tenant'), $r->getStatusCode());
check('none of those refused tries changed anything', RentalPayment::count() === $countP && RentalTenancy::count() === $countT);

echo "\n10. Data safety\n";
check('bookings are exactly as they were', json_encode(DB::table('bookings')->orderBy('id')->get()) === $bookingsBefore);
check('units are exactly as they were', json_encode(DB::table('listings')->orderBy('id')->get()) === $listingsBefore);
check('no mail was sent', Mail::sent(\Illuminate\Mail\Mailable::class)->count() === 0 && Mail::queued(\Illuminate\Mail\Mailable::class)->count() === 0);
$migration->down();
check('the migration can be undone cleanly', !Schema::hasTable('rental_tenancies') && !Schema::hasTable('rental_payments'));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
