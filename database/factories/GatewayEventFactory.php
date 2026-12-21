<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Support\PublicId;

/**
 * A pending payment notification from the Fake gateway.
 *
 * @extends Factory<GatewayEventModel>
 */
final class GatewayEventFactory extends Factory
{
    protected $model = GatewayEventModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'gateway' => 'fake',
            'merchant_account' => 'TestMerchant',
            'environment' => 'test',
            'category' => EventCategory::Payment,
            'type' => 'payment.authorised',
            'dedupe_key' => hash('sha256', Str::random(32)),
            'reference' => Str::upper(Str::random(16)),
            'merchant_reference' => PublicId::generate(PublicId::PAYMENT),
            'success' => true,
            'amount_minor' => fake()->numberBetween(100, 100_000),
            'currency' => 'USD',
            'occurred_at' => now(),
            'payload' => json_encode(['type' => 'payment.authorised'], JSON_THROW_ON_ERROR),
            'status' => EventStatus::Pending,
        ];
    }
}
