<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Sales > Estimates becomes Louiss's lead list (Sam, 4 Dec 2026): an outcome and a short note on each request.
// status keeps its meaning and gains three values: 1 = new, 2 = contacted (was "followed up"), 3 = meeting set,
// 4 = signed, 5 = not suitable. No existing row is changed: a row marked followed up simply reads "Contacted".
// note is TEXT so a long note can never overflow the column. source is for leads keyed by hand (next step);
// every request that came through the website form reads "website" by the column's default.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_estimates', function (Blueprint $table) {
            if (! Schema::hasColumn('property_estimates', 'note')) {
                $table->text('note')->nullable();
            }
            if (! Schema::hasColumn('property_estimates', 'outcome_at')) {
                $table->timestamp('outcome_at')->nullable();
            }
            if (! Schema::hasColumn('property_estimates', 'outcome_by')) {
                $table->unsignedBigInteger('outcome_by')->nullable();
            }
            if (! Schema::hasColumn('property_estimates', 'source')) {
                $table->string('source', 30)->default('website');
            }
        });
    }

    public function down(): void
    {
        Schema::table('property_estimates', function (Blueprint $table) {
            $table->dropColumn(['note', 'outcome_at', 'outcome_by', 'source']);
        });
    }
};
