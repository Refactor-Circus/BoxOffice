<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Database\Factories\Concerns\MakesPayers;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;

/**
 * Consent to keep a card on file, given at checkout.
 *
 * @extends Factory<ConsentModel>
 */
final class ConsentFactory extends Factory
{
    use MakesPayers;

    protected $model = ConsentModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            ...self::newPayer(),
            'agreement' => Agreement::CardOnFile,
            'granted' => true,
            'notice_version' => 'v1',
            'notice_text' => 'Save this card for future purchases.',
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'source' => 'checkout',
            'token_hash' => hash('sha256', Str::random(32)),
        ];
    }
}
