<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;

/**
 * A key whose request is still running.
 *
 * @extends Factory<IdempotencyKeyModel>
 */
final class IdempotencyKeyFactory extends Factory
{
    protected $model = IdempotencyKeyModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scope' => hash('sha256', Str::random(32)),
            'key' => (string) Str::uuid(),
            'fingerprint' => hash('sha256', Str::random(32)),
            'locked_at' => now(),
            'expires_at' => now()->addDay(),
        ];
    }
}
