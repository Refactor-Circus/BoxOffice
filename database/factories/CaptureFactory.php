<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Origin;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * A pending capture requested by BoxOffice, in its payment's currency.
 *
 * @extends Factory<CaptureModel>
 */
final class CaptureFactory extends Factory
{
    protected $model = CaptureModel::class;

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
            'final' => true,
            'status' => CaptureStatus::Pending,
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
