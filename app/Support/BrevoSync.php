<?php

namespace App\Support;

use App\DataLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Passes the guest newsletter list from Homemoka to Brevo (Sam, 29 Nov 2026). Homemoka is the
 * master; Brevo holds a copy for sending. It only ever adds a guest or updates their details.
 * It sends no email, and it never switches a guest who unsubscribed in Brevo back on.
 *
 * Only the email, name, building, last check-out and where they joined are passed. No phone
 * numbers and no bank details.
 *
 * Safeguards: 'off' by default; a 'show' mode that passes nobody; a ceiling per night; it stops
 * if the guest list has shrunk in a way that looks like a fault; one guest failing never stops
 * the others; the key is read from the server's .env and is never written to a log.
 */
class BrevoSync
{
    private const API = 'https://api.brevo.com/v3';

    /** Most guests that may be switched off in Brevo in one night (they left the Homemoka list). */
    private const STOP_CEILING = 20;

    /** What Brevo receives for one guest. Empty details are left out, so nothing is ever blanked. */
    public static function attributes(array $g): array
    {
        return array_filter([
            'NAME'          => trim((string) $g['name']),
            'BUILDING'      => trim((string) $g['building']),
            'LAST_CHECKOUT' => (string) $g['last_out'],
            'JOINED_FROM'   => (string) $g['source'],
        ], fn ($v) => $v !== '');
    }

    public static function hash(array $g): string
    {
        return sha1(json_encode(self::attributes($g)));
    }

    /**
     * Marks guests as already in Brevo without calling Brevo: the ones loaded by hand on
     * 29 Nov 2026. Earlier guests (old refund form) all count; refund-form and website guests
     * only if they joined before $before, so anyone newer is checked properly by the nightly run.
     */
    public static function seed(string $before): int
    {
        $known = DB::table('brevo_contacts')->pluck('email')->flip();
        $rows  = [];
        foreach (NewsletterGuests::list() as $g) {
            $recentForm = in_array($g['source'], ['Refund form', 'Website sign-up'], true) && $g['joined'] >= $before;
            if (isset($known[$g['email']]) || $recentForm) {
                continue;
            }
            $rows[] = ['email' => $g['email'], 'hash' => self::hash($g), 'synced_at' => now(), 'note' => 'loaded by hand 29 Nov 2026', 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('brevo_contacts')->insert($chunk);
        }

        return count($rows);
    }

    /**
     * One nightly run. $mode: off | show | on. Returns a summary; the same summary is kept in
     * data_logs under "Brevo sync".
     */
    public static function run(?string $mode = null): array
    {
        $mode = $mode ?: (string) config('moka.brevo.sync', 'off');
        if (!in_array($mode, ['show', 'on'], true)) {
            return ['mode' => 'off', 'result' => 'Switched off. Nothing done.'];
        }

        $guests = NewsletterGuests::list()->keyBy('email');
        $known  = DB::table('brevo_contacts')->get()->keyBy('email');
        $live   = $known->whereNull('blocked_at');

        $new = []; $changed = [];
        foreach ($guests as $email => $g) {
            if (!isset($known[$email])) {
                $new[] = $g;
            } elseif (!$known[$email]->blocked_at && $known[$email]->hash !== self::hash($g)) {
                $changed[] = $g;
            }
        }
        $gone = $live->keys()->diff($guests->keys())->values()->all();

        $sum = ['mode' => $mode, 'list' => $guests->count(), 'new' => count($new), 'changed' => count($changed), 'left_list' => count($gone),
            'added' => 0, 'updated' => 0, 'unsubscribed_in_brevo' => 0, 'stopped_in_brevo' => 0, 'failed' => 0];

        $ceiling = (int) config('moka.brevo.ceiling', 200);
        if (count($new) + count($changed) > $ceiling) {
            return self::finish($sum, 'stopped', (count($new) + count($changed)) . " guests to pass is above the ceiling of $ceiling. Nobody was passed. Check why, then raise the ceiling for one run if it is right.");
        }
        if (count($gone) > self::STOP_CEILING) {
            return self::finish($sum, 'stopped', count($gone) . ' guests have left the Homemoka list in one night. That looks like a fault. Nothing was changed in Brevo.');
        }
        if ($mode === 'show') {
            return self::finish($sum, 'show', 'Show only. Nothing was passed to Brevo.');
        }

        $key = (string) config('moka.brevo.key');
        if ($key === '') {
            return self::finish($sum, 'stopped', 'No Brevo key on the server. Nothing was passed.');
        }
        $list = (int) config('moka.brevo.list_id');
        $http = fn () => Http::withHeaders(['api-key' => $key, 'accept' => 'application/json'])->timeout(20);
        $row  = function (string $email, array $set) {
            DB::table('brevo_contacts')->updateOrInsert(['email' => $email], $set + ['updated_at' => now()]);
        };

        $run = 0;   // failures in a row
        foreach (array_merge($new, $changed) as $g) {
            $email = $g['email'];
            try {
                $path = self::API . '/contacts/' . rawurlencode($email);
                $have = $http()->get($path);
                if (in_array($have->status(), [401, 403, 429], true)) {
                    return self::finish($sum, 'stopped', self::refusal($have->status(), $have->json('message')));
                }
                if ($have->status() === 404) {
                    $made = $http()->post(self::API . '/contacts', ['email' => $email, 'attributes' => (object) self::attributes($g), 'listIds' => [$list]]);
                    if (!$made->successful()) {
                        throw new \RuntimeException('add refused: ' . $made->status() . ' ' . mb_substr((string) $made->json('message'), 0, 120));
                    }
                    $row($email, ['hash' => self::hash($g), 'synced_at' => now(), 'blocked_at' => null, 'note' => 'added']);
                    $sum['added']++;
                } elseif ($have->successful()) {
                    if ($have->json('emailBlacklisted')) {
                        // They unsubscribed in Brevo. Leave them exactly as they are.
                        $row($email, ['hash' => self::hash($g), 'synced_at' => now(), 'blocked_at' => now(), 'note' => 'unsubscribed in Brevo']);
                        $sum['unsubscribed_in_brevo']++;
                    } else {
                        $put = $http()->put($path, ['attributes' => (object) self::attributes($g), 'listIds' => [$list]]);
                        if (!$put->successful()) {
                            throw new \RuntimeException('update refused: ' . $put->status() . ' ' . mb_substr((string) $put->json('message'), 0, 120));
                        }
                        $row($email, ['hash' => self::hash($g), 'synced_at' => now(), 'note' => 'updated']);
                        $sum['updated']++;
                    }
                } else {
                    throw new \RuntimeException('look-up refused: ' . $have->status());
                }
                $run = 0;
            } catch (\Throwable $e) {
                $sum['failed']++;
                $sum['first_error'] = $sum['first_error'] ?? mb_substr($e->getMessage(), 0, 160);
                if (++$run >= 5) {
                    return self::finish($sum, 'stopped', 'Five guests failed in a row. Stopped; it will try again tomorrow.');
                }
            }
            usleep(200000);   // five guests a second at most, well inside Brevo's limit
        }

        // Guests who are no longer on the Homemoka list (they asked us to stop): switch them off in Brevo too.
        foreach ($gone as $email) {
            try {
                $put = $http()->put(self::API . '/contacts/' . rawurlencode($email), ['emailBlacklisted' => true]);
                if ($put->successful() || $put->status() === 404) {
                    $row($email, ['blocked_at' => now(), 'note' => 'stopped in Homemoka']);
                    $sum['stopped_in_brevo']++;
                } else {
                    $sum['failed']++;
                }
            } catch (\Throwable $e) {
                $sum['failed']++;
            }
            usleep(200000);
        }

        return self::finish($sum, $sum['failed'] ? 'done with failures' : 'done', null);
    }

    private static function refusal(int $status, $message): string
    {
        $why = $status === 429 ? 'Brevo says too many requests' : 'Brevo refused the key (' . $status . ')';

        return $why . ($message ? ': ' . mb_substr((string) $message, 0, 160) : '') . '. Stopped; nothing more was passed.';
    }

    private static function finish(array $sum, string $status, ?string $result): array
    {
        $sum['result'] = $result ?: "Passed to Brevo: {$sum['added']} added, {$sum['updated']} updated.";
        try {
            DataLog::create(['related_id' => 0, 'title' => 'Brevo sync', 'status' => mb_substr($status, 0, 20), 'data' => json_encode($sum)]);
        } catch (\Throwable $e) {
            // the log line must never be the reason the job fails
        }

        return $sum + ['status' => $status];
    }

    /** For the Newsletter lists page: the switch and the last run. */
    public static function status(): array
    {
        $last = DataLog::where('title', 'Brevo sync')->orderByDesc('id')->first();

        return [
            'mode' => in_array(config('moka.brevo.sync'), ['show', 'on'], true) ? config('moka.brevo.sync') : 'off',
            'when' => $last ? $last->created_at : null,
            'last' => $last ? (json_decode((string) $last->data, true) ?: []) : [],
        ];
    }
}
