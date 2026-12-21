<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen;

use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\NextAction;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\NextActionType;

/**
 * Reads Checkout API v71 answers into the package's results.
 *
 * | Adyen answer | Result |
 * | --- | --- |
 * | `Authorised` | `authorised` |
 * | `Pending`, `Received` | `pending` |
 * | `RedirectShopper`, `IdentifyShopper`, `ChallengeShopper`, `PresentToShopper` | `action_required` |
 * | `Refused`, `Cancelled`, `Error`; any other 4xx | `refused` |
 * | 5xx, 408, 409, 422 with error 704, an unexpected status or result code | `unknown` |
 * | 429 (rejected before processing) | `not_sent` |
 *
 * The card summary is read from an allow-list of fields only.
 */
final readonly class AdyenResults
{
    /**
     * Error codes Adyen uses for an idempotency key that is still being
     * processed (703) or was already used (704).
     */
    private const string IN_PROGRESS = '703';

    private const string ALREADY_PROCESSED = '704';

    public function __construct(private RefusalMessages $messages) {}

    /**
     * Whether Adyen marked an answer as safe to retry with the same
     * idempotency key: the `transient-error` header, or error 703.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function isTransient(int $status, array $body, ?string $transientHeader): bool
    {
        if ($status >= 200 && $status < 300) {
            return false;
        }

        return strtolower((string) $transientHeader) === 'true' || self::errorCode($body) === self::IN_PROGRESS;
    }

    /**
     * An answer to `/payments` or `/payments/details`.
     *
     * @param  array<array-key, mixed>  $body
     */
    public function payment(int $status, array $body, bool $transient = false): GatewayResult
    {
        $reference = self::string($body, 'pspReference');
        $merchantReference = self::string($body, 'merchantReference');

        if ($status === 429) {
            return GatewayResult::notSent('rate_limited');
        }

        if (self::isUnknown($status, $body)) {
            return GatewayResult::unknown(self::errorCode($body) ?? 'http_'.$status, $status, $transient, $reference, $merchantReference);
        }

        if ($status >= 400) {
            $code = self::errorCode($body) ?? 'http_'.$status;

            return GatewayResult::refused($code, $this->messages->message(null), $reference, $merchantReference, $status);
        }

        $resultCode = self::string($body, 'resultCode') ?? '';

        return match ($resultCode) {
            'Authorised' => new GatewayResult(
                outcome: GatewayOutcome::Authorised,
                reference: $reference,
                merchantReference: $merchantReference,
                token: self::token($body),
                networkTransactionReference: self::additional($body, 'networkTxReference'),
                method: self::methodSummary($body),
                httpStatus: $status,
            ),
            'Pending', 'Received' => GatewayResult::pending($reference, $merchantReference),
            'RedirectShopper', 'IdentifyShopper', 'ChallengeShopper', 'PresentToShopper' => GatewayResult::actionRequired(self::nextAction($resultCode, $body), $reference, $merchantReference),
            'Refused', 'Cancelled', 'Error' => $this->refused($resultCode, $body, $reference, $merchantReference, $status),
            default => GatewayResult::unknown('unexpected_result', $status, false, $reference, $merchantReference),
        };
    }

    /**
     * An answer to a capture, cancel or refund. Adyen accepts them with
     * `received` and confirms by webhook, so success is `pending`.
     *
     * @param  array<array-key, mixed>  $body
     */
    public function operation(int $status, array $body): OperationResult
    {
        if (self::isUnknown($status, $body)) {
            return OperationResult::unknown(self::errorCode($body) ?? 'http_'.$status, $status);
        }

        if ($status >= 400) {
            return OperationResult::failed(self::errorCode($body) ?? 'http_'.$status, self::string($body, 'pspReference'), $status);
        }

        return OperationResult::pending(self::string($body, 'pspReference'));
    }

    /**
     * The card or method summary, from an allow-list of response fields.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function methodSummary(array $body): ?MethodSummary
    {
        $additionalData = is_array($body['additionalData'] ?? null) ? $body['additionalData'] : [];
        $paymentMethod = is_array($body['paymentMethod'] ?? null) ? $body['paymentMethod'] : [];

        return self::summaryFrom($additionalData, $paymentMethod);
    }

    /**
     * @param  array<array-key, mixed>  $additionalData
     * @param  array<array-key, mixed>  $paymentMethod
     */
    public static function summaryFrom(array $additionalData, array $paymentMethod = []): ?MethodSummary
    {
        $brand = self::string($paymentMethod, 'brand') ?? self::string($additionalData, 'paymentMethod');
        $lastFour = self::string($additionalData, 'cardSummary');
        [$month, $year] = self::expiry(self::string($additionalData, 'expiryDate'));

        if ($brand === null && $lastFour === null && $month === null) {
            return null;
        }

        $type = self::string($paymentMethod, 'type');

        return new MethodSummary(
            type: $type === null || $type === 'scheme' ? 'card' : $type,
            brand: $brand,
            lastFour: $lastFour !== null && preg_match('/^\d{4}$/', $lastFour) === 1 ? $lastFour : null,
            expiryMonth: $month,
            expiryYear: $year,
            funding: self::funding(self::string($additionalData, 'fundingSource')),
            fingerprint: self::string($additionalData, 'paymentAccountReference'),
            networkToken: self::string($additionalData, 'networkToken.available') === 'true',
            issuerCountry: self::country(self::string($additionalData, 'issuerCountry')),
        );
    }

    /**
     * Read `M/YYYY` or `MM/YYYY`.
     *
     * @return array{0: int|null, 1: int|null}
     */
    public static function expiry(?string $value): array
    {
        if ($value === null || preg_match('#^(\d{1,2})/(\d{4})$#', $value, $matches) !== 1) {
            return [null, null];
        }

        $month = (int) $matches[1];

        return $month >= 1 && $month <= 12 ? [$month, (int) $matches[2]] : [null, null];
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private static function isUnknown(int $status, array $body): bool
    {
        return $status === 0
            || $status === 408
            || $status === 409
            || $status >= 500
            || ($status === 422 && self::errorCode($body) === self::ALREADY_PROCESSED)
            || ($status < 200)
            || ($status >= 300 && $status < 400);
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private function refused(string $resultCode, array $body, ?string $reference, ?string $merchantReference, int $status): GatewayResult
    {
        $code = self::string($body, 'refusalReasonCode') ?? strtolower($resultCode);

        return GatewayResult::refused($code, $this->messages->message($code), $reference, $merchantReference, $status);
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private static function nextAction(string $resultCode, array $body): NextAction
    {
        /** @var array<string, mixed> $action */
        $action = is_array($body['action'] ?? null) ? $body['action'] : [];
        $type = $action['type'] ?? null;
        $subtype = $action['subtype'] ?? null;

        $nextActionType = match (true) {
            $type === 'redirect' => NextActionType::Redirect,
            $type === 'threeDS2' && $subtype === 'fingerprint', $resultCode === 'IdentifyShopper' => NextActionType::ThreeDsFingerprint,
            $type === 'threeDS2', $resultCode === 'ChallengeShopper' => NextActionType::ThreeDsChallenge,
            $resultCode === 'RedirectShopper' => NextActionType::Redirect,
            default => NextActionType::Await,
        };

        return new NextAction($nextActionType, $action);
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private static function token(array $body): ?string
    {
        $tokenization = is_array($body['tokenization'] ?? null) ? $body['tokenization'] : [];

        return self::string($tokenization, 'storedPaymentMethodId') ?? self::additional($body, 'recurring.recurringDetailReference');
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private static function additional(array $body, string $key): ?string
    {
        return self::string(is_array($body['additionalData'] ?? null) ? $body['additionalData'] : [], $key);
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private static function errorCode(array $body): ?string
    {
        $code = $body['errorCode'] ?? null;

        return is_string($code) || is_int($code) ? (string) $code : null;
    }

    private static function funding(?string $source): ?string
    {
        return match (strtoupper((string) $source)) {
            'CREDIT' => 'credit',
            'DEBIT' => 'debit',
            'PREPAID', 'PREPAID_RELOADABLE', 'PREPAID_NONRELOADABLE' => 'prepaid',
            'CHARGE' => 'charge',
            'DEFERRED_DEBIT' => 'deferred_debit',
            default => null,
        };
    }

    private static function country(?string $code): ?string
    {
        return $code !== null && preg_match('/^[A-Za-z]{2}$/', $code) === 1 ? strtoupper($code) : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
