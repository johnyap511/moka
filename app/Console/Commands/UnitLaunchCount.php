<?php

namespace App\Console\Commands;

use App\Support\UnitLaunches;
use Illuminate\Console\Command;

/**
 * New units, signed to live (daily at 07:20, after the morning eZee jobs): open a draft
 * record for each new listing, tie hand-typed records to their listing, and count first
 * booking and weeks to 60% occupancy. Reads bookings and listings; writes only to
 * unit_launches. One bad row is skipped and logged; the rest carry on.
 */
class UnitLaunchCount extends Command
{
    protected $signature = 'units:launch-count';
    protected $description = 'New units: open records for new listings and count first booking and weeks to 60% (daily at 07:20)';

    public function handle(): int
    {
        try {
            $r = UnitLaunches::sync();
        } catch (\Throwable $e) {
            report($e);
            $this->error('New units: the count could not start: ' . $e->getMessage());

            return self::FAILURE;
        }
        $this->info("New units: {$r['drafted']} records opened, {$r['linked']} tied to a listing, {$r['counted']} counted"
            . ($r['failed'] ? "; {$r['failed']} skipped (see the log)" : '') . '.');
        foreach ($r['notes'] as $n) {
            $this->line('  ' . $n);
        }

        return self::SUCCESS;
    }
}
