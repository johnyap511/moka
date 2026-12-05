<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Bookings whose amounts were checked and keyed by hand and must not be re-priced by the daily EZEE job
// (Sam, 5 Dec 2026). One row per booking. reason is TEXT so a long note can never overflow the column.
// The table starts with the twenty-four November 2026 Airbnb bookings Finance keyed on 1 and 2 Dec 2026:
// twelve of them were still inside the job's 14 days and would have been put back at the next 06:00 run.
// A row is added only where that booking exists here as a November 2026 Airbnb booking, so a copy of the
// system with other data gets an empty table.
return new class extends Migration
{
    private const NOV_2026_AIRBNB = [
        70205, 70467, 70741, 71561, 71886, 71924, 71979, 71988, 71990, 71994, 72007, 72168,
        72483, 72582, 72629, 72651, 72670, 72886, 72889, 72893, 72900, 73029, 73059, 73066,
    ];

    public function up(): void
    {
        if (! Schema::hasTable('booking_price_holds')) {
            Schema::create('booking_price_holds', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id')->unique();
                $table->text('reason')->nullable();
                $table->unsignedBigInteger('held_by')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->timestamps();
            });
        }

        $ids = DB::table('bookings')->whereIn('id', self::NOV_2026_AIRBNB)->where('source', 'Airbnb')
            ->where('check_in', '>=', '2026-11-01')->where('check_in', '<', '2026-12-01')->pluck('id');

        foreach ($ids as $id) {
            if (DB::table('booking_price_holds')->where('booking_id', $id)->exists()) {
                continue;
            }
            DB::table('booking_price_holds')->insert([
                'booking_id' => $id,
                'reason'     => 'Sam, 5 Dec 2026: the figures Finance keyed on 1-2 Dec 2026 stand as keyed.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_price_holds');
    }
};
