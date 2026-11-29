<?php

namespace App\Console\Commands;

use App\Support\Loyalty;
use Illuminate\Console\Command;

/**
 * Count the loyalty cards' stamps from the stays (daily, after the morning eZee jobs).
 * Reads bookings; writes only to the loyalty tables. Does nothing while the card is
 * switched off on the Loyalty page.
 */
class LoyaltyCount extends Command
{
    protected $signature = 'loyalty:count';
    protected $description = 'Count loyalty card stamps from direct daily stays (daily at 07:10)';

    public function handle(): int
    {
        $r = Loyalty::recountAll();
        if (!$r['on']) {
            $this->info('Loyalty card is switched off: nothing counted.');

            return self::SUCCESS;
        }
        $this->info("Counted {$r['cards']} cards; {$r['earned']} free nights earned" . (!empty($r['failed']) ? "; {$r['failed']} cards failed (see the log)" : '') . '.');

        return self::SUCCESS;
    }
}
