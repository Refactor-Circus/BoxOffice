<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * Builds signed notifications the fake gateway accepts, one category at a
 * time (`BoxOffice::fakeWebhook()`). Each notification gets its id when it
 * is added, so sending the same builder twice is a redelivery.
 *
 *     $webhook = BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money());
 *
 *     $this->call('POST', route('box-office.webhooks.receive', 'fake'), server: $webhook->server(), content: $webhook->body());
 */
final class FakeWebhookBuilder
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $notifications = [];

    public function __construct(
        private ?string $secret,
        private string $environment = 'test',
        private string $account = '',
    ) {}

    public function paymentAuthorised(string $merchantReference, Money $amount, ?string $reference = null, ?string $token = null, ?string $customerReference = null, ?MethodSummary $method = null): self
    {
        return $this->add(EventCategory::Payment, 'payment.authorised', true, [
            'reference' => $reference ?? self::id('psp'),
            'merchant_reference' => $merchantReference,
            'amount' => $amount->toArray(),
            'token' => $token,
            'customer_reference' => $customerReference,
            'method' => $token === null ? $method?->toArray() : ($method ?? new MethodSummary(brand: 'visa', lastFour: '4242', expiryMonth: 12, expiryYear: 2030))->toArray(),
        ]);
    }

    public function paymentRefused(string $merchantReference, Money $amount, ?string $reference = null, string $reason = 'Refused'): self
    {
        return $this->add(EventCategory::Payment, 'payment.refused', false, [
            'reference' => $reference ?? self::id('psp'),
            'merchant_reference' => $merchantReference,
            'amount' => $amount->toArray(),
            'reason' => $reason,
        ]);
    }

    public function captureSucceeded(string $originalReference, Money $amount, ?string $merchantReference = null, ?string $reference = null): self
    {
        return $this->operation(EventCategory::Capture, 'capture.succeeded', true, $originalReference, $amount, $merchantReference, $reference);
    }

    public function captureFailed(string $originalReference, Money $amount, ?string $merchantReference = null, ?string $reference = null): self
    {
        return $this->operation(EventCategory::Capture, 'capture.failed', false, $originalReference, $amount, $merchantReference, $reference);
    }

    public function cancelled(string $originalReference, ?string $merchantReference = null, bool $success = true, ?string $reference = null): self
    {
        return $this->operation(EventCategory::Cancel, $success ? 'cancel.succeeded' : 'cancel.failed', $success, $originalReference, null, $merchantReference, $reference);
    }

    public function refundSucceeded(string $originalReference, Money $amount, ?string $merchantReference = null, ?string $reference = null): self
    {
        return $this->operation(EventCategory::Refund, 'refund.succeeded', true, $originalReference, $amount, $merchantReference, $reference);
    }

    public function refundFailed(string $originalReference, Money $amount, ?string $merchantReference = null, ?string $reference = null): self
    {
        return $this->operation(EventCategory::Refund, 'refund.failed', false, $originalReference, $amount, $merchantReference, $reference);
    }

    public function disputeOpened(string $originalReference, Money $amount, ?string $merchantReference = null, ?string $reason = null, ?DateTimeInterface $respondBy = null, ?string $reference = null): self
    {
        return $this->dispute(DisputeStatus::NeedsResponse, 'dispute.opened', $originalReference, $amount, $merchantReference, $reason, $respondBy, $reference);
    }

    public function disputeWon(string $originalReference, Money $amount, ?string $merchantReference = null, ?string $reason = null, ?string $reference = null): self
    {
        return $this->dispute(DisputeStatus::Won, 'dispute.won', $originalReference, $amount, $merchantReference, $reason, null, $reference);
    }

    public function disputeLost(string $originalReference, Money $amount, ?string $merchantReference = null, ?string $reason = null, ?string $reference = null): self
    {
        return $this->dispute(DisputeStatus::Lost, 'dispute.lost', $originalReference, $amount, $merchantReference, $reason, null, $reference);
    }

    public function tokenCreated(string $token, string $customerReference, ?MethodSummary $method = null): self
    {
        return $this->token(TokenEvent::Created, $token, $customerReference, $method);
    }

    public function tokenUpdated(string $token, string $customerReference, ?MethodSummary $method = null): self
    {
        return $this->token(TokenEvent::Updated, $token, $customerReference, $method);
    }

    public function tokenDisabled(string $token, string $customerReference): self
    {
        return $this->token(TokenEvent::Disabled, $token, $customerReference, null);
    }

    /**
     * Add a raw notification item. It gets an id and the builder's account
     * unless it has its own.
     *
     * @param  array<string, mixed>  $item
     */
    public function notification(array $item): self
    {
        $this->notifications[] = [
            'id' => self::id('evt'),
            'account' => $this->account,
            'occurred_at' => (new DateTimeImmutable)->format(DateTimeInterface::ATOM),
            ...$item,
        ];

        return $this;
    }

    public function environment(string $environment): self
    {
        $this->environment = $environment;

        return $this;
    }

    /**
     * The account of the notifications added after this call.
     */
    public function account(string $account): self
    {
        $this->account = $account;

        return $this;
    }

    /**
     * Sign with another secret, or (null) not at all.
     */
    public function signedWith(?string $secret): self
    {
        $this->secret = $secret;

        return $this;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function notifications(): array
    {
        return $this->notifications;
    }

    public function body(): string
    {
        return (string) json_encode(['environment' => $this->environment, 'notifications' => $this->notifications], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    public function signature(): ?string
    {
        return $this->secret === null ? null : FakeNotificationParser::sign($this->body(), $this->secret);
    }

    /**
     * The request headers.
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        $signature = $this->signature();

        return ['Content-Type' => 'application/json', ...($signature === null ? [] : [FakeNotificationParser::SIGNATURE_HEADER => $signature])];
    }

    /**
     * The headers as server variables, for `$this->call(..., server: ...)`.
     *
     * @return array<string, string>
     */
    public function server(): array
    {
        $server = [];

        foreach ($this->headers() as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $server[$key === 'CONTENT_TYPE' ? $key : 'HTTP_'.$key] = $value;
        }

        return $server;
    }

    public function toRequest(string $uri = '/'): Request
    {
        return Request::create($uri, 'POST', server: $this->server(), content: $this->body());
    }

    private function operation(EventCategory $category, string $type, bool $success, string $originalReference, ?Money $amount, ?string $merchantReference, ?string $reference): self
    {
        return $this->add($category, $type, $success, [
            'reference' => $reference ?? self::id($category->value),
            'original_reference' => $originalReference,
            'merchant_reference' => $merchantReference,
            'amount' => $amount?->toArray(),
        ]);
    }

    private function dispute(DisputeStatus $status, string $type, string $originalReference, Money $amount, ?string $merchantReference, ?string $reason, ?DateTimeInterface $respondBy, ?string $reference): self
    {
        return $this->add(EventCategory::Dispute, $type, true, [
            'reference' => $reference ?? self::id('dispute'),
            'original_reference' => $originalReference,
            'merchant_reference' => $merchantReference,
            'amount' => $amount->toArray(),
            'reason' => $reason,
            'dispute_status' => $status->value,
            'respond_by' => $respondBy?->format(DateTimeInterface::ATOM),
        ]);
    }

    private function token(TokenEvent $event, string $token, string $customerReference, ?MethodSummary $method): self
    {
        return $this->add(EventCategory::Token, 'token.'.$event->value, true, [
            'token' => $token,
            'customer_reference' => $customerReference,
            'token_event' => $event->value,
            'method' => $method?->toArray(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function add(EventCategory $category, string $type, bool $success, array $fields): self
    {
        return $this->notification([
            'category' => $category->value,
            'type' => $type,
            'success' => $success,
            ...array_filter($fields, fn (mixed $value): bool => $value !== null),
        ]);
    }

    private static function id(string $prefix): string
    {
        return 'fake_'.$prefix.'_'.strtolower((string) Str::ulid());
    }
}
