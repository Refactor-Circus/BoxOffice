<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

/**
 * A billing address for address verification and risk checks. Personal
 * data: stored only encrypted, never put in events or logs.
 */
final readonly class BillingAddress
{
    public function __construct(
        public string $line1,
        public string $city,
        public string $postalCode,
        public string $country,
        public ?string $line2 = null,
        public ?string $region = null,
    ) {}

    /**
     * From the API's snake_case shape.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn (string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';
        $optional = static fn (string $key): ?string => is_string($data[$key] ?? null) && $data[$key] !== '' ? $data[$key] : null;

        return new self(
            line1: $string('line1'),
            city: $string('city'),
            postalCode: $string('postal_code'),
            country: strtoupper($string('country')),
            line2: $optional('line2'),
            region: $optional('region'),
        );
    }

    /**
     * @return array{line1: string, line2: string|null, city: string, region: string|null, postal_code: string, country: string}
     */
    public function toArray(): array
    {
        return [
            'line1' => $this->line1,
            'line2' => $this->line2,
            'city' => $this->city,
            'region' => $this->region,
            'postal_code' => $this->postalCode,
            'country' => $this->country,
        ];
    }
}
