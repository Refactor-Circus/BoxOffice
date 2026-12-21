<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\BoxOffice\Support\Tables;

/**
 * The payers' gateway customers: how each payer is known in each gateway
 * scope (gateway, merchant account, environment).
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return Tables::connection();
    }

    public function up(): void
    {
        Schema::create(Tables::name('customers'), function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('payer_type');
            $table->string('payer_id');
            $table->string('gateway', 64);
            $table->string('merchant_account')->default('');
            $table->string('environment', 16);
            $table->string('reference');
            $table->timestamps();

            $table->unique(['payer_type', 'payer_id', 'gateway', 'merchant_account', 'environment'], Tables::name('customers').'_payer_scope_unique');
            $table->unique(['gateway', 'merchant_account', 'environment', 'reference'], Tables::name('customers').'_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('customers'));
    }
};
