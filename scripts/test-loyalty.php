<?php
/*
 * Loyalty card tests (29 Nov 2026). Run: php scripts/test-loyalty.php
 * Uses a database in memory only: it never opens the local copy or the live system,
 * and mail is faked. Prints one line per check and exits 1 if any check fails.
 */
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array',
    'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'] as $k => $v) {
    putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyStamp;
use App\Support\Loyalty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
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
function refused(callable $do): ?string {
    try { $do(); } catch (\DomainException $e) { return $e->getMessage(); }
    return null;
}

/* ── The few existing tables the card reads, as small as they need to be ── */
Schema::create('listings', function ($t) { $t->id(); $t->string('name'); });
Schema::create('bookings', function ($t) {
    $t->id(); $t->unsignedBigInteger('listing_id'); $t->string('source')->nullable(); $t->decimal('price_night', 9, 2)->default(0);
    $t->tinyInteger('status')->default(5); $t->date('check_in')->nullable(); $t->date('check_out')->nullable();
});
Schema::create('ezee_bookings', function ($t) {
    $t->id(); $t->unsignedBigInteger('book_id')->nullable(); $t->string('SubBookingId')->nullable(); $t->string('Start')->nullable(); $t->string('End')->nullable();
    $t->string('TotalDiscount')->nullable(); $t->string('ezee_current_status')->nullable(); $t->string('Mobile')->nullable(); $t->string('Country')->nullable();
    $t->string('FirstName')->nullable(); $t->string('LastName')->nullable(); $t->string('Source')->nullable(); $t->tinyInteger('status')->default(8);
});
Schema::create('users', function ($t) { $t->id(); $t->string('name')->nullable(); $t->string('admin_role')->nullable(); });
Schema::create('app_settings', function ($t) { $t->id(); $t->string('key')->unique(); $t->text('value')->nullable(); $t->timestamps(); });
Artisan::call('migrate', ['--path' => 'database/migrations/2026_11_29_000002_create_loyalty_tables.php', '--force' => true]);
check('the five loyalty tables are created', Schema::hasTable('loyalty_cards') && Schema::hasTable('loyalty_stamps') && Schema::hasTable('loyalty_rewards')
    && Schema::hasTable('loyalty_test_group') && Schema::hasTable('loyalty_log'));

$unit = DB::table('listings')->insertGetId(['name' => 'EkoCheras J-13A-21']);
$unit2 = DB::table('listings')->insertGetId(['name' => 'EkoCheras J-22-06']);
$extra = DB::table('listings')->insertGetId(['name' => 'EkoCheras Extra Room 1']);
$resNo = 1000;
/** A stay: an eZee record with its Homemoka booking. Returns the eZee record id. */
function stay(string $start, string $end, string $mobile, array $o = []) {
    global $unit, $resNo;
    $o += ['source' => 'Website', 'rate' => 150, 'listing' => $unit, 'bstatus' => 5, 'discount' => '0', 'cur' => 'Checked Out',
        'first' => 'Aina', 'last' => 'Rahman', 'linked' => true, 'res' => 'RES' . (++$resNo)];
    $bid = $o['linked'] ? DB::table('bookings')->insertGetId(['listing_id' => $o['listing'], 'source' => $o['source'], 'price_night' => $o['rate'],
        'status' => $o['bstatus'], 'check_in' => $start, 'check_out' => $end]) : null;
    return DB::table('ezee_bookings')->insertGetId(['book_id' => $bid, 'SubBookingId' => $o['res'], 'Start' => $start, 'End' => $end, 'TotalDiscount' => $o['discount'],
        'ezee_current_status' => $o['cur'], 'Mobile' => $mobile, 'Country' => 'Malaysia', 'FirstName' => $o['first'], 'LastName' => $o['last'],
        'Source' => $o['source'] === 'Website' ? 'Walk In' : $o['source'], 'status' => 8]);
}
function fingerprint(): string {
    return md5(json_encode([DB::table('bookings')->orderBy('id')->get(), DB::table('ezee_bookings')->orderBy('id')->get(),
        DB::table('listings')->orderBy('id')->get(), DB::table('users')->orderBy('id')->get()]));
}
$today = '2026-12-10';
$A = '012-345 6789';   // Aina, +60123456789

echo "\n1. Which nights count\n";
stay('2026-10-01', '2026-10-03', $A);                                   // 2 nights: counts
stay('2026-10-10', '2026-10-12', $A, ['source' => 'Booking.com']);      // booking site
stay('2026-10-15', '2026-10-22', $A);                                   // 7 nights: weekly
stay('2026-10-25', '2026-10-26', $A, ['discount' => '-15.00']);         // discount (MOKABACK)
stay('2026-10-27', '2026-10-28', $A, ['listing' => $extra]);            // extra room
stay('2026-10-29', '2026-10-30', $A, ['bstatus' => 1]);                 // cancelled
stay('2026-12-09', '2026-12-12', $A);                                   // not checked out yet
stay('2026-11-01', '2026-11-02', $A, ['cur' => 'No Show']);             // no show
stay('2026-11-03', '2026-11-04', $A, ['cur' => 'Confirmed Reservation']); // never checked in
stay('2026-11-05', '2026-11-06', '601546000123');                       // a booking site's relay number
stay('2025-10-01', '2025-10-03', $A);                                   // older than 12 months
stay('2026-11-07', '2026-11-08', $A, ['linked' => false]);              // not on a unit yet
Loyalty::turn(true, null);
$before = fingerprint();
$card = Loyalty::createCard($A, 'aina rahman', 1, 'staff', $today);
check('mobile is stored as one clean number', $card->phone_e164 === '+60123456789', $card->phone_e164);
check('the guest page name is the first name only', $card->first_name === 'Aina', $card->first_name);
check('only the direct, daily, checked-out stay counts: 2 stamps', Loyalty::recount($card, null, $today) === 2, Loyalty::filled($card));
check('one stay row is written', LoyaltyStamp::where('card_id', $card->id)->count() === 1);
check('counting twice changes nothing', Loyalty::recount($card, null, $today) === 2 && LoyaltyStamp::count() === 1);

echo "\n2. Two rooms, head start, and the free night\n";
stay('2026-11-10', '2026-11-12', $A, ['rate' => 200]);                          // 2 nights
stay('2026-11-10', '2026-11-12', $A, ['rate' => 260, 'listing' => $unit2]);     // second room, same nights
check('two rooms on the same nights are one stamp a night: 4 stamps', Loyalty::recount($card, null, $today) === 4, Loyalty::filled($card));
stay('2026-11-20', '2026-11-23', $A, ['rate' => 100]);                          // 3 more past nights
check('nights from before the card stop at 4: no free night from the head start', Loyalty::recount($card, null, $today) === 4 && !LoyaltyReward::exists());
stay('2026-12-10', '2026-12-11', $A, ['rate' => 120]);                          // a stay after the card was made
check('one new night after joining fills the card', Loyalty::recount($card, null, '2026-12-11') === 5, Loyalty::filled($card));
$reward = LoyaltyReward::where('card_id', $card->id)->first();
check('a free night is ready', $reward && $reward->status === 'ready');
check('worth the average of the five stamped nights (150,150,200,200,120 = 164)', $reward && abs($reward->value_cap - 164.0) < 0.001, $reward->value_cap ?? null);
check('to be used within 6 months', $reward && $reward->use_by->toDateString() === '2027-06-11', $reward ? $reward->use_by->toDateString() : null);
stay('2026-12-12', '2026-12-14', $A);
Loyalty::recount($card, null, '2026-12-20');
check('a full card is frozen: still one free night, 5 stamps', LoyaltyReward::count() === 1 && Loyalty::filled($card) === 5 && (int) LoyaltyStamp::where('card_id', $card->id)->sum('counted') === 5);

echo "\n3. Using the free night\n";
$disc  = stay('2027-01-10', '2027-01-11', $A, ['discount' => '-150.00', 'cur' => 'Confirmed Reservation']);
$peak  = stay('2027-02-05', '2027-02-06', $A, ['cur' => 'Confirmed Reservation']);
$other = stay('2027-01-12', '2027-01-13', '019-888 7777', ['cur' => 'Confirmed Reservation', 'first' => 'Daniel', 'last' => 'Lim']);
$ota   = stay('2027-01-14', '2027-01-15', $A, ['source' => 'Agoda', 'cur' => 'Confirmed Reservation']);
$good  = stay('2027-01-16', '2027-01-18', $A, ['rate' => 210, 'cur' => 'Confirmed Reservation', 'res' => 'RES7777']);
$t = '2027-01-05';
check('refused when the booking has a discount (the owner would be short)', str_contains((string) refused(fn () => Loyalty::redeem($card, $disc, '2027-01-10', 2, null, $t)), 'discount'));
check('refused on a peak night', str_contains((string) refused(fn () => Loyalty::redeem($card, $peak, '2027-02-05', 2, null, $t)), 'peak'));
check('refused on a booking-site stay', str_contains((string) refused(fn () => Loyalty::redeem($card, $ota, '2027-01-14', 2, null, $t)), 'Not a direct'));
check('refused when the booking is under another mobile', str_contains((string) refused(fn () => Loyalty::redeem($card, $other, '2027-01-12', 2, null, $t)), 'different number'));
check('refused for a night outside the stay', refused(fn () => Loyalty::redeem($card, $good, '2027-01-18', 2, null, $t)) !== null);
check('refused on a stay that earned stamps', refused(fn () => Loyalty::redeem($card, LoyaltyStamp::where('card_id', $card->id)->where('counted', '>', 0)->value('ezee_booking_id'), '2026-10-01', 2, null, '2026-10-05')) !== null);
check('nothing was used by the refusals', LoyaltyReward::where('status', 'used')->count() === 0);
$r = Loyalty::redeem($card, $good, '2027-01-16', 2, null, $t);
check('used on the right stay', $r->status === 'used' && $r->res === 'RES7777' && $r->night->toDateString() === '2027-01-16');
check('MOKA pays up to the cap: rate 210, cap 164 → 164', abs($r->moka_pays - 164.0) < 0.001 && abs($r->night_rate - 210.0) < 0.001, $r->moka_pays);
check('a second free night on the same card is refused', refused(fn () => Loyalty::redeem($card, $peak, '2027-02-05', 2, null, $t)) !== null);
Loyalty::undoRedeem($r->fresh(), 3);
check('a manager can undo it', LoyaltyReward::first()->status === 'ready' && LoyaltyReward::first()->ezee_booking_id === null);
$r = Loyalty::redeem($card, $other, '2027-01-12', 2, 'Guest booked under her husband\'s phone, IC seen', $t);
check('a manager can confirm a stay under another mobile, with the reason kept', $r->status === 'used' && str_contains($r->override_reason, 'husband') && abs($r->moka_pays - 150.0) < 0.001);
$r->update(['finance_at' => now()]);
check('no undo after Finance has recorded it', refused(fn () => Loyalty::undoRedeem($r->fresh(), 3)) !== null);

echo "\n4. A free night that is not used in time\n";
$B = '017-222 3333';
foreach ([['2026-09-01', '2026-09-03'], ['2026-09-10', '2026-09-12']] as [$s, $e]) stay($s, $e, $B, ['first' => 'Wei', 'last' => 'Chong']);
$cardB = Loyalty::createCard($B, 'Wei Chong', 1, 'staff', '2026-12-01');
stay('2026-12-02', '2026-12-03', $B, ['first' => 'Wei', 'last' => 'Chong']);
Loyalty::recount($cardB, null, '2026-12-05');
check('second card is full', LoyaltyReward::where('card_id', $cardB->id)->value('status') === 'ready');
Loyalty::recountAll('2027-06-06');
check('it expires the day after its use-by date', LoyaltyReward::where('card_id', $cardB->id)->value('status') === 'expired');
check('an expired free night cannot be used', refused(fn () => Loyalty::redeem($cardB, $good, '2027-01-16', 2, null, '2027-06-06')) !== null);

echo "\n5. Staff add a stay by RES\n";
$C = '011-5555 4444';
$cardC = Loyalty::createCard($C, 'Siti Aminah', 1, 'staff', $today);
$noMobile  = stay('2026-11-01', '2026-11-03', '', ['first' => 'Siti', 'last' => 'Aminah', 'res' => 'RES8001']);
$otherName = stay('2026-11-05', '2026-11-06', '', ['first' => 'Rajesh', 'last' => 'Kumar']);
$aStay     = DB::table('ezee_bookings')->where('SubBookingId', 'RES1001')->value('id');   // on Aina's card
$otaStay   = stay('2026-11-08', '2026-11-09', '', ['first' => 'Siti', 'last' => 'Aminah', 'source' => 'Airbnb']);
Loyalty::addStay($cardC, $noMobile, 5);
check('a stay with no mobile and the same name is added: 2 stamps', Loyalty::filled($cardC) === 2 && LoyaltyStamp::where('ezee_booking_id', $noMobile)->value('how') === 'staff');
check('a different guest name is refused without a manager', str_contains((string) refused(fn () => Loyalty::addStay($cardC, $otherName, 5)), 'manager'));
check('a stay on another card is refused', str_contains((string) refused(fn () => Loyalty::addStay($cardC, $aStay, 5)), 'another card'));
check('a booking-site stay is refused', refused(fn () => Loyalty::addStay($cardC, $otaStay, 5)) !== null);
check('the same stay twice is refused', refused(fn () => Loyalty::addStay($cardC, $noMobile, 5)) !== null);
DB::table('bookings')->where('id', DB::table('ezee_bookings')->where('id', $noMobile)->value('book_id'))->update(['status' => 1]);
Loyalty::recount($cardC, null, $today);
check('when that booking is cancelled later, its stamps go', Loyalty::filled($cardC) === 0);
DB::table('bookings')->where('id', DB::table('ezee_bookings')->where('id', $noMobile)->value('book_id'))->update(['status' => 5]);
Loyalty::recount($cardC, null, $today);
Loyalty::removeStay($cardC, LoyaltyStamp::where('ezee_booking_id', $noMobile)->value('id'), 5);
check('staff can remove a stay they added', Loyalty::filled($cardC) === 0 && !LoyaltyStamp::where('ezee_booking_id', $noMobile)->exists());
$before = fingerprint();   // the two status flips above were the test's own doing

echo "\n6. Cards: limits and bad numbers\n";
check('a relay number cannot have a card', refused(fn () => Loyalty::createCard('601546000999', 'Some Guest', 1)) !== null);
check('a number that is too short is refused', refused(fn () => Loyalty::createCard('12345', 'Some Guest', 1)) !== null);
check('one card per mobile', str_contains((string) refused(fn () => Loyalty::createCard('+60 12 345 6789', 'Aina', 1)), 'already has a card'));
config(['loyalty.max_cards' => 3]);
check('no more cards than the test allows', str_contains((string) refused(fn () => Loyalty::createCard('013-111 2222', 'Extra Guest', 1)), 'limited to 3'));
Loyalty::close($cardC, 'Guest asked to stop', 9);
check('closing a card frees a place', $cardC->fresh()->status === 'closed' && Loyalty::openCards() === 2);

echo "\n7. The draw\n";
DB::table('loyalty_test_group')->delete();
config(['loyalty.max_cards' => 30, 'loyalty.test_invites' => 3]);
$mk = function (string $mobile, int $nights, array $o = []) { for ($i = 0; $i < $nights; $i++) { $d = date('Y-m-d', strtotime('2026-08-01 +' . ($i * 9) . ' day')); stay($d, date('Y-m-d', strtotime($d . ' +1 day')), $mobile, $o + ['first' => 'Guest', 'last' => 'N' . substr($mobile, -4)]); } };
foreach (['0161110001', '0161110002', '0161110003', '0161110004', '0161110005', '0161110006'] as $i => $m) $mk($m, $i % 2 ? 3 : 4);
$mk('0162220001', 2);                                    // too few nights
$mk('0162220002', 5);                                    // already a regular
$mk('+6591234567', 3);                                   // not a Malaysian mobile
$mk('0162220003', 2, ['first' => 'Ali', 'last' => 'Bakar']); $mk('0162220003', 1, ['first' => 'Mei', 'last' => 'Ling']);   // one number, two people (the dates overlap: 2 nights + a different name)
$c = Loyalty::candidates($today);
check('only single-name Malaysian mobiles with 3 or 4 nights and no card are eligible: 6', $c->count() === 6, $c->pluck('phone_e164'));
$before = fingerprint();
$logBefore = DB::table('loyalty_log')->count();
$d = Loyalty::draw(7, $today);
check('3 invited, 3 kept to compare', $d === ['invited' => 3, 'compare' => 3], $d);
check('each invited guest has a card with their real past nights (3 or 4 stamps)', LoyaltyCard::where('origin', 'test')->get()->every(fn ($k) => in_array(Loyalty::filled($k), [3, 4], true)));
check('nobody starts with a free night', LoyaltyReward::whereIn('card_id', LoyaltyCard::where('origin', 'test')->pluck('id'))->count() === 0);
check('the draw can be done once only', str_contains((string) refused(fn () => Loyalty::draw(7, $today)), 'already'));
$inv = DB::table('loyalty_test_group')->where('side', 'invite')->value('phone_e164');
$cmp = DB::table('loyalty_test_group')->where('side', 'compare')->value('phone_e164');
check('bookings, eZee records, listings and users are exactly as before the draw', fingerprint() === $before);
stay('2026-12-15', '2026-12-17', $inv, ['cur' => 'Confirmed Reservation', 'first' => 'Guest', 'last' => 'N']);   // the test's own new booking
$before = fingerprint();
$res = Loyalty::results('2026-12-12');
check('result: 1 of 3 invited booked again, 0 of 3 not invited', $res['sides']['invite']['back'] === 1 && $res['sides']['compare']['back'] === 0 && $res['sides']['invite']['pct'] === 33, $res['sides']);

echo "\n8. Switched off\n";
Loyalty::turn(false, null);
check('the daily count does nothing when off', Loyalty::recountAll($today)['on'] === false);
check('no draw when off', str_contains((string) refused(fn () => Loyalty::draw(7, $today)), 'Switch the card on'));
$tok = $card->token;
$get = fn (string $path) => $kernel->handle(Request::create($path, 'GET'));
check('guest link shows "not available" when off (404)', $get('/card/' . $tok)->getStatusCode() === 404);
Loyalty::turn(true, null);

echo "\n9. The guest's page\n";
$resp = $get('/card/' . $cardB->token);
$html = $resp->getContent();
check('opens with the private link (200)', $resp->getStatusCode() === 200, $resp->getStatusCode());
check('shows the first name and the last four digits only', str_contains($html, 'Hi Wei') && str_contains($html, '3333') && !str_contains($html, '0172223333') && !str_contains($html, '60172223333') && !str_contains($html, 'Chong'));
check('shows no unit, RES or booking detail', !str_contains($html, 'EkoCheras') && !str_contains($html, 'RES'));
check('not for search engines, not cached', str_contains($html, 'noindex') && str_contains((string) $resp->headers->get('Cache-Control'), 'no-store'));
check('the visit is counted once opened', $cardB->fresh()->opens === 1 && $cardB->fresh()->opened_at !== null);
$testCard = LoyaltyCard::where('origin', 'test')->first();
$h2 = $get('/card/' . $testCard->token)->getContent();
check('an invited guest sees their stamps and how many to go', (bool) preg_match('/[34] of 5 stamps\. [12] more night/', $h2));
check('a wrong link is "not available" (404)', $get('/card/' . str_repeat('a', 32))->getStatusCode() === 404);
check('a malformed link is 404', $get('/card/short')->getStatusCode() === 404);
check('a closed card says so (410)', $get('/card/' . $cardC->token)->getStatusCode() === 410);
$man = $get('/card/' . $cardB->token . '/app.webmanifest');
check('home-screen file is served', $man->getStatusCode() === 200 && str_contains($man->getContent(), 'MOKA Card'));
check('the staff message carries the link and the stamps', str_contains(Loyalty::message($testCard), $testCard->url()) && (bool) preg_match('/already have [34] of 5/', Loyalty::message($testCard)));

echo "\n10. Staff pages need a staff login\n";
foreach (['/admin/loyalty', '/admin/loyalty/test', '/admin/loyalty/free-nights', '/admin/loyalty/cards/' . $card->id] as $p) {
    $s = $get($p)->getStatusCode();
    check("$p is closed to a signed-out visitor", in_array($s, [302, 401, 403], true), $s);
}

echo "\n11. Data safety\n";
Loyalty::recountAll('2026-12-20');
check('bookings, eZee records, listings and users are exactly as before the daily count and the pages', fingerprint() === $before);
check('every action is in the card history', DB::table('loyalty_log')->count() > $logBefore);
check('mobile share reads without writing', is_array(Loyalty::mobileShare(30, $today)) && fingerprint() === $before);
check('no mail was sent', Mail::sent(\Illuminate\Mail\Mailable::class)->count() === 0 && Mail::queued(\Illuminate\Mail\Mailable::class)->count() === 0);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
