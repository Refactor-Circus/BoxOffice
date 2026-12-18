<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen;

use DateTimeImmutable;
use Exception;
use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\NotificationParser;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Money;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Reads Adyen's webhooks: Standard notifications and the recurring token
 * lifecycle webhook.
 *
 * Standard notifications carry 1 to 100 items, each signed on its own; a
 * batch with any bad signature is refused (403), as is one whose `live`
 * flag does not match where this gateway calls (test or live). Items for
 * another merchant account are acknowledged and dropped. Token webhooks
 * are signed over the raw body (`hmacsignature` header) with their own
 * key. Without a key the webhook answers 503, so an unsigned notification
 * is never trusted. Every Adyen webhook is acknowledged with `[accepted]`.
 */
final readonly class AdyenNotificationParser implements NotificationParser
{
    public const int MAX_ITEMS = 100;

    /**
     * @var array<string, TokenEvent>
     */
    private const array TOKEN_EVENTS = [
        'recurring.token.created' => TokenEvent::Created,
        'recurring.token.alreadyExisting' => TokenEvent::Created,
        'recurring.token.updated' => TokenEvent::Updated,
        'recurring.token.disabled' => TokenEvent::Disabled,
    ];

    public function __construct(private AdyenOptions $options) {}

    public function parse(Request $request): array
    {
        $body = $request->getContent();
        $data = json_decode($body, true);

        if (! is_array($data)) {
            throw new HttpException(400, 'The notification is not JSON.');
        }

        if (array_key_exists('notificationItems', $data)) {
            return $this->standard($data);
        }

        $type = $data['type'] ?? null;

        if (is_string($type) && isset(self::TOKEN_EVENTS[$type])) {
            return $this->token($data, $body, $request->header('hmacsignature'));
        }

        throw new HttpException(400, 'The notification is not one BoxOffice reads.');
    }

    public function acknowledge(): Response
    {
        return new Response('[accepted]', 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Adyen's natural key for one event: a redelivery shares its event
     * code, references, success flag and merchant account.
     *
     * @param  array<array-key, mixed>  $item
     */
    public static function dedupeKey(array $item): string
    {
        return hash('sha256', implode(':', [
            self::text($item['eventCode'] ?? null),
            self::text($item['pspReference'] ?? null),
            self::text($item['originalReference'] ?? null),
            self::text($item['success'] ?? null),
            self::text($item['merchantAccountCode'] ?? null),
        ]));
    }

    /**
     * The category an event code is routed by. `CANCEL_OR_REFUND` is a
     * refund when Adyen says it refunded (`modification.action`), else a
     * cancel.
     *
     * @param  array<array-key, mixed>  $additionalData
     */
    public static function category(string $eventCode, array $additionalData = []): EventCategory
    {
        return match ($eventCode) {
            'AUTHORISATION' => EventCategory::Payment,
            'CAPTURE', 'CAPTURE_FAILED' => EventCategory::Capture,
            'CANCELLATION' => EventCategory::Cancel,
            'CANCEL_OR_REFUND' => ($additionalData['modification.action'] ?? null) === 'refund' ? EventCategory::Refund : EventCategory::Cancel,
            'REFUND', 'REFUND_FAILED', 'REFUNDED_REVERSED' => EventCategory::Refund,
            'NOTIFICATION_OF_CHARGEBACK', 'REQUEST_FOR_INFORMATION', 'CHARGEBACK', 'CHARGEBACK_REVERSED', 'SECOND_CHARGEBACK', 'PREARBITRATION_WON', 'PREARBITRATION_LOST' => EventCategory::Dispute,
            default => EventCategory::Other,
        };
    }

    /**
     * Whether what the event reports succeeded. Adyen's `success` says the
     * event is valid; a failure or reversal event is valid too, but what it
     * reports did not succeed.
     */
    public static function succeeded(string $eventCode, bool $success): bool
    {
        return $success && ! in_array($eventCode, ['CAPTURE_FAILED', 'REFUND_FAILED', 'REFUNDED_REVERSED'], true);
    }

    public static function disputeStatus(string $eventCode): ?DisputeStatus
    {
        return match ($eventCode) {
            'NOTIFICATION_OF_CHARGEBACK', 'REQUEST_FOR_INFORMATION', 'CHARGEBACK' => DisputeStatus::NeedsResponse,
            'CHARGEBACK_REVERSED', 'PREARBITRATION_WON' => DisputeStatus::Won,
            'SECOND_CHARGEBACK', 'PREARBITRATION_LOST' => DisputeStatus::Lost,
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<GatewayNotification>
     */
    private function standard(array $data): array
    {
        $keys = $this->options->webhookKeys();

        if ($keys === []) {
            throw new HttpException(503, 'No webhook HMAC key is configured.');
        }

        $items = is_array($data['notificationItems']) ? array_values($data['notificationItems']) : [];

        if ($items === [] || count($items) > self::MAX_ITEMS) {
            throw new HttpException(400, 'A notification carries 1 to 100 items.');
        }

        $requestItems = [];

        foreach ($items as $wrapper) {
            $item = is_array($wrapper) && is_array($wrapper['NotificationRequestItem'] ?? null) ? $wrapper['NotificationRequestItem'] : null;

            if ($item === null || ! AdyenSignature::verifyItem($item, $keys)) {
                throw new HttpException(403, 'The notification signature is not valid.');
            }

            $requestItems[] = $item;
        }

        if (self::text($data['live'] ?? null) !== ($this->options->isLive() ? 'true' : 'false')) {
            throw new HttpException(403, 'The notification is for another environment.');
        }

        $notifications = [];

        foreach ($requestItems as $item) {
            if ($this->options->merchantAccount !== '' && self::text($item['merchantAccountCode'] ?? null) !== $this->options->merchantAccount) {
                continue;
            }

            $notifications[] = $this->notification($item);
        }

        return $notifications;
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private function notification(array $item): GatewayNotification
    {
        $eventCode = self::text($item['eventCode'] ?? null);
        $additionalData = is_array($item['additionalData'] ?? null) ? $item['additionalData'] : [];
        $success = self::text($item['success'] ?? null) === 'true';
        $token = self::optional($additionalData['recurring.recurringDetailReference'] ?? null) ?? self::optional($additionalData['tokenization.storedPaymentMethodId'] ?? null);

        return new GatewayNotification(
            category: self::category($eventCode, $additionalData),
            type: $eventCode,
            dedupeKey: self::dedupeKey($item),
            success: self::succeeded($eventCode, $success),
            occurredAt: self::date($item['eventDate'] ?? null) ?? new DateTimeImmutable,
            account: self::text($item['merchantAccountCode'] ?? null),
            environment: $this->options->effectiveEnvironment(),
            payload: $item,
            reference: self::optional($item['pspReference'] ?? null),
            originalReference: self::optional($item['originalReference'] ?? null),
            merchantReference: self::optional($item['merchantReference'] ?? null),
            amount: self::money($item['amount'] ?? null),
            reason: self::optional($item['reason'] ?? null),
            token: $token,
            customerReference: $token === null ? null : (self::optional($additionalData['recurring.shopperReference'] ?? null) ?? self::optional($additionalData['tokenization.shopperReference'] ?? null)),
            method: $token === null ? null : AdyenResults::summaryFrom($additionalData),
            disputeStatus: self::disputeStatus($eventCode),
            respondBy: self::date($additionalData['defensePeriodEndsAt'] ?? null),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<GatewayNotification>
     */
    private function token(array $data, string $body, ?string $signature): array
    {
        $keys = $this->options->tokenWebhookKeys();

        if ($keys === []) {
            throw new HttpException(503, 'No token webhook HMAC key is configured.');
        }

        if (! AdyenSignature::verifyBody($body, $signature, $keys)) {
            throw new HttpException(403, 'The notification signature is not valid.');
        }

        if (self::text($data['environment'] ?? null) !== $this->options->effectiveEnvironment()) {
            throw new HttpException(403, 'The notification is for another environment.');
        }

        $type = self::text($data['type'] ?? null);
        $details = is_array($data['data'] ?? null) ? $data['data'] : [];
        $account = self::text($details['merchantAccount'] ?? null);

        if ($this->options->merchantAccount !== '' && $account !== $this->options->merchantAccount) {
            return [];
        }

        $token = self::optional($details['storedPaymentMethodId'] ?? null);
        [$month, $year] = AdyenResults::expiry(self::optional($details['expiryDate'] ?? null));

        return [new GatewayNotification(
            category: EventCategory::Token,
            type: $type,
            dedupeKey: hash('sha256', implode(':', [$type, self::text($data['eventId'] ?? null), (string) $token, $account, self::text($data['createdAt'] ?? null)])),
            success: true,
            occurredAt: self::date($data['createdAt'] ?? null) ?? new DateTimeImmutable,
            account: $account,
            environment: $this->options->effectiveEnvironment(),
            payload: $data,
            reference: self::optional($data['eventId'] ?? null),
            token: $token,
            customerReference: self::optional($details['shopperReference'] ?? null),
            method: new MethodSummary(
                type: 'card',
                brand: self::optional($details['type'] ?? null),
                expiryMonth: $month,
                expiryYear: $year,
            ),
            tokenEvent: self::TOKEN_EVENTS[$type] ?? null,
        )];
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

    private static function text(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
