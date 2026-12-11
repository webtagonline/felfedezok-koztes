<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Napi munka: teendők, csapatépítők, pénzügyi tételek, árfolyamok, bérletek.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_events', function (Blueprint $table) {
            $table->id();
            $table->string('client_name');
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->date('event_date')->nullable()->index();
            $table->unsignedSmallInteger('headcount')->nullable();
            $table->string('location')->nullable();
            $table->string('status', 20)->default('ajanlatkeres');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->date('due_date')->nullable()->index();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('nyitott')->index();
            $table->nullableMorphs('taskable');
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->string('book', 20)->default('tura')->index();
            $table->string('direction', 10)->default('kiadas');
            $table->string('category', 30);
            $table->date('entry_date')->index();
            $table->integer('amount_huf');
            $table->string('currency', 3)->default('HUF');
            $table->decimal('original_amount', 12, 2)->nullable();
            $table->decimal('exchange_rate', 10, 4)->nullable();
            $table->foreignId('tour_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('team_event_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->date('rate_date');
            $table->string('currency', 3);
            $table->decimal('rate', 10, 4);
            $table->timestamps();
            $table->unique(['rate_date', 'currency']);
        });

        Schema::create('passes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('woo_order_id')->nullable()->index();
            $table->string('name');
            $table->unsignedSmallInteger('total_sessions')->default(0);
            $table->date('purchased_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pass_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pass_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('coupon_code')->nullable()->unique();
            $table->unsignedInteger('value_huf')->nullable();
            $table->string('status', 20)->default('szabad')->index();
            $table->foreignId('used_registration_id')->nullable()->constrained('registrations')->nullOnDelete();
            $table->dateTime('used_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->boolean('is_compensation')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pass_entitlements');
        Schema::dropIfExists('passes');
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('team_events');
    }
};
