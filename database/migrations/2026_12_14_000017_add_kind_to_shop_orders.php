<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A „Webshop-rendelések” mostantól minden rendelést mutat (a túrásokat is), hogy a friss rendelések
     * egy helyen látsszanak. kind: tura (csak túra) · shop (csak termék) · vegyes; shop_total: a nem túrás tételek összege.
     */
    public function up(): void
    {
        Schema::table('shop_orders', function (Blueprint $table) {
            $table->string('kind', 10)->default('shop')->index()->after('status');
            $table->decimal('shop_total', 12, 2)->nullable()->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('shop_orders', function (Blueprint $table) {
            $table->dropColumn(['kind', 'shop_total']);
        });
    }
};
