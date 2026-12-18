<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\BoxOffice\Support\Tables;

/**
 * Payments and what hangs off them: their lines, the claims that stop a
 * payable being paid twice, captures, refunds and disputes. Every amount is
 * an unsigned integer of minor units beside its currency.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return Tables::connection();
    }

    public function up(): void
    {
        Schema::create(Tables::name('payments'), function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('merchant_reference', 64)->unique();
            $table->string('request_key', 64)->nullable()->unique();
            $table->string('payer_type');
            $table->string('payer_id');
            $table->string('actor_type')->nullable();
            $table->string('actor_id')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained(Tables::name('customers'))->restrictOnDelete();
            $table->string('payable_type', 64);
            $table->string('claim_scope', 64);
            $table->string('gateway', 64);
            $table->string('merchant_account')->default('');
            $table->string('environment', 16);
            $table->foreignId('method_id')->nullable()->constrained(Tables::name('methods'))->nullOnDelete();
            $table->string('method_type', 64)->nullable();
            $table->json('method_summary')->nullable();
            $table->string('capture_method', 16);
            $table->string('setup_future_usage', 16);
            $table->string('initiator', 16);
            $table->string('stored_credential_usage', 16);
            $table->string('agreement', 32)->nullable();
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('amount_capturable_minor')->default(0);
            $table->unsignedBigInteger('amount_captured_minor')->default(0);
            $table->unsignedBigInteger('amount_refunded_minor')->default(0);
            $table->unsignedBigInteger('amount_disputed_minor')->default(0);
            $table->string('status', 32)->index();
            $table->string('reference')->nullable()->index();
            $table->string('failure_code', 64)->nullable();
            $table->string('failure_message')->nullable();
            $table->text('next_action')->nullable();
            $table->text('encrypted_context')->nullable();
            $table->timestamp('succeeded_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['payer_type', 'payer_id', 'created_at']);
            $table->index(['gateway', 'merchant_account', 'environment']);
        });

        Schema::create(Tables::name('payment_lines'), function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained(Tables::name('payments'))->cascadeOnDelete();
            $table->string('payable_key', 128)->index();
            $table->string('description')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create(Tables::name('claims'), function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained(Tables::name('payments'))->restrictOnDelete();
            $table->string('payable_type', 64);
            $table->string('claim_scope', 64);
            $table->string('payable_key', 128);
            $table->timestamps();

            $table->unique(['payable_type', 'claim_scope', 'payable_key']);
        });

        Schema::create(Tables::name('captures'), function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('request_key', 64)->nullable()->unique();
            $table->string('origin', 16);
            $table->foreignId('payment_id')->constrained(Tables::name('payments'))->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->boolean('final')->default(false);
            $table->string('status', 16);
            $table->string('reference')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->string('actor_type')->nullable();
            $table->string('actor_id')->nullable();
            // Reserved for settlement reconciliation; v0.1 never writes it.
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['payment_id', 'status']);
            $table->unique(['payment_id', 'reference']);
        });

        Schema::create(Tables::name('refunds'), function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('request_key', 64)->nullable()->unique();
            $table->string('origin', 16);
            $table->foreignId('payment_id')->constrained(Tables::name('payments'))->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reason', 32)->nullable();
            $table->string('status', 16);
            $table->string('reference')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->string('actor_type')->nullable();
            $table->string('actor_id')->nullable();
            $table->json('metadata')->nullable();
            // Reserved for settlement reconciliation; v0.1 never writes it.
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['payment_id', 'status']);
            $table->unique(['payment_id', 'reference']);
        });

        Schema::create(Tables::name('disputes'), function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->foreignId('payment_id')->constrained(Tables::name('payments'))->restrictOnDelete();
            $table->string('gateway_reference');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reason')->nullable();
            $table->string('status', 32)->index();
            $table->timestamp('evidence_due_by')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['payment_id', 'gateway_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('disputes'));
        Schema::dropIfExists(Tables::name('refunds'));
        Schema::dropIfExists(Tables::name('captures'));
        Schema::dropIfExists(Tables::name('claims'));
        Schema::dropIfExists(Tables::name('payment_lines'));
        Schema::dropIfExists(Tables::name('payments'));
    }
};
