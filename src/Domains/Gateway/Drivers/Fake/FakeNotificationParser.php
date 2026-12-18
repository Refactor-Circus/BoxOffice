<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake;

use DateTimeImmutable;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\NotificationParser;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayScope;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Money;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Reads the fake gateway's notifications, as `FakeWebhookBuilder` writes
 * them: a JSON body `{"environment": ..., "notifications": [...]}` signed
 * with a hex HMAC-SHA256 of the raw body in `X-Fake-Signature`. It answers
 * as a real driver must: 503 without a secret, 403 on a bad signature or
 * environment, 400 on an unreadable body or a count outside 1 to 100, and
 * items for another account are dropped.
 */
final readonly class FakeNotificationParser implements NotificationParser
{
    public const string SIGNATURE_HEADER = 'X-Fake-Signature';

    public const int MAX_ITEMS = 100;

    public function __construct(
        private GatewayScope $scope,
        private ?string $secret,
    ) {}

    public static function sign(string $body, string $secret): string
    {
        return hash_hmac('sha256', $body, $secret);
    }

    public function parse(Request $request): array
    {
        if ($this->secret === null || $this->secret === '') {
            throw new HttpException(503, 'No webhook secret is configured.');
        }

        $body = $request->getContent();
        $signature = $request->header(self::SIGNATURE_HEADER);

        if (! is_string($signature) || ! hash_equals(self::sign($body, $this->secret), $signature)) {
            throw new HttpException(403, 'The notification signature is not valid.');
        }

        $data = json_decode($body, true);
        $items = is_array($data) && is_array($data['notifications'] ?? null) ? array_values($data['notifications']) : null;

        if ($items === null || $items === [] || count($items) > self::MAX_ITEMS) {
            throw new HttpException(400, 'A notification carries 1 to 100 items.');
        }

        if (($data['environment'] ?? null) !== $this->scope->environment) {
            throw new HttpException(403, 'The notification is for another environment.');
        }

        $notifications = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                throw new HttpException(400, 'A notification item must be an object.');
            }

            $account = self::optional($item['account'] ?? null) ?? '';

            if ($this->scope->account !== '' && $account !== $this->scope->account) {
                continue;
            }

            $notifications[] = $this->notification($item, $account);
        }

        return $notifications;
    }

    public function acknowledge(): Response
    {
        return new JsonResponse(['received' => true]);
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private function notification(array $item, string $account): GatewayNotification
    {
        $id = self::optional($item['id'] ?? null) ?? throw new HttpException(400, 'A notification item needs an id.');
        $category = EventCategory::tryFrom(self::optional($item['category'] ?? null) ?? '') ?? EventCategory::Other;
        $method = is_array($item['method'] ?? null) ? $item['method'] : null;

        return new GatewayNotification(
            category: $category,
            type: self::optional($item['type'] ?? null) ?? $category->value,
            dedupeKey: hash('sha256', 'fake:'.$id),
            success: ($item['success'] ?? false) === true,
            occurredAt: self::date($item['occurred_at'] ?? null) ?? new DateTimeImmutable,
            account: $account,
            environment: $this->scope->environment,
            payload: $item,
            reference: self::optional($item['reference'] ?? null),
            originalReference: self::optional($item['original_reference'] ?? null),
            merchantReference: self::optional($item['merchant_reference'] ?? null),
            amount: self::money($item['amount'] ?? null),
            reason: self::optional($item['reason'] ?? null),
            token: self::optional($item['token'] ?? null),
            customerReference: self::optional($item['customer_reference'] ?? null),
            method: $method === null ? null : self::summary($method),
            disputeStatus: DisputeStatus::tryFrom(self::optional($item['dispute_status'] ?? null) ?? ''),
            respondBy: self::date($item['respond_by'] ?? null),
            tokenEvent: TokenEvent::tryFrom(self::optional($item['token_event'] ?? null) ?? ''),
        );
    }

    /**
     * @param  array<array-key, mixed>  $method
     */
    private static function summary(array $method): MethodSummary
    {
        $int = static fn (string $key): ?int => is_int($method[$key] ?? null) ? $method[$key] : null;

        return new MethodSummary(
            type: self::optional($method['type'] ?? null) ?? 'card',
            brand: self::optional($method['brand'] ?? null),
            lastFour: self::optional($method['last_four'] ?? null),
            expiryMonth: $int('expiry_month'),
            expiryYear: $int('expiry_year'),
            funding: self::optional($method['funding'] ?? null),
            fingerprint: self::optional($method['fingerprint'] ?? null),
            networkToken: ($method['network_token'] ?? false) === true,
            issuerCountry: self::optional($method['issuer_country'] ?? null),
        );
    }

    private static function money(mixed $amount): ?Money
    {
        if (! is_array($amount) || ! is_int($amount['value'] ?? null) || ! is_string($amount['currency'] ?? null)) {
            return null;
        }

        try {
            return Money::of($amount['value'], $amount['currency']);
        } catch (BoxOfficeException) {
            return null;
        }
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }

    private static function optional(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
