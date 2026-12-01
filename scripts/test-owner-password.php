<?php
/*
 * Owner "Change password" tests (1 Dec 2026). Run: php scripts/test-owner-password.php
 * Uses a database in memory only: it never opens the local copy or the live system,
 * and mail is faked. Prints one line per check and exits 1 if any check fails.
 *
 * The rule under test: an owner can change their own password and nobody else's,
 * and only after typing the current one.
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
use Illuminate\Support\Facades\Hash;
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

/* ── The few tables a sign-in and a role check read, as small as they need to be ── */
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

$roleAdmin = DB::table('roles')->insertGetId(['name' => 'admin']);
$roleOwner = DB::table('roles')->insertGetId(['name' => 'owner']);
$person = function (string $name, int $role, string $password) {
    $id = DB::table('users')->insertGetId(['name' => $name, 'email' => strtolower($name) . '@example.test', 'password' => Hash::make($password)]);
    DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $id, 'user_type' => 'App\User']);
    return User::find($id);
};
$ownerA = $person('OwnerA', $roleOwner, 'first-password-A');
$ownerB = $person('OwnerB', $roleOwner, 'first-password-B');
$admin  = $person('Admin',  $roleAdmin, 'first-password-admin');

$hash  = fn (User $u) => DB::table('users')->where('id', $u->id)->value('password');
$opens = fn (User $u, string $password) => Hash::check($password, $hash($u));

/* One request as the given person (null = signed out). $fresh clears the "too many tries" counter first. */
$send = function (?User $as, string $method, string $path, array $data = [], bool $fresh = true) use ($kernel, $app) {
    if ($fresh) Cache::flush();
    $app['session.store']->flush();
    $as ? Auth::guard()->setUser($as->fresh()) : Auth::guard()->forgetUser();
    return $kernel->handle(Request::create($path, $method, $data));
};
$said = fn (string $key) => (string) $app['session.store']->get($key);
$form = fn (string $current, string $new, ?string $again = null) => ['current_password' => $current, 'password' => $new, 'c_password' => $again ?? $new];
$url  = '/owner/update/change_password';

echo "\n1. Nobody else's password\n";
$before = [$hash($ownerA), $hash($ownerB), $hash($admin)];
$send($ownerA, 'PUT', "$url/{$admin->id}", $form('first-password-A', 'attacker-chosen-1'));
check("an owner cannot set an admin's password by putting the admin's number in the address", $hash($admin) === $before[2] && !$opens($admin, 'attacker-chosen-1'));
$send($ownerA, 'PUT', "$url/{$ownerB->id}", $form('first-password-A', 'attacker-chosen-2'));
check("an owner cannot set another owner's password the same way", $hash($ownerB) === $before[1] && !$opens($ownerB, 'attacker-chosen-2'));
$send($ownerA, 'PUT', "$url/{$admin->id}", ['password' => 'attacker-chosen-3', 'c_password' => 'attacker-chosen-3']);
check('the old form (no current password) changes nothing for anyone', $hash($admin) === $before[2] && !$opens($ownerA, 'attacker-chosen-3') && !$opens($admin, 'attacker-chosen-3'));
$send($ownerA, 'PUT', "$url/{$admin->id}", $form('first-password-admin', 'attacker-chosen-4'));
check("knowing the address is not enough even with the other person's number", $hash($admin) === $before[2]);

echo "\n2. Signed out\n";
$r = $send(null, 'PUT', $url, $form('first-password-A', 'whatever-123'));
check('a signed-out visitor is sent away', in_array($r->getStatusCode(), [302, 401, 403], true), $r->getStatusCode());
$r = $send(null, 'PUT', "$url/{$ownerA->id}", $form('first-password-A', 'whatever-123'));
check('and nothing is changed', !$opens($ownerA, 'whatever-123') && !$opens($admin, 'whatever-123'));

echo "\n3. Your own password, with care\n";
DB::table('users')->where('id', $ownerA->id)->update(['password' => $before[0]]);   // back to the start, whatever the checks above did
$send($ownerA, 'PUT', $url, $form('not-my-password', 'brand-new-pass-1'));
check('refused when the current password is wrong', $opens($ownerA, 'first-password-A') && $said('error') !== '' && $said('success') === '', $said('error'));
$send($ownerA, 'PUT', $url, $form('', 'brand-new-pass-1'));
check('refused when the current password is left empty', $opens($ownerA, 'first-password-A') && $said('success') === '');
$send($ownerA, 'PUT', $url, $form('first-password-A', 'short'));
check('refused when the new password is under 8 characters', $opens($ownerA, 'first-password-A') && $said('error') !== '' && $said('success') === '', $said('error'));
$send($ownerA, 'PUT', $url, $form('first-password-A', 'brand-new-pass-1', 'brand-new-pass-2'));
check('refused when the two new passwords differ', $opens($ownerA, 'first-password-A') && $said('error') !== '' && $said('success') === '');
$send($ownerA, 'PUT', $url, $form('first-password-A', ''));
check('an empty form does not say "changed"', $opens($ownerA, 'first-password-A') && $said('success') === '', $said('success'));
$send($ownerA, 'PUT', $url, $form('first-password-A', 'first-password-A'));
check('refused when the new password is the same as the current one', $said('success') === '' && $said('error') !== '');

$send($ownerA, 'PUT', $url, $form('first-password-A', 'brand-new-pass-1'));
check('changed when everything is right', $opens($ownerA, 'brand-new-pass-1') && !$opens($ownerA, 'first-password-A') && $said('success') !== '', $said('error'));
check('nobody else was touched', $hash($ownerB) === $before[1] && $hash($admin) === $before[2]);
$send($ownerA, 'PUT', "$url/{$ownerA->id}", $form('brand-new-pass-1', 'brand-new-pass-2'));
check('a form left open from before the fix (own number in the address) still works', $opens($ownerA, 'brand-new-pass-2'));

echo "\n4. Guessing\n";
$codes = [];
for ($i = 0; $i < 8; $i++) $codes[] = $send($ownerA, 'PUT', $url, $form("guess-number-$i", 'brand-new-pass-9'), $i === 0)->getStatusCode();
check('after a few wrong tries in a minute the page says wait (429)', in_array(429, $codes, true) && $codes[0] !== 429, $codes);
check('and the password is still the last one set', $opens($ownerA, 'brand-new-pass-2'));

echo "\n5. The page\n";
$r = $send($ownerA, 'GET', '/owner/change_password');
$html = $r->getContent();
check('opens for an owner (200)', $r->getStatusCode() === 200, $r->getStatusCode());
check('asks for the current password', str_contains($html, 'name="current_password"'));
check("the form's address carries no account number", (bool) preg_match('#action="/owner/update/change_password"#', $html));
check('an admin without the owner role cannot open it', in_array($send($admin, 'GET', '/owner/change_password')->getStatusCode(), [302, 401, 403], true));
check('no mail was sent', Mail::sent(\Illuminate\Mail\Mailable::class)->count() === 0 && Mail::queued(\Illuminate\Mail\Mailable::class)->count() === 0);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
