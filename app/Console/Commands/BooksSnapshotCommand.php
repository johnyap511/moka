<?php

namespace App\Console\Commands;

use App\Support\BooksSnapshot;
use Illuminate\Console\Command;

/**
 * Write down what is on the books tonight (nightly at 23:40), so pickup and forecast
 * accuracy can be measured later. Reads bookings; writes only to the books_* tables.
 * One bad booking or group is skipped and noted; the rest is still saved.
 */
class BooksSnapshotCommand extends Command
{
    protected $signature = 'books:snapshot';
    protected $description = 'Save what is on the books tonight, by stay date, building and room type (nightly at 23:40)';

    public function handle(): int
    {
        $r = BooksSnapshot::take();
        $line = "Snapshot {$r['date']}: {$r['rows']} rows for {$r['groups']} building and room type groups, {$r['forecasts']} forecasts"
            . ($r['failed'] ? "; {$r['failed']} skipped (see the note on the run and the log)" : '') . '.';
        $r['ok'] ? $this->info($line) : $this->error($line);
        foreach ($r['notes'] as $n) {
            $this->line('  ' . $n);
        }

        // A skipped row is not a failed run. Only a run that could not start at all reports failure.
        return $r['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
