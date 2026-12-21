<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\BoxOffice\Support\Tables;

/**
 * Follow-ups (side effects run once a payment is secured, under a lease)
 * and the append-only audit of operator recoveries.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return Tables::connection();
    }

    public function up(): void
    {
        Schema::create(Tables::name('follow_ups'), function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained(Tables::name('payments'))->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('state', 16);
            $table->unsignedInteger('attempts')->default(0);
            $table->string('attempt_id', 40)->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->string('receipt')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->unsignedInteger('status_attempts')->default(0);
            $table->timestamp('status_next_at')->nullable();
            $table->string('reconciliation', 32)->nullable();
            $table->string('remote_delivery_state', 64)->nullable();
            $table->string('remote_processor_state', 64)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->json('issue_reported_at')->nullable();
            $table->timestamps();

            $table->unique(['payment_id', 'name']);
            $table->index(['state', 'id']);
        });

        Schema::create(Tables::name('recoveries'), function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained(Tables::name('payments'))->restrictOnDelete();
            $table->string('subject_type', 64);
            $table->string('subject_id');
            $table->string('operation', 64);
            $table->string('actor');
            $table->text('evidence');
            $table->json('previous_state');
            $table->json('gateway_view')->nullable();
            $table->string('outcome', 64);
            $table->json('keys')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('recoveries'));
        Schema::dropIfExists(Tables::name('follow_ups'));
    }
};
