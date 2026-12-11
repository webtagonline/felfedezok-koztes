<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A Billingóból naponta beolvasott számlák: ezek összege a havi bevétel. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billingo_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('book', 20)->default('tura')->index();
            $table->unsignedBigInteger('billingo_id');
            $table->string('invoice_number')->nullable()->index();
            $table->string('type', 30)->index();
            $table->date('invoice_date')->nullable()->index();
            $table->date('fulfillment_date')->nullable();
            $table->decimal('gross_total', 14, 2)->default(0);
            $table->string('currency', 3)->default('HUF');
            $table->decimal('conversion_rate', 12, 4)->default(1);
            $table->integer('gross_total_huf')->default(0);
            $table->string('partner_name')->nullable();
            $table->string('partner_email')->nullable()->index();
            $table->string('payment_status', 30)->nullable();
            $table->boolean('cancelled')->default(false);
            $table->timestamps();
            $table->unique(['book', 'billingo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billingo_invoices');
    }
};
