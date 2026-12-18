<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for RecordConsentAction: one entry of the stored-credential consent
 * ledger. Who (payer), for what (a payment or a method setup), which
 * agreement, granted or withdrawn, the notice shown (version and text),
 * where from (IP address and user agent), through which surface (`source`:
 * `checkout`, `method_setup` or `api`), and the stored token's blind index
 * and the gateway's reference.
 */
final readonly class RecordConsentData extends Data
{
    public const string SOURCE_CHECKOUT = 'checkout';

    public const string SOURCE_METHOD_SETUP = 'method_setup';

    public const string SOURCE_API = 'api';

    public function __construct(
        public string $payerType,
        public string $payerId,
        public Agreement $agreement,
        public bool $granted,
        public string $source,
        public ?int $paymentId = null,
        public ?int $methodSetupId = null,
        public ?string $noticeVersion = null,
        public ?string $noticeText = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?string $tokenHash = null,
        public ?string $reference = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'payer_type' => ['required', 'string', 'max:255'],
            'payer_id' => ['required', 'string', 'max:255'],
            'agreement' => ['required', Rule::enum(Agreement::class)],
            'granted' => ['required', 'boolean'],
            'source' => ['required', Rule::in([self::SOURCE_CHECKOUT, self::SOURCE_METHOD_SETUP, self::SOURCE_API])],
            'payment_id' => ['sometimes', 'nullable', 'integer'],
            'method_setup_id' => ['sometimes', 'nullable', 'integer'],
            'notice_version' => ['sometimes', 'nullable', 'string', 'max:64'],
            'notice_text' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'ip_address' => ['sometimes', 'nullable', 'ip'],
            'user_agent' => ['sometimes', 'nullable', 'string', 'max:1024'],
            'token_hash' => ['sometimes', 'nullable', 'string', 'size:64'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
