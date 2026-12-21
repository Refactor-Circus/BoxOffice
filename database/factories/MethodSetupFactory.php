<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Method\Enums\MethodType;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;

/**
 * A card setup waiting for the gateway, its payer and scope those of its
 * customer.
 *
 * @extends Factory<MethodSetupModel>
 */
final class MethodSetupFactory extends Factory
{
    protected $model = MethodSetupModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_key' => hash('sha256', Str::random(32)),
            'customer_id' => CustomerFactory::new(),
            'payer_type' => fn (array $attributes): string => self::customer($attributes)->payer_type,
            'payer_id' => fn (array $attributes): string => self::customer($attributes)->payer_id,
            'gateway' => fn (array $attributes): string => self::customer($attributes)->gateway,
            'merchant_account' => fn (array $attributes): string => self::customer($attributes)->merchant_account,
            'environment' => fn (array $attributes): string => self::customer($attributes)->environment,
            'type' => MethodType::Card->value,
            'status' => SetupStatus::Processing,
            'reference' => Str::upper(Str::random(16)),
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
