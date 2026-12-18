<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * A dispute that needs a response, in its payment's currency.
 *
 * @extends Factory<DisputeModel>
 */
final class DisputeFactory extends Factory
{
    protected $model = DisputeModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => PaymentFactory::new(),
            'gateway_reference' => Str::upper(Str::random(16)),
            'amount_minor' => fake()->numberBetween(100, 1_000),
            'currency' => fn (array $attributes): string => self::payment($attributes)->currency,
            'reason' => 'fraudulent',
            'status' => DisputeStatus::NeedsResponse,
            'evidence_due_by' => now()->addDays(7),
            'opened_at' => now(),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function payment(array $attributes): PaymentModel
    {
        return PaymentModel::query()->whereKey($attributes['payment_id'])->firstOrFail();
    }
}
