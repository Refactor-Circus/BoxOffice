<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\RefundStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;

/**
 * A pending refund requested by BoxOffice, in its payment's currency.
 *
 * @extends Factory<RefundModel>
 */
final class RefundFactory extends Factory
{
    protected $model = RefundModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'origin' => Origin::Package,
            'payment_id' => PaymentFactory::new(),
            'amount_minor' => fake()->numberBetween(100, 1_000),
            'currency' => fn (array $attributes): string => self::payment($attributes)->currency,
            'reason' => 'requested_by_customer',
            'status' => RefundStatus::Pending,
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
