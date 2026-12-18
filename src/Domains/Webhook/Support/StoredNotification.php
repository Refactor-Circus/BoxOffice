<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Support;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * What a gateway event keeps in its encrypted `payload`: the raw
 * notification item exactly as the gateway sent it (`raw`), and the
 * driver's normalised reading of it (`notification`), so the queued job
 * processes the event without parsing the gateway's format again. Amounts
 * in the normalised part are already ISO 4217 minor units.
 */
final class StoredNotification
{
    public static function encode(GatewayNotification $notification): string
    {
        return (string) json_encode([
            'raw' => $notification->payload,
            'notification' => [
                'category' => $notification->category->value,
                'type' => $notification->type,
                'dedupe_key' => $notification->dedupeKey,
                'success' => $notification->success,
                'occurred_at' => $notification->occurredAt->format(DateTimeInterface::ATOM),
                'account' => $notification->account,
                'environment' => $notification->environment,
                'reference' => $notification->reference,
                'original_reference' => $notification->originalReference,
                'merchant_reference' => $notification->merchantReference,
                'amount' => $notification->amount?->toArray(),
                'reason' => $notification->reason,
                'token' => $notification->token,
                'customer_reference' => $notification->customerReference,
                'method' => $notification->method?->toArray(),
                'dispute_status' => $notification->disputeStatus?->value,
                'respond_by' => $notification->respondBy?->format(DateTimeInterface::ATOM),
                'token_event' => $notification->tokenEvent?->value,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * The normalised notification an event's payload holds, or null when
     * the payload is gone (pruned) or unreadable.
     */
    public static function decode(?string $payload): ?GatewayNotification
    {
        $data = $payload === null ? null : json_decode($payload, true);
        $values = is_array($data) && is_array($data['notification'] ?? null) ? $data['notification'] : null;

        if ($values === null) {
            return null;
        }

        $category = EventCategory::tryFrom(self::string($values, 'category') ?? '');
        $dedupeKey = self::string($values, 'dedupe_key');

        if ($category === null || $dedupeKey === null) {
            return null;
        }

        $method = is_array($values['method'] ?? null) ? $values['method'] : null;

        return new GatewayNotification(
            category: $category,
            type: self::string($values, 'type') ?? $category->value,
            dedupeKey: $dedupeKey,
            success: ($values['success'] ?? false) === true,
            occurredAt: self::date($values, 'occurred_at') ?? new DateTimeImmutable,
            account: self::string($values, 'account') ?? '',
            environment: self::string($values, 'environment') ?? '',
            payload: is_array($data['raw'] ?? null) ? $data['raw'] : [],
            reference: self::string($values, 'reference'),
            originalReference: self::string($values, 'original_reference'),
            merchantReference: self::string($values, 'merchant_reference'),
            amount: self::money($values['amount'] ?? null),
            reason: self::string($values, 'reason'),
            token: self::string($values, 'token'),
            customerReference: self::string($values, 'customer_reference'),
            method: $method === null ? null : self::summary($method),
            disputeStatus: DisputeStatus::tryFrom(self::string($values, 'dispute_status') ?? ''),
            respondBy: self::date($values, 'respond_by'),
            tokenEvent: TokenEvent::tryFrom(self::string($values, 'token_event') ?? ''),
        );
    }

    /**
     * @param  array<array-key, mixed>  $method
     */
    private static function summary(array $method): MethodSummary
    {
        $int = static fn (string $key): ?int => is_int($method[$key] ?? null) ? $method[$key] : null;

        return new MethodSummary(
            type: self::string($method, 'type') ?? 'card',
            brand: self::string($method, 'brand'),
            lastFour: self::string($method, 'last_four'),
            expiryMonth: $int('expiry_month'),
            expiryYear: $int('expiry_year'),
            funding: self::string($method, 'funding'),
            fingerprint: self::string($method, 'fingerprint'),
            networkToken: ($method['network_token'] ?? false) === true,
            issuerCountry: self::string($method, 'issuer_country'),
            bankName: self::string($method, 'bank_name'),
            accountType: self::string($method, 'account_type'),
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

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function date(array $values, string $key): ?DateTimeImmutable
    {
        $value = self::string($values, $key);

        if ($value === null) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function string(array $values, string $key): ?string
    {
        $value = $values[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
