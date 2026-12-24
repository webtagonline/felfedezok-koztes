<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A rendelés visszatérítései egyenként (összeg és nap): a bevétel így a visszatérítés napján csökken,
 * ahogy a WooCommerce-statisztikában. A korábban átvett rendeléseknél a szinkron pótolja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_orders', function (Blueprint $table) {
            $table->json('refunds')->nullable()->after('total_refunded');
        });
    }

    public function down(): void
    {
        Schema::table('shop_orders', function (Blueprint $table) {
            $table->dropColumn('refunds');
        });
    }
};
