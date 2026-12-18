<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\BoxOffice\Support\Tables;

/**
 * Idempotency keys: one row per (actor + route, key), holding the request
 * fingerprint while it runs and its response (body encrypted) once done.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return Tables::connection();
    }

    public function up(): void
    {
        Schema::create(Tables::name('idempotency_keys'), function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 64);
            $table->string('key');
            $table->string('fingerprint', 64);
            $table->timestamp('locked_at')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_headers')->nullable();
            $table->text('response_body')->nullable();
            $table->string('resource_type', 64)->nullable();
            $table->string('resource_id')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(['scope', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('idempotency_keys'));
    }
};
