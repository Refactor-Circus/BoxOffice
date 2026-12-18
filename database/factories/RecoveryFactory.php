<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;

/**
 * A previewed recovery of a payment.
 *
 * @extends Factory<RecoveryModel>
 */
final class RecoveryFactory extends Factory
{
    protected $model = RecoveryModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => PaymentFactory::new(),
            'subject_type' => 'payment',
            'subject_id' => fn (array $attributes): string => self::payment($attributes)->public_id,
            'operation' => 'recover',
            'actor' => 'operator',
            'evidence' => 'Checked the payment in the gateway dashboard.',
            'previous_state' => ['status' => 'unknown'],
            'outcome' => 'previewed',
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
