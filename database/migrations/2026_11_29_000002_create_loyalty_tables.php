<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guest loyalty card, test version (Sam, 29 Nov 2026): 5 direct nights, then 1 free night
 * that MOKA pays for. New tables only. Nothing here changes a booking, an eZee record or a
 * guest profile: a card belongs to a mobile number and only reads the stays.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('loyalty_cards', function (Blueprint $t) {
            $t->id();
            $t->string('token', 40)->unique();             // the private link: /card/{token}
            $t->string('phone_e164', 20)->unique();        // one card per mobile number, as Guests::e164 writes it
            $t->string('first_name', 80);                  // the only name the guest page shows
            $t->string('full_name', 160)->default('');     // for staff, to check a stay belongs to this guest
            $t->string('status', 12)->default('active');   // active, closed
            $t->date('count_from');                        // stays that checked out after this day may count
            $t->dateTime('joined_at');                     // nights before this are the head start (at most 4 stamps)
            $t->string('origin', 12)->default('staff');    // test (drawn for the test group) or staff (made by hand)
            $t->unsignedBigInteger('created_by')->nullable();
            $t->dateTime('message_copied_at')->nullable(); // first time staff copied the WhatsApp message
            $t->dateTime('opened_at')->nullable();         // first time the guest opened the link
            $t->unsignedInteger('opens')->default(0);
            $t->dateTime('counted_at')->nullable();        // last time the stamps were counted
            $t->dateTime('closed_at')->nullable();
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->string('closed_reason', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('loyalty_stamps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('card_id');
            $t->unsignedBigInteger('ezee_booking_id')->unique();   // one stay sits on one card only
            $t->unsignedBigInteger('booking_id')->nullable();
            $t->string('res', 60)->default('');
            $t->string('unit', 120)->default('');
            $t->date('check_in');
            $t->date('check_out');
            $t->unsignedSmallInteger('nights');                    // nights of the stay
            $t->unsignedSmallInteger('counted')->default(0);       // of those, how many became stamps
            $t->decimal('rate', 10, 2)->default(0);                // room rate a night, before SST
            $t->string('how', 8)->default('auto');                 // auto (same mobile) or staff (added by RES)
            $t->unsignedBigInteger('added_by')->nullable();
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index('card_id');
        });

        Schema::create('loyalty_rewards', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('card_id')->unique();           // the test gives one free night per card
            $t->string('status', 12)->default('ready');            // ready, used, expired, cancelled
            $t->dateTime('earned_at');
            $t->date('use_by');
            $t->decimal('value_cap', 10, 2);                       // average room rate of the five stamped nights
            // Filled when the free night is used.
            $t->unsignedBigInteger('ezee_booking_id')->nullable()->unique();
            $t->unsignedBigInteger('booking_id')->nullable();
            $t->string('res', 60)->nullable();
            $t->string('unit', 120)->nullable();
            $t->date('night')->nullable();                         // the free night
            $t->decimal('night_rate', 10, 2)->nullable();          // room rate of that night, before SST
            $t->decimal('moka_pays', 10, 2)->nullable();           // the smaller of night_rate and value_cap
            $t->unsignedBigInteger('used_by')->nullable();
            $t->dateTime('used_at')->nullable();
            $t->string('override_reason', 255)->nullable();        // set when a manager confirmed a stay whose mobile differs
            $t->unsignedBigInteger('finance_by')->nullable();      // Finance has recorded the cost
            $t->dateTime('finance_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'night']);
        });

        // The test: everyone who was eligible on the day of the draw, and which side they fell on.
        Schema::create('loyalty_test_group', function (Blueprint $t) {
            $t->id();
            $t->string('phone_e164', 20)->unique();
            $t->string('first_name', 80)->default('');
            $t->unsignedSmallInteger('nights');                    // direct daily nights in the 12 months before the draw
            $t->unsignedSmallInteger('visits');
            $t->date('last_stay')->nullable();
            $t->string('side', 8);                                 // invite or compare
            $t->unsignedBigInteger('card_id')->nullable();
            $t->dateTime('drawn_at');
            $t->unsignedBigInteger('drawn_by')->nullable();
            $t->timestamps();
            $t->index('side');
        });

        Schema::create('loyalty_log', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('card_id')->nullable();
            $t->string('action', 40);
            $t->text('detail')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();         // null = the daily count
            $t->dateTime('created_at');
            $t->index('card_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('loyalty_log');
        Schema::dropIfExists('loyalty_test_group');
        Schema::dropIfExists('loyalty_rewards');
        Schema::dropIfExists('loyalty_stamps');
        Schema::dropIfExists('loyalty_cards');
    }
};
