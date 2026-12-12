<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Amit eddig csak a táblázatokban vezettek: hajópark és hajókiosztás, részvételi napok,
 * transzfer, szállás, logisztika, egészségügyi elbírálás, szállásfoglalások, devizás befizetés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boats', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('model')->nullable();
            $table->string('seats', 10)->default('egyes');
            $table->decimal('length_m', 4, 2)->nullable();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('participants', function (Blueprint $table) {
            $table->foreignId('assigned_boat_id')->nullable()->after('own_boat')->constrained('boats')->nullOnDelete();
            $table->unsignedTinyInteger('days_attending')->nullable()->after('assigned_boat_id');
            $table->boolean('transfer_requested')->default(false)->after('days_attending');
            $table->string('transfer_from')->nullable()->after('transfer_requested');
            $table->unsignedInteger('transfer_fee')->nullable()->after('transfer_from');
            $table->string('transfer_pay_mode', 20)->nullable()->after('transfer_fee');
            $table->boolean('transfer_paid')->default(false)->after('transfer_pay_mode');
            $table->string('room')->nullable()->after('transfer_paid');
            $table->unsignedInteger('accommodation_fee')->nullable()->after('room');
            $table->string('accommodation_pay_mode', 20)->nullable()->after('accommodation_fee');
            $table->boolean('accommodation_paid')->default(false)->after('accommodation_pay_mode');
            $table->text('logistics_note')->nullable()->after('accommodation_paid');
            $table->string('health_review', 20)->nullable()->after('health_note');
            $table->text('health_review_note')->nullable()->after('health_review');
        });

        Schema::table('tours', function (Blueprint $table) {
            $table->unsignedInteger('transfer_price')->nullable()->after('meals');
            $table->string('transfer_drivers')->nullable()->after('transfer_price');
            $table->unsignedInteger('accommodation_price')->nullable()->after('transfer_drivers');
            $table->string('accommodation_pay_mode', 20)->nullable()->after('accommodation_price');
        });

        Schema::create('tour_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tour_id')->constrained()->cascadeOnDelete();
            $table->string('place');
            $table->date('check_in')->nullable();
            $table->date('check_out')->nullable();
            $table->string('booking_ref')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('currency', 3)->default('HUF');
            $table->string('status', 20)->default('tervezett')->index();
            $table->string('handled_by')->nullable();
            $table->foreignId('ledger_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('currency', 3)->default('HUF')->after('amount');
            $table->decimal('original_amount', 12, 2)->nullable()->after('currency');
            $table->decimal('exchange_rate', 10, 4)->nullable()->after('original_amount');
            $table->text('note')->nullable()->after('invoice_url');
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['currency', 'original_amount', 'exchange_rate', 'note']));
        Schema::dropIfExists('tour_bookings');
        Schema::table('tours', fn (Blueprint $table) => $table->dropColumn(['transfer_price', 'transfer_drivers', 'accommodation_price', 'accommodation_pay_mode']));
        Schema::table('participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_boat_id');
            $table->dropColumn([
                'days_attending', 'transfer_requested', 'transfer_from', 'transfer_fee', 'transfer_pay_mode', 'transfer_paid',
                'room', 'accommodation_fee', 'accommodation_pay_mode', 'accommodation_paid', 'logistics_note',
                'health_review', 'health_review_note',
            ]);
        });
        Schema::dropIfExists('boats');
    }
};
