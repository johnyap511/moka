<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rental tracker, stage 1 (Sam, 4 Dec 2026): the long-term tenant masterlist that Finance
// kept in an Excel workbook moves into Homemoka. A tenancy is its own record; it reads
// units and bookings and never changes them. A payment is never deleted: a wrong one is
// voided and stays on file. Free-text columns are TEXT so a long note cannot overflow.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_tenancies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('listing_id')->nullable();   // blank when the unit has no listing here yet
            $table->string('unit_label', 160);                      // the unit as staff call it, always kept
            $table->string('tenant_name', 160);
            $table->string('tenant_phone', 40)->nullable();
            $table->string('tenant_email', 160)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('monthly_rent', 10, 2);
            $table->unsignedTinyInteger('due_day');                 // day of the month, 1 to 31
            $table->decimal('deposit', 10, 2)->nullable();
            $table->string('agent', 160)->nullable();
            $table->string('take_note', 60)->nullable();            // the workbook's "Take Note" label
            $table->string('ezee_res', 40)->nullable();             // optional link to the eZee reservation
            $table->string('ezee_folio', 40)->nullable();
            $table->text('remarks')->nullable();
            $table->date('closed_on')->nullable();                  // the tenant has left; no rent is due after this day
            $table->text('closed_reason')->nullable();
            $table->string('origin', 20)->default('keyed');         // keyed | excel
            $table->string('origin_ref', 80)->nullable();           // the workbook row it was loaded from
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index('listing_id');
            $table->index('end_date');
            $table->index('tenant_name');
        });

        Schema::create('rental_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenancy_id');
            $table->date('period');                                 // first day of the month the rent is for
            $table->date('paid_on');
            $table->decimal('amount', 10, 2);
            $table->string('method', 40)->nullable();
            $table->string('reference', 120)->nullable();
            $table->text('note')->nullable();
            $table->string('origin', 20)->default('keyed');         // keyed | excel (amount taken as the monthly rent)
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->text('void_reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['tenancy_id', 'period']);
            $table->index('paid_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_payments');
        Schema::dropIfExists('rental_tenancies');
    }
};
