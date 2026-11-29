<?php

namespace App\Console\Commands;

use App\Support\BrevoSync;
use Illuminate\Console\Command;

/**
 * Nightly: pass new and changed guests on the newsletter list to Brevo. See App\Support\BrevoSync.
 * The switch is BREVO_SYNC in .env (off, show, on). --mode overrides it for one run by hand.
 */
class BrevoSyncGuests extends Command
{
    protected $signature = 'brevo:sync-guests {--mode= : off, show or on, for this run only} {--seed= : mark the guests loaded by hand as already in Brevo; give the date, e.g. 2026-11-29}';

    protected $description = 'Pass new and changed newsletter guests from Homemoka to Brevo';

    public function handle()
    {
        if ($before = $this->option('seed')) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $before)) {
                $this->error('Give --seed a date, for example --seed=2026-11-29');

                return 1;
            }
            $this->info(BrevoSync::seed($before) . ' guests marked as already in Brevo. Brevo was not called.');

            return 0;
        }

        try {
            $sum = BrevoSync::run($this->option('mode') ?: null);
        } catch (\Throwable $e) {
            $this->error('Brevo sync failed: ' . mb_substr($e->getMessage(), 0, 200));

            return 1;
        }
        foreach ($sum as $k => $v) {
            $this->line(str_pad($k, 24) . (is_scalar($v) ? $v : json_encode($v)));
        }

        return 0;
    }
}
