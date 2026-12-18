<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * @extends Factory<PaymentLineModel>
 */
final class PaymentLineFactory extends Factory
{
    protected $model = PaymentLineModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => PaymentFactory::new(),
            'payable_key' => 'INV-'.fake()->unique()->numerify('######'),
            'description' => fake()->sentence(3),
            'quantity' => 1,
            'amount_minor' => fake()->numberBetween(100, 10_000),
            'currency' => fn (array $attributes): string => self::payment($attributes)->currency,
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
