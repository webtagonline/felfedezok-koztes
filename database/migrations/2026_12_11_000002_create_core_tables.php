<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A köztes rendszer törzsadatai: helyszínek, túracsaládok, túrák, túravezetők,
 * személyek, jelentkezések, befizetések, résztvevők.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('country', 60)->default('Magyarország');
            $table->string('water_type', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('tour_families', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('woo_group_product_id')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('tours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tour_family_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('woo_product_id')->nullable()->unique();
            $table->string('source_site', 40)->default('felfedezok.hu');
            $table->string('code', 60)->nullable()->index();
            $table->string('name');
            $table->string('type', 20)->default('tura');
            $table->boolean('is_sea')->default(false);
            $table->string('level_min', 20)->nullable();
            $table->string('level_max', 20)->nullable();
            $table->unsignedTinyInteger('difficulty')->nullable();
            $table->date('start_date')->nullable()->index();
            $table->date('end_date')->nullable();
            $table->date('registration_deadline')->nullable();
            $table->unsignedSmallInteger('capacity_min')->nullable();
            $table->unsignedSmallInteger('capacity_max')->nullable();
            $table->unsignedSmallInteger('threshold_low')->nullable();
            $table->unsignedSmallInteger('threshold_high')->nullable();
            $table->unsignedInteger('price_full')->nullable();
            $table->unsignedInteger('deposit_amount')->nullable();
            $table->date('installment_deadline')->nullable();
            $table->string('status', 20)->default('meghirdetett')->index();
            $table->string('meeting_point')->nullable();
            $table->time('meeting_time')->nullable();
            $table->text('accommodation')->nullable();
            $table->text('meals')->nullable();
            $table->string('photo_folder_url')->nullable();
            $table->string('group_link_url')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('guides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->unsignedInteger('daily_fee')->nullable();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('guide_tour', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tour_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guide_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('vezeto');
            $table->unsignedTinyInteger('position')->default(1);
            $table->timestamps();
            $table->unique(['tour_id', 'guide_id']);
        });

        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('last_name')->nullable();
            $table->string('first_name')->nullable();
            $table->string('phone', 40)->nullable();
            $table->unsignedBigInteger('wp_user_id')->nullable()->index();
            $table->string('source_site', 40)->default('felfedezok.hu');
            $table->string('level', 20)->nullable();
            $table->date('level_updated_at')->nullable();
            $table->boolean('newsletter')->default(false);
            $table->text('internal_note')->nullable();
            $table->timestamps();
        });

        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tour_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('headcount')->default(1);
            $table->string('status', 20)->default('eloleg')->index();
            $table->unsignedInteger('discount_total')->default(0);
            $table->date('payment_deadline')->nullable();
            $table->boolean('is_gift')->default(false);
            $table->string('gift_recipient_email')->nullable();
            $table->string('source_channel')->nullable();
            $table->text('customer_note')->nullable();
            $table->text('internal_note')->nullable();
            $table->date('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->unique(['person_id', 'tour_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('woo_order_id')->nullable()->index();
            $table->unsignedBigInteger('woo_item_id')->nullable()->unique();
            $table->string('source_site', 40)->default('felfedezok.hu');
            $table->string('type', 20)->default('teljes');
            $table->string('gateway', 20)->default('barion');
            $table->integer('amount');
            $table->dateTime('paid_at')->nullable()->index();
            $table->string('invoice_number')->nullable();
            $table->string('invoice_url')->nullable();
            $table->timestamps();
        });

        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->unsignedBigInteger('legacy_rendeles_id')->nullable()->unique();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('age_group', 10)->nullable();
            $table->string('weight_band', 10)->nullable();
            $table->unsignedSmallInteger('height_cm')->nullable();
            $table->string('boat', 20)->nullable();
            $table->boolean('can_swim')->nullable();
            $table->boolean('kayaked_before')->nullable();
            $table->string('experience', 20)->nullable();
            $table->string('emergency_name')->nullable();
            $table->string('emergency_phone', 40)->nullable();
            $table->text('health_note')->nullable();
            $table->boolean('medical_consent')->default(false);
            $table->json('declarations')->nullable();
            $table->string('referral')->nullable();
            $table->string('role', 20)->default('kajakos');
            $table->boolean('own_boat')->default(false);
            $table->boolean('form_completed')->default(false);
            $table->boolean('attended')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participants');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('registrations');
        Schema::dropIfExists('people');
        Schema::dropIfExists('guide_tour');
        Schema::dropIfExists('guides');
        Schema::dropIfExists('tours');
        Schema::dropIfExists('tour_families');
        Schema::dropIfExists('locations');
    }
};
