<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\BoxOffice\Support\Tables;

/**
 * The webhook inbox: every verified gateway notification, de-duplicated by
 * the gateway's natural key, with its raw payload encrypted until pruned.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return Tables::connection();
    }

    public function up(): void
    {
        Schema::create(Tables::name('gateway_events'), function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('gateway', 64);
            $table->string('merchant_account')->default('');
            $table->string('environment', 16);
            $table->string('category', 16);
            $table->string('type', 100);
            $table->string('dedupe_key', 64);
            $table->string('reference')->nullable();
            $table->string('original_reference')->nullable();
            $table->string('merchant_reference', 64)->nullable()->index();
            $table->boolean('success')->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->char('currency', 3)->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->text('payload')->nullable();
            $table->string('status', 32);
            $table->string('error_code', 64)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'dedupe_key']);
            $table->index(['status', 'id']);
            $table->index(['reference', 'gateway']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('gateway_events'));
    }
};
