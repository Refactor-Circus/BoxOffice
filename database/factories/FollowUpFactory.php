<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RefactorCircus\BoxOffice\Domains\FollowUp\Enums\FollowUpState;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;

/**
 * A follow-up waiting to be delivered.
 *
 * @extends Factory<FollowUpModel>
 */
final class FollowUpFactory extends Factory
{
    protected $model = FollowUpModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => PaymentFactory::new(),
            'name' => 'receipt-'.fake()->unique()->numberBetween(1, 1_000_000),
            'state' => FollowUpState::Pending,
        ];
    }
}
