<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\BoxOffice\Support\Tables;

/**
 * Stored payment methods (gateway tokens, encrypted), the setups that save
 * them, and the append-only stored-credential consent ledger.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return Tables::connection();
    }

    public function up(): void
    {
        Schema::create(Tables::name('methods'), function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->foreignId('customer_id')->constrained(Tables::name('customers'))->restrictOnDelete();
            $table->string('payer_type');
            $table->string('payer_id');
            $table->string('gateway', 64);
            $table->string('merchant_account')->default('');
            $table->string('environment', 16);
            $table->string('type', 64);
            $table->string('brand', 32)->nullable();
            $table->string('last4', 4)->nullable();
            $table->unsignedTinyInteger('exp_month')->nullable();
            $table->unsignedSmallInteger('exp_year')->nullable();
            $table->string('funding', 32)->nullable();
            $table->char('issuer_country', 2)->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_type', 32)->nullable();
            $table->string('fingerprint')->nullable()->index();
            $table->boolean('network_token')->default(false);
            $table->string('agreement', 32)->nullable();
            $table->text('token');
            $table->string('token_hash', 64);
            $table->text('network_transaction_reference')->nullable();
            $table->text('billing_address')->nullable();
            $table->string('label')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['customer_id', 'token_hash']);
            $table->index(['payer_type', 'payer_id', 'type']);
        });

        Schema::create(Tables::name('method_setups'), function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('request_key', 64)->nullable()->unique();
            $table->foreignId('customer_id')->constrained(Tables::name('customers'))->restrictOnDelete();
            $table->string('payer_type');
            $table->string('payer_id');
            $table->string('gateway', 64);
            $table->string('merchant_account')->default('');
            $table->string('environment', 16);
            $table->string('type', 64);
            $table->string('status', 32)->index();
            $table->string('reference')->nullable()->index();
            $table->text('next_action')->nullable();
            // Encrypted: consent notice, IP address, user agent, agreement,
            // label and billing address, kept until the method is saved.
            $table->text('encrypted_context')->nullable();
            $table->foreignId('method_id')->nullable()->constrained(Tables::name('methods'))->nullOnDelete();
            $table->string('failure_code', 64)->nullable();
            $table->timestamps();
        });

        Schema::create(Tables::name('consents'), function (Blueprint $table): void {
            $table->id();
            $table->string('payer_type');
            $table->string('payer_id');
            // The payments table is created by a later migration, so this is
            // a plain indexed column rather than a foreign key.
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->foreignId('method_setup_id')->nullable()->constrained(Tables::name('method_setups'))->restrictOnDelete();
            $table->string('agreement', 32);
            $table->boolean('granted');
            $table->string('notice_version', 64)->nullable();
            $table->text('notice_text')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('source', 32);
            $table->string('token_hash', 64)->nullable()->index();
            $table->string('reference')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['payer_type', 'payer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('consents'));
        Schema::dropIfExists(Tables::name('method_setups'));
        Schema::dropIfExists(Tables::name('methods'));
    }
};
