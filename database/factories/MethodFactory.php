<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Method\Enums\MethodType;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;

/**
 * A stored card in the Fake gateway, its payer and scope those of its
 * customer.
 *
 * @extends Factory<MethodModel>
 */
final class MethodFactory extends Factory
{
    protected $model = MethodModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => CustomerFactory::new(),
            'payer_type' => fn (array $attributes): string => self::customer($attributes)->payer_type,
            'payer_id' => fn (array $attributes): string => self::customer($attributes)->payer_id,
            'gateway' => fn (array $attributes): string => self::customer($attributes)->gateway,
            'merchant_account' => fn (array $attributes): string => self::customer($attributes)->merchant_account,
            'environment' => fn (array $attributes): string => self::customer($attributes)->environment,
            'type' => MethodType::Card->value,
            'brand' => 'visa',
            'last4' => (string) fake()->numberBetween(1000, 9999),
            'exp_month' => fake()->numberBetween(1, 12),
            'exp_year' => (int) now()->addYears(3)->format('Y'),
            'funding' => 'credit',
            'issuer_country' => 'US',
            'fingerprint' => Str::random(16),
            'network_token' => false,
            'agreement' => Agreement::CardOnFile,
            'token' => 'tok_'.Str::random(24),
            'token_hash' => fn (array $attributes): string => app(BlindIndex::class)->hash((string) $attributes['token']),
        ];
    }

    /**
     * Records of this payer, through a customer of theirs.
     */
    public function forPayer(Model $payer): self
    {
        return $this->state(['customer_id' => CustomerFactory::new()->forPayer($payer)]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function customer(array $attributes): CustomerModel
    {
        return CustomerModel::query()->whereKey($attributes['customer_id'])->firstOrFail();
    }
}
