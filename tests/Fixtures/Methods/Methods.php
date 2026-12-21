<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Methods;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use Symfony\Component\HttpFoundation\Response;

/**
 * The method tests' helpers: a setup request body, posting it, and a token
 * notification as the fake gateway's parser would make it.
 */
final class Methods
{
    /**
     * A setup body as gateway-hosted fields send it, with the consent
     * notice shown.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function body(array $extra = []): array
    {
        return [
            'gateway_payload' => ['type' => 'scheme', 'brand' => 'visa'],
            'consent' => ['notice_version' => 'v3', 'notice_text' => 'Save this card for later purchases.'],
            ...$extra,
        ];
    }

    /**
     * `POST methods` as the payer.
     *
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    public static function setUp(Model $payer, array $body, ?string $key = null): TestResponse
    {
        return test()->actingAs($payer)->postJson(route('box-office.methods.store'), $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    /**
     * A token notification from the fake gateway's scope.
     */
    public static function tokenEvent(TokenEvent $event, string $token, ?string $customerReference = null, ?MethodSummary $method = null, string $environment = 'test'): GatewayNotification
    {
        return new GatewayNotification(
            category: EventCategory::Token,
            type: 'token.'.$event->value,
            dedupeKey: hash('sha256', Str::random()),
            success: true,
            occurredAt: new DateTimeImmutable,
            account: '',
            environment: $environment,
            payload: ['token' => $token],
            token: $token,
            customerReference: $customerReference,
            method: $method,
            tokenEvent: $event,
        );
    }
}
