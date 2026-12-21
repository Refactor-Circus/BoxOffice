<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RefactorCircus\BoxOffice\Database\Factories\Concerns\MakesPayers;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Support\PublicId;

/**
 * @extends Factory<CustomerModel>
 */
final class CustomerFactory extends Factory
{
    use MakesPayers;

    protected $model = CustomerModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            ...self::newPayer(),
            'gateway' => 'fake',
            'merchant_account' => 'TestMerchant',
            'environment' => 'test',
            'reference' => PublicId::generate(PublicId::CUSTOMER),
        ];
    }
}
