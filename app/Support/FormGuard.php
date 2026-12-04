<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Keeps bots out of the public forms without making visitors solve puzzles.
 * On 5–6 Oct 2026 one address posted 194 "RobertBeert" enquiries in a day,
 * straight to /contact without loading the page, skipping the honeypot.
 *
 *  - token: the form page issues a signed timestamp; a post without it, older
 *    than two hours, or quicker than four seconds after the page loaded is a bot;
 *  - cap: more than five posts from one address in a day;
 *  - repeat: the same name and email more than twice in a day;
 *  - look: a link in the message, or a message written mostly in a script no
 *    guest of ours writes to us in (Cyrillic, Greek, Arabic, Hebrew, Thai, CJK).
 *
 * A caught post is stored with spam = 1, no email goes out, and the visitor
 * sees the normal thank-you, so the bot learns nothing.
 */
class FormGuard
{
    public static function token(): string
    {
        return Crypt::encryptString((string) time());
    }

    /** The reason a post looks like a bot, or null when it looks human. */
    public static function reason(Request $request, string $table, string $message, string $name = '', string $email = ''): ?string
    {
        if ($request->filled('website_url')) {
            return 'honeypot';
        }
        try {
            $issued = (int) Crypt::decryptString((string) $request->input('ft'));
        } catch (\Throwable $e) {
            $issued = 0;
        }
        if (!$issued) {
            return 'no form token';
        }
        $age = time() - $issued;
        if ($age < 4) {
            return 'posted ' . $age . 's after the page loaded';
        }
        if ($age > 7200) {
            return 'form token expired';
        }
        $since = now()->subDay();
        if (DB::table($table)->where('ip', $request->ip())->where('created_at', '>=', $since)->count() >= 5) {
            return 'more than 5 posts from this address today';
        }
        if ($name !== '' && $email !== '' && DB::table($table)->where('email', $email)->where('name', $name)->where('created_at', '>=', $since)->count() >= 2) {
            return 'same name and email more than twice today';
        }
        if (preg_match('~https?://|www\.~i', $message)) {
            return 'link in message';
        }
        $letters = preg_match_all('/\p{L}/u', $message);
        $foreign = preg_match_all('/[\p{Cyrillic}\p{Greek}\p{Arabic}\p{Hebrew}\p{Thai}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $message);
        if ($letters >= 6 && $foreign / $letters > 0.5) {
            return 'message not in a script our guests use';
        }

        return null;
    }

    /**
     * Token and wording checks only, for a form whose table keeps no address or spam flag
     * (the estimate form). Used to decide whether the sender is emailed an acknowledgement.
     */
    public static function human(Request $request, string $text): bool
    {
        if ($request->filled('website_url')) {
            return false;
        }
        try {
            $issued = (int) Crypt::decryptString((string) $request->input('ft'));
        } catch (\Throwable $e) {
            return false;
        }
        $age = time() - $issued;
        if (!$issued || $age < 4 || $age > 7200) {
            return false;
        }
        if (preg_match('~https?://|www\.~i', $text)) {
            return false;
        }
        $letters = preg_match_all('/\p{L}/u', $text);
        $foreign = preg_match_all('/[\p{Cyrillic}\p{Greek}\p{Arabic}\p{Hebrew}\p{Thai}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $text);

        return !($letters >= 6 && $foreign / $letters > 0.5);
    }

    /**
     * The plainest bot test, for the newsletter sign-up box (Sam, 27 Nov 2026): no form token, or sent
     * under three seconds after the page loaded. An old token is accepted, so a visitor who left the
     * page open is not lost.
     */
    public static function quickBot(Request $request): bool
    {
        if ($request->filled('website_url')) {
            return true;
        }
        try {
            $issued = (int) Crypt::decryptString((string) $request->input('ft'));
        } catch (\Throwable $e) {
            return true;
        }

        return !$issued || (time() - $issued) < 3;
    }

    /**
     * Flood guard (4 Dec 2026). On 2 to 4 Dec one network (2.26.150.x, four addresses taking turns) loaded
     * the pages like a visitor, waited, and posted: 108 accounts, 115 newsletter sign-ups and 19 estimate
     * requests got through the token and honeypot. A person sends a form once or twice; a run does not.
     * Counts today's posts of one form from one address and from its network, and all posts of that form
     * in the hour. Returns the reason the post is over a limit, or null. Pass 0 to skip a limit.
     * If the count cannot be kept the post is let through, so a cache fault never turns visitors away.
     */
    public static function flood(Request $request, string $form, int $perIp, int $perNet, int $perHour = 0): ?string
    {
        try {
            $ip  = (string) $request->ip();
            $net = str_contains($ip, ':') ? implode(':', array_slice(explode(':', $ip), 0, 4)) : implode('.', array_slice(explode('.', $ip), 0, 3));
            $day = now()->toDateString();
            $kIp  = "flood:$form:ip:" . sha1($ip) . ':' . $day;
            $kNet = "flood:$form:net:" . sha1($net) . ':' . $day;
            $kHr  = "flood:$form:hour:" . now()->format('YmdH');
            Cache::add($kIp, 0, 90000);
            Cache::add($kNet, 0, 90000);
            if ($perIp && (int) Cache::increment($kIp) > $perIp) {
                return "more than $perIp from one address in a day";
            }
            if ($perNet && (int) Cache::increment($kNet) > $perNet) {
                return "more than $perNet from one network in a day";
            }
            // Counted only for posts that passed the two limits above, so a run from one network
            // cannot use up the hour for everyone else.
            if ($perHour) {
                Cache::add($kHr, 0, 4000);
                if ((int) Cache::increment($kHr) > $perHour) {
                    return "more than $perHour in an hour";
                }
            }

            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * May this post trigger an acknowledgement email (Sam, 27 Nov 2026)? An acknowledgement goes to an
     * address the visitor typed, so without a cap a bot could use our forms to email strangers. At most
     * three a day from one connection and one a day to one address; no email if the count cannot be kept.
     */
    public static function allowAck(Request $request, string $email): bool
    {
        try {
            $day  = now()->toDateString();
            $ipK  = 'ack:ip:' . sha1((string) $request->ip()) . ':' . $day;
            $toK  = 'ack:to:' . sha1(strtolower(trim($email))) . ':' . $day;
            Cache::add($ipK, 0, 90000);
            Cache::add($toK, 0, 90000);
            if ((int) Cache::get($ipK) >= 3 || (int) Cache::get($toK) >= 1) {
                return false;
            }
            Cache::increment($ipK);
            Cache::increment($toK);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
