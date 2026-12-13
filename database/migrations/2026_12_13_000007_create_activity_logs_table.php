<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Napló: ki mit csinált (felhasználó), mit küldött a webshop, mit futtatott a rendszer. 180 napig őrzött. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at')->useCurrent()->index();
            // felhasznalo | webshop | rendszer
            $table->string('log', 20)->index();
            // created, updated, deleted, login, logout, login_failed, received, sync …
            $table->string('event', 40)->index();
            $table->foreignId('causer_id')->nullable()->constrained('users')->nullOnDelete();
            // A szereplő neve a bejegyzés pillanatában (törölt felhasználónál is olvasható marad).
            $table->string('causer_name')->nullable()->index();
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->string('description', 500);
            $table->json('properties')->nullable();
            $table->string('source_site', 40)->nullable()->index();
            // Webshopból jött tétel: „felfedezok.hu:order:9001”; a változatlan újraküldés így felismerhető.
            $table->string('external_ref', 120)->nullable()->index();
            $table->string('checksum', 40)->nullable();
            $table->string('ip', 45)->nullable();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
