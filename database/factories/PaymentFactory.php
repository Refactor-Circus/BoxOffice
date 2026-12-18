<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\StoredCredentialUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * A USD payment in the Fake gateway being processed, its payer and scope
 * those of its customer.
 *
 * @extends Factory<PaymentModel>
 */
final class PaymentFactory extends Factory
{
    protected $model = PaymentModel::class;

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
            'payable_type' => 'invoice',
            'claim_scope' => 'default',
            'gateway' => fn (array $attributes): string => self::customer($attributes)->gateway,
            'merchant_account' => fn (array $attributes): string => self::customer($attributes)->merchant_account,
            'environment' => fn (array $attributes): string => self::customer($attributes)->environment,
            'method_type' => 'card',
            'capture_method' => CaptureMethod::Automatic,
            'setup_future_usage' => SetupFutureUsage::None,
            'initiator' => Initiator::Customer,
            'stored_credential_usage' => StoredCredentialUsage::None,
            'currency' => 'USD',
            'amount_minor' => fake()->numberBetween(100, 100_000),
            'status' => PaymentStatus::Processing,
        ];
    }

    public function status(PaymentStatus $status): self
    {
        return $this->state(['status' => $status]);
    }

    /**
     * An amount in another currency, in its minor units.
     */
    public function amount(int $minor, string $currency = 'USD'): self
    {
        return $this->state(['amount_minor' => $minor, 'currency' => $currency]);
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
