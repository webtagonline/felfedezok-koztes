<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Összevonás után a megszűnt ügyfél e-mail-címe ide kerül: a webshop új rendelése is a megtartott ügyfélhez fut be.
        Schema::create('person_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('email')->unique();
            $table->timestamps();
        });

        // „Nem ugyanaz a személy”: ezek a párok nem jelennek meg többé a duplikált ügyfelek között.
        Schema::create('person_distinct_pairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('other_person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['person_id', 'other_person_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_distinct_pairs');
        Schema::dropIfExists('person_emails');
    }
};
