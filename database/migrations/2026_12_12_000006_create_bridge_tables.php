<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A webshopokból (felfedezok-hid bővítmény) érkező adatok táblái és a szinkron állapota. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            $table->string('woo_status', 20)->nullable()->after('woo_product_id');
            $table->string('woo_url')->nullable()->after('woo_status');
            $table->timestamp('woo_modified_at')->nullable()->after('woo_url');
            $table->json('woo_categories')->nullable()->after('woo_modified_at');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('woo_refund_id')->nullable()->unique()->after('woo_item_id');
            $table->string('woo_status', 20)->nullable()->after('woo_refund_id');
        });

        Schema::table('participants', function (Blueprint $table) {
            // Képzéseknél a tanúsítványhoz kért adatok (születési név, hely, idő, anyja neve, iskola); titkosítva.
            $table->text('training_data')->nullable()->after('declarations');
            $table->string('source_checksum', 40)->nullable()->after('legacy_rendeles_id');
        });

        Schema::create('shop_orders', function (Blueprint $table) {
            $table->id();
            $table->string('source_site', 40)->index();
            $table->unsignedBigInteger('woo_order_id');
            $table->string('number')->nullable();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('status', 20)->index();
            $table->string('currency', 3)->default('HUF');
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('total_refunded', 12, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->dateTime('ordered_at')->nullable()->index();
            $table->dateTime('paid_at')->nullable();
            $table->json('items')->nullable();
            $table->json('coupons')->nullable();
            $table->string('invoice_number')->nullable();
            $table->timestamps();
            $table->unique(['source_site', 'woo_order_id']);
        });

        Schema::create('newsletter_lists', function (Blueprint $table) {
            $table->id();
            $table->string('source_site', 40);
            $table->unsignedBigInteger('mailster_id');
            $table->string('name');
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('subscribers')->default(0);
            $table->timestamps();
            $table->unique(['source_site', 'mailster_id']);
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('source_site', 40);
            $table->unsignedBigInteger('mailster_id');
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('email')->index();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            // Mailster: 0 = megerősítésre vár, 1 = feliratkozott, 2 = leiratkozott, 3 = visszapattant, 4 = hiba
            $table->unsignedTinyInteger('status')->default(0)->index();
            $table->json('lists')->nullable();
            $table->dateTime('subscribed_at')->nullable();
            $table->dateTime('source_updated_at')->nullable();
            $table->timestamps();
            $table->unique(['source_site', 'mailster_id']);
        });

        Schema::create('newsletter_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('source_site', 40);
            $table->unsignedBigInteger('mailster_id');
            $table->string('title');
            $table->string('subject')->nullable();
            $table->string('status', 30)->index();
            $table->json('lists')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('finished_at')->nullable()->index();
            $table->unsignedInteger('sent')->nullable();
            $table->unsignedInteger('opens')->nullable();
            $table->unsignedInteger('clicks')->nullable();
            $table->unsignedInteger('unsubscribes')->nullable();
            $table->unsignedInteger('bounces')->nullable();
            $table->string('url')->nullable();
            $table->timestamps();
            $table->unique(['source_site', 'mailster_id']);
        });

        Schema::create('hid_events', function (Blueprint $table) {
            $table->id();
            $table->string('source_site', 40);
            $table->string('event', 40);
            $table->unsignedBigInteger('object_id');
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->dateTime('occurred_at')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
            $table->index(['source_site', 'event', 'object_id']);
        });

        Schema::create('hid_sync_states', function (Blueprint $table) {
            $table->id();
            $table->string('source_site', 40);
            $table->string('resource', 40);
            $table->string('cursor')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            $table->json('last_result')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['source_site', 'resource']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hid_sync_states');
        Schema::dropIfExists('hid_events');
        Schema::dropIfExists('newsletter_campaigns');
        Schema::dropIfExists('newsletter_subscribers');
        Schema::dropIfExists('newsletter_lists');
        Schema::dropIfExists('shop_orders');
        Schema::table('participants', fn (Blueprint $table) => $table->dropColumn(['training_data', 'source_checksum']));
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['woo_refund_id']);
            $table->dropColumn(['woo_refund_id', 'woo_status']);
        });
        Schema::table('tours', fn (Blueprint $table) => $table->dropColumn(['woo_status', 'woo_url', 'woo_modified_at', 'woo_categories']));
    }
};
