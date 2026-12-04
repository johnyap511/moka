<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Newsletter sign-ups: keep the address a sign-up came from, and a spam mark.
 *
 * 2 to 4 Dec 2026: a bot on 2.26.150.x posted the footer box 493 times; 115 strangers' addresses were
 * saved. The web log shows no sign-up post from any other network in that time, so every row of those
 * days that has no address recorded is marked spam. Nothing is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribe', function (Blueprint $t) {
            if (!Schema::hasColumn('subscribe', 'ip')) {
                $t->string('ip', 45)->nullable();
            }
            if (!Schema::hasColumn('subscribe', 'spam')) {
                $t->boolean('spam')->default(false)->index();
            }
            if (!Schema::hasColumn('subscribe', 'spam_reason')) {
                $t->string('spam_reason', 120)->nullable();
            }
        });
        DB::table('subscribe')->whereNull('ip')->whereBetween('created_at', ['2026-12-02 00:00:00', '2026-12-04 23:59:59'])
            ->update(['spam' => true, 'spam_reason' => 'Bot run of 2 to 4 Dec 2026 from 2.26.150.x']);
    }

    public function down(): void
    {
        Schema::table('subscribe', function (Blueprint $t) {
            $t->dropColumn(['ip', 'spam', 'spam_reason']);
        });
    }
};
