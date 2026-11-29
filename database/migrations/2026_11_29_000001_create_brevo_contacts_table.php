<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What Homemoka has passed to Brevo (Sam, 29 Nov 2026). One row per guest email: a fingerprint of
 * the details last passed, so the nightly job only sends what is new or changed. A new table;
 * nothing existing is touched.
 */
return new class extends Migration {
    public function up()
    {
        Schema::create('brevo_contacts', function (Blueprint $t) {
            $t->id();
            $t->string('email', 191)->unique();
            $t->char('hash', 40);
            $t->dateTime('synced_at')->nullable();
            $t->dateTime('blocked_at')->nullable();      // unsubscribed in Brevo, or stopped in Homemoka
            $t->string('note', 60)->nullable();
            $t->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('brevo_contacts');
    }
};
