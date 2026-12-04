<?php

namespace App\Console;

use App\Console\Commands\BookingReminderFeedbackCommand;
use App\Console\Commands\EZEEGetBookingsCommand;
use App\Console\Commands\HistoricalApi;
use App\Console\Commands\UpdateVersionCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        UpdateVersionCommand::class,
        BookingReminderFeedbackCommand::class,
        EZEEGetBookingsCommand::class,
        HistoricalApi::class,
        \App\Console\Commands\BackfillEzeeFolioNo::class,
        \App\Console\Commands\BackfillEzeeFolioNumbers::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')
        //          ->hourly();
        // Runs for several minutes against the EZEE API, so it must never
        // overlap itself — everyMinute() previously stacked one run per minute
        // and saturated CPU.
        // Assignment runs on a rolling fortnight rather than from today, so a
        // missed day heals itself on the next run instead of leaving those
        // bookings unassigned for ever — which is how August came to have 506
        // outstanding. It does not rescan history, so it stays cheap.
        $schedule->command('ezee:auto-assign', ['--from' => now()->subDays(14)->toDateString()])
            ->dailyAt('06:00')
            ->withoutOverlapping()
            ->runInBackground();

        // EZEE's notification queue is the only feed that reports a cancellation
        // by name. Read after the hourly sync, so a cancellation lands before
        // the reconcile could act on the reservation.
        $schedule->command('ezee:notifications')->hourlyAt(10)->withoutOverlapping();
        // Charges posted at checkout do not always change eZee's modified time: re-read yesterday's and today's departures before the 06:00 reconcile.
        $schedule->command('ezee:refresh-departures')->dailyAt('05:40')->withoutOverlapping();
        // Room list (19 Oct 2026): new units added in eZee (Mesahill) were invisible on the Room Mapping page
        // because the list had last been pulled by hand on 1 Sep. Refresh it daily before the reconcile.
        $schedule->command('ezee:sync-rooms')->dailyAt('05:30')->withoutOverlapping();
        // PMS check (15 Oct 2026): after the 06:00 reconcile, compare eZee with Homemoka on unit,
        // dates, status and amount for the last 60 days and keep the differences for a person.
        $schedule->command('pms:reconcile', ['--days' => 60])->dailyAt('06:30')->withoutOverlapping()->runInBackground();
        // Owner reports: hand a queued run to the report service (a web request cannot wait the minutes it takes).
        $schedule->command('reports:run')->everyMinute()->withoutOverlapping(30)->runInBackground();
        // Tell Bing (and the answer engines on its index) about pages published or updated today.
        $schedule->command('seo:indexnow')->dailyAt('00:15');
        // Guest newsletter list to Brevo. Does nothing unless BREVO_SYNC is 'show' or 'on' in .env.
        $schedule->command('brevo:sync-guests')->dailyAt('03:30')->withoutOverlapping();
        // Deposit refund portal: the day's guest link, issued when the front desk starts sending check-out messages.
        $schedule->command('refunds:issue-link')->dailyAt('09:00');
        // Loyalty cards: count the stamps from the stays, after the morning eZee jobs. Does nothing while the card is switched off.
        $schedule->command('loyalty:count')->dailyAt('07:10')->withoutOverlapping();

        // On the books (4 Dec 2026): write down tonight's picture by stay date, building and room type, so
        // pickup and forecast accuracy can be measured later. After the 23:00 eZee sync; reads bookings only.
        $schedule->command('books:snapshot')->dailyAt('23:40')->withoutOverlapping();
        // New units (4 Dec 2026): open a record for each new listing and count first booking and weeks to 60%.
        $schedule->command('units:launch-count')->dailyAt('07:20')->withoutOverlapping();

        // EZEE never reports a cancellation; a cancelled reservation just stops
        // appearing. Without this sweep they accumulate silently, occupying
        // units and blocking real bookings.
        // Daily (7 Sep 2026): a void in eZee sends no event, so absence is the only
        // signal. Runs before the 06:00 auto-assign; unassigned reservations are
        // retired, assigned ones go to Needs Review.
        // PAUSED 18 Sep 2026: while auto-assign was down (10–18 Sep) the sweep retired 112
        // unassigned reservations as "absent", most of them real stays that later checked
        // out, and eZee's booking list also omits live monthly tenancies. Absence from that
        // list is not proof of a void. Stays off until the pull is proven complete; run by
        // hand with --dry-run only. See docs/HANDOFF-2026-09-04.md (18 Sep).
        // $schedule->command('ezee:sweep-cancelled')
        //     ->dailyAt('05:00')
        //     ->withoutOverlapping()
        //     ->runInBackground();

        // Same stay keyed twice goes to Needs Review (7 Sep 2026).
        $schedule->command('moka:duplicates')->dailyAt('05:30')->withoutOverlapping();

        $schedule->command('hour:update')
                ->hourly()
                ->withoutOverlapping(120);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
