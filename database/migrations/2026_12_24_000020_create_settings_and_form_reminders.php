<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Az irodában szerkeszthető beállítások (pl. az adatlap-emlékeztető levél szövege),
 * és a jelentkezésen az utolsó adatlap-emlékeztető időpontja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        Schema::table('registrations', function (Blueprint $table) {
            $table->dateTime('form_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropColumn('form_reminded_at');
        });

        Schema::dropIfExists('settings');
    }
};
