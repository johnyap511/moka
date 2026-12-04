<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two small records that cannot be rebuilt later (Sam, 4 Dec 2026).
 *
 * 1. What is on the books, written down every night: per stay date, building and room
 *    type, the nights and room revenue booked as of that night. A booking that is later
 *    cancelled or repriced changes the bookings table, so yesterday's picture is lost
 *    unless it is saved. With it, pickup and forecast accuracy can be measured.
 * 2. Signed to live: for each new unit, the date signed, the date live, the first booking
 *    and how many weeks it took to reach 60% occupancy.
 *
 * New tables only. Nothing here changes a booking, a listing or an eZee record.
 * Text columns are short on purpose and the code trims to fit (see the 18 Sep 2026
 * incident, when one long note stopped a daily job for eight days).
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('books_snapshots', function (Blueprint $t) {
            $t->id();
            $t->date('snapshot_date');                              // the night the picture was taken
            $t->date('stay_date');                                  // the night being stayed
            $t->string('building', 60);
            $t->string('room_type', 100);                           // as the Revenue desk names it; "Other" when unknown
            $t->unsignedSmallInteger('units_live')->default(0);     // units switched on
            $t->unsignedSmallInteger('units_trading')->default(0);  // of those, units that are selling (Revenue desk rule)
            $t->unsignedSmallInteger('short_nights')->default(0);   // unit-nights booked on short stays
            $t->decimal('short_revenue', 12, 2)->default(0);        // nights × nightly rate, before SST, cleaning left out
            $t->unsignedSmallInteger('long_nights')->default(0);    // unit-nights on stays of 21 nights or more
            $t->decimal('long_revenue', 12, 2)->default(0);
            $t->dateTime('created_at')->nullable();
            $t->unique(['snapshot_date', 'stay_date', 'building', 'room_type'], 'books_snapshots_one');
            $t->index(['stay_date', 'building'], 'books_snapshots_stay');
        });

        // The month's likely finish as the Portfolio page worked it out that night, so the
        // forecast can later be set beside what the month really did.
        Schema::create('books_forecasts', function (Blueprint $t) {
            $t->id();
            $t->date('snapshot_date');
            $t->string('month', 7);                                 // 2026-12
            $t->string('building', 60);                             // "All buildings" for the whole portfolio
            $t->unsignedSmallInteger('units')->default(0);
            $t->unsignedSmallInteger('days_left')->default(0);      // nights of the month still to come, tonight included
            $t->decimal('on_books', 12, 2)->default(0);             // room revenue already booked for the month
            $t->decimal('expected_pickup', 12, 2)->default(0);      // what normally still arrives
            $t->unsignedInteger('pickup_nights')->default(0);
            $t->decimal('likely_finish', 12, 2)->default(0);        // on_books + expected_pickup
            $t->dateTime('created_at')->nullable();
            $t->unique(['snapshot_date', 'month', 'building'], 'books_forecasts_one');
        });

        // One line per nightly run, so a run that failed or was skipped is seen on the page.
        Schema::create('books_snapshot_runs', function (Blueprint $t) {
            $t->id();
            $t->date('snapshot_date')->unique();
            $t->dateTime('started_at');
            $t->dateTime('finished_at')->nullable();
            $t->unsignedInteger('rows')->default(0);                // snapshot rows written
            $t->unsignedSmallInteger('groups')->default(0);         // building and room type groups
            $t->unsignedSmallInteger('forecasts')->default(0);
            $t->unsignedInteger('failed')->default(0);              // bookings or groups skipped
            $t->text('note')->nullable();                           // what was skipped, in words
        });

        Schema::create('unit_launches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('listing_id')->nullable()->unique();   // empty until the listing exists
            $t->string('building', 60);
            $t->string('unit', 60);
            $t->string('room_type', 100)->default('');
            $t->string('status', 10)->default('open');              // open, or dismissed (not a new unit)
            $t->string('origin', 8)->default('staff');              // staff (typed in) or auto (opened by the nightly job for a new listing)
            $t->date('signed_on')->nullable();                      // typed by a person; held nowhere else
            $t->date('live_on')->nullable();                        // typed by a person; a draft starts with the listing's created date
            $t->dateTime('confirmed_at')->nullable();               // a person has checked the dates
            $t->unsignedBigInteger('confirmed_by')->nullable();
            // Worked out from the bookings by the daily count.
            $t->date('first_booked_on')->nullable();                // the day the first booking came in
            $t->date('first_stay_on')->nullable();                  // its first night
            $t->date('reached_60_on')->nullable();                  // last night of the first 28 nights with 17 or more sold
            $t->decimal('weeks_to_60', 5, 1)->nullable();           // from live_on to the end of those 28 nights
            $t->boolean('by_long_stay')->default(false);            // got there only because of a stay of 21 nights or more
            $t->dateTime('counted_at')->nullable();
            $t->text('note')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->index(['building', 'unit'], 'unit_launches_name');
        });
    }

    public function down()
    {
        Schema::dropIfExists('unit_launches');
        Schema::dropIfExists('books_snapshot_runs');
        Schema::dropIfExists('books_forecasts');
        Schema::dropIfExists('books_snapshots');
    }
};
