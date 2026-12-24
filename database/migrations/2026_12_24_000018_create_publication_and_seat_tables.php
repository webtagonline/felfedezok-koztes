<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angol oldal és közös helykezelés:
 *  - tour_publications: melyik túra melyik társoldalon (explorerskayaking.com) melyik termék, és hol tart a fordítása;
 *  - seat_holds: a pénztárban zárolt helyek a fizetés idejére;
 *  - a befizetések webshop-azonosítói oldalanként egyediek (két webshop rendelési tételei ütközhetnek).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tour_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tour_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_site', 40);
            $table->unsignedBigInteger('source_product_id');
            $table->string('target_site', 40);
            $table->unsignedBigInteger('remote_product_id')->nullable();
            // sorban → dolgozik → kesz | hiba
            $table->string('status', 20)->default('sorban')->index();
            // Újrafordítás: a társoldalon már meglévő szöveg felülírása (külön megerősítés után).
            $table->boolean('force')->default(false);
            // A társoldali termék állapota (draft, publish …), ahogy a társoldal utoljára jelezte.
            $table->string('remote_status', 20)->nullable();
            $table->string('edit_url', 500)->nullable();
            $table->string('view_url', 500)->nullable();
            // A lefordított forrásszöveg lenyomata, és az utoljára átküldött dátum + képek lenyomata.
            $table->string('source_hash', 64)->nullable();
            $table->string('sync_hash', 64)->nullable();
            $table->string('seen_hash', 64)->nullable();
            $table->boolean('source_changed')->default(false);
            $table->boolean('needs_sync')->default(false);
            $table->json('warnings')->nullable();
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->integer('stock_pushed')->nullable();
            $table->string('requested_by')->nullable();
            $table->dateTime('requested_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('translated_at')->nullable();
            $table->timestamps();
            $table->unique(['source_site', 'source_product_id', 'target_site'], 'tour_publications_source_target_unique');
            $table->index(['target_site', 'remote_product_id']);
        });

        Schema::create('seat_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tour_id')->constrained()->cascadeOnDelete();
            $table->string('site', 40);
            $table->string('token', 64)->index();
            $table->string('session', 64)->nullable();
            $table->unsignedSmallInteger('seats');
            $table->unsignedBigInteger('woo_order_id')->nullable();
            $table->dateTime('expires_at')->index();
            $table->timestamps();
            $table->index(['site', 'session']);
        });

        Schema::table('tours', function (Blueprint $table) {
            // A fizetési változatok (azonosító, felirat, típus): a készletküldés ebből tudja, melyik változat foglal helyet.
            $table->json('woo_options')->nullable()->after('woo_categories');
            // A webshopba utoljára elküldött szabad helyszám (null = újra el kell küldeni).
            $table->integer('stock_pushed')->nullable()->after('woo_options');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['woo_item_id']);
            $table->dropUnique(['woo_refund_id']);
            $table->unique(['source_site', 'woo_item_id']);
            $table->unique(['source_site', 'woo_refund_id']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['source_site', 'woo_item_id']);
            $table->dropUnique(['source_site', 'woo_refund_id']);
            $table->unique('woo_item_id');
            $table->unique('woo_refund_id');
        });
        Schema::table('tours', fn (Blueprint $table) => $table->dropColumn(['woo_options', 'stock_pushed']));
        Schema::dropIfExists('seat_holds');
        Schema::dropIfExists('tour_publications');
    }
};
