<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Data;

use RefactorCircus\BoxOffice\Support\Rules\ProhibitsCardData;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ConfirmMethodSetupAction (`POST method-setups/{setup}/confirm`):
 * the client SDK's result after a next action (a 3-D Secure fingerprint or
 * challenge, a redirect back). The driver passes on only the keys it knows.
 */
final readonly class ConfirmMethodSetupData extends Data
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public array $payload,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'payload' => ['required', 'array', new ProhibitsCardData(bankAccounts: true)],
        ] + ProhibitsCardData::topLevel();
    }
}
