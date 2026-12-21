<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * @extends Factory<ClaimModel>
 */
final class ClaimFactory extends Factory
{
    protected $model = ClaimModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => PaymentFactory::new(),
            'payable_type' => fn (array $attributes): string => self::payment($attributes)->payable_type,
            'claim_scope' => fn (array $attributes): string => self::payment($attributes)->claim_scope,
            'payable_key' => 'INV-'.fake()->unique()->numerify('######'),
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
