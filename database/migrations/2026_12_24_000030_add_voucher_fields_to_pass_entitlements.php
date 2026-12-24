<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A webshopban generált kuponok (Smart Coupons: ajándékutalvány, bérletalkalom) a vevő „Bérletek és utalványok”
 * fülére kerülnek: honnan jött (oldal, rendelés), mi a neve, kinek küldték, és melyik rendelésben váltották be.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pass_entitlements', function (Blueprint $table) {
            $table->string('label')->nullable();
            $table->string('source_site', 60)->nullable();
            $table->unsignedBigInteger('woo_order_id')->nullable()->index();
            $table->string('recipient_email')->nullable();
            $table->unsignedBigInteger('used_order_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('pass_entitlements', function (Blueprint $table) {
            $table->dropIndex(['woo_order_id']);
            $table->dropIndex(['used_order_id']);
            $table->dropColumn(['label', 'source_site', 'woo_order_id', 'recipient_email', 'used_order_id']);
        });
    }
};
