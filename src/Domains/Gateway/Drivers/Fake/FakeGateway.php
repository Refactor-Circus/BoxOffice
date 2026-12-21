<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake;

use Closure;
use DateTimeImmutable;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Assert;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CancelsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CapturesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CreatesCustomers;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CreatesSessions;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\DisablesTokens;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\NotificationParser;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefundsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RetrievesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\SetsUpMethods;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayCapabilities;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayScope;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewaySession;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\Money;
use Throwable;

/**
 * A scripted, in-memory gateway for tests (`BoxOffice::fake()`) and local
 * development. It implements every capability and never leaves the
 * process.
 *
 * Each operation answers from its own queue, in order, then falls back to
 * a default: authorisations, confirmations and setups succeed (a fake card,
 * and a token when the method is stored), operations succeed at once.
 * A queued value may be a result, a closure that gets the call's arguments
 * and returns one, or an exception. A `GatewayUnavailableException` (or a
 * `not_sent` result) counts as never sent; any other exception is thrown
 * after the call is recorded, as a failure after sending would be.
 *
 *     $gateway = BoxOffice::fake()
 *         ->authorizeReturns(GatewayResult::unknown('timeout'))
 *         ->withoutCapability(CapturesPayments::class);
 *
 *     // ...
 *
 *     $gateway->assertAuthorized(fn (PaymentRequest $request, string $key) => $request->amount->minor === 1000);
 *     $gateway->assertNothingSent();
 */
final class FakeGateway implements CancelsPayments, CapturesPayments, CreatesCustomers, CreatesSessions, DisablesTokens, Gateway, RefundsPayments, RetrievesPayments, SetsUpMethods
{
    public const string AUTHORIZE = 'authorize';

    public const string CONFIRM = 'confirm';

    public const string SETUP = 'setup';

    public const string SESSION = 'createSession';

    public const string CAPTURE = 'capture';

    public const string CANCEL = 'cancel';

    public const string REFUND = 'refund';

    public const string RETRIEVE = 'retrieve';

    public const string DISABLE_TOKEN = 'disableToken';

    public const string CREATE_CUSTOMER = 'createCustomer';

    /**
     * Scripted answers per operation, oldest first.
     *
     * @var array<string, list<mixed>>
     */
    private array $queues = [];

    /**
     * Every call that reached the "gateway", in order.
     *
     * @var list<array{operation: string, arguments: list<mixed>, idempotencyKey: string|null}>
     */
    private array $sent = [];

    /**
     * The last result per merchant reference, which `retrieve()` answers.
     *
     * @var array<string, GatewayResult>
     */
    private array $payments = [];

    /**
     * @var array<string, int>
     */
    private array $minorUnits = [];

    private GatewayCapabilities $capabilities;

    public function __construct(
        private readonly string $name = 'fake',
        private readonly string $account = '',
        private readonly string $environment = 'test',
        private ?string $webhookSecret = null,
    ) {
        $this->capabilities = new GatewayCapabilities(multipleCaptures: true, partialCaptures: true, partialRefunds: true, cancelsProcessing: true, networkTokens: true);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromConfig(string $name, array $config): self
    {
        $string = static fn (string $key): ?string => is_string($config[$key] ?? null) && $config[$key] !== '' ? $config[$key] : null;

        return new self($name, $string('merchant_account') ?? '', $string('environment') ?? 'test', $string('webhook_secret'));
    }

    public function name(): string
    {
        return $this->name;
    }

    public function scope(): GatewayScope
    {
        return new GatewayScope($this->name, $this->account, $this->environment);
    }

    public function capabilities(): GatewayCapabilities
    {
        return $this->capabilities;
    }

    public function minorUnits(Currency $currency): ?int
    {
        return $this->minorUnits[$currency->code] ?? null;
    }

    public function notifications(): NotificationParser
    {
        return new FakeNotificationParser($this->scope(), $this->webhookSecret);
    }

    /**
     * A builder of signed notifications this gateway accepts. Sets a webhook
     * secret first when none is configured.
     */
    public function webhook(): FakeWebhookBuilder
    {
        $this->webhookSecret ??= 'fake_whsec_'.Str::random(32);

        return new FakeWebhookBuilder($this->webhookSecret, $this->environment, $this->account);
    }

    public function withWebhookSecret(?string $secret): self
    {
        $this->webhookSecret = $secret;

        return $this;
    }

    /**
     * Withhold capabilities this fake would otherwise offer.
     *
     * @param  class-string  ...$capabilities
     */
    public function withoutCapability(string ...$capabilities): self
    {
        $this->capabilities = $this->capabilities->withholding(...$capabilities);

        return $this;
    }

    public function withCapabilities(GatewayCapabilities $capabilities): self
    {
        $this->capabilities = $capabilities;

        return $this;
    }

    /**
     * Count a currency's minor units differently from ISO 4217.
     */
    public function withMinorUnits(string $currency, int $exponent): self
    {
        $this->minorUnits[Currency::of($currency)->code] = $exponent;

        return $this;
    }

    /**
     * @param  GatewayResult|Throwable|Closure(PaymentRequest, string): GatewayResult  ...$results
     */
    public function authorizeReturns(GatewayResult|Throwable|Closure ...$results): self
    {
        return $this->queue(self::AUTHORIZE, array_values($results));
    }

    /**
     * @param  GatewayResult|Throwable|Closure(ConfirmRequest, string): GatewayResult  ...$results
     */
    public function confirmReturns(GatewayResult|Throwable|Closure ...$results): self
    {
        return $this->queue(self::CONFIRM, array_values($results));
    }

    /**
     * @param  GatewayResult|Throwable|Closure(SetupRequest, string): GatewayResult  ...$results
     */
    public function setupReturns(GatewayResult|Throwable|Closure ...$results): self
    {
        return $this->queue(self::SETUP, array_values($results));
    }

    /**
     * @param  GatewaySession|Throwable|Closure(PaymentRequest, string): GatewaySession  ...$sessions
     */
    public function sessionReturns(GatewaySession|Throwable|Closure ...$sessions): self
    {
        return $this->queue(self::SESSION, array_values($sessions));
    }

    /**
     * @param  OperationResult|Throwable|Closure(string, Money, bool, string): OperationResult  ...$results
     */
    public function captureReturns(OperationResult|Throwable|Closure ...$results): self
    {
        return $this->queue(self::CAPTURE, array_values($results));
    }

    /**
     * @param  OperationResult|Throwable|Closure(string, string): OperationResult  ...$results
     */
    public function cancelReturns(OperationResult|Throwable|Closure ...$results): self
    {
        return $this->queue(self::CANCEL, array_values($results));
    }

    /**
     * @param  OperationResult|Throwable|Closure(string, Money, ?string, string): OperationResult  ...$results
     */
    public function refundReturns(OperationResult|Throwable|Closure ...$results): self
    {
        return $this->queue(self::REFUND, array_values($results));
    }

    /**
     * @param  GatewayResult|Throwable|Closure(string, string): ?GatewayResult|null  ...$results
     */
    public function retrieveReturns(GatewayResult|Throwable|Closure|null ...$results): self
    {
        return $this->queue(self::RETRIEVE, array_values($results));
    }

    /**
     * Script `disableToken()`: null succeeds, an exception fails.
     *
     * @param  Throwable|Closure(string, string): void|null  ...$results
     */
    public function disableTokenReturns(Throwable|Closure|null ...$results): self
    {
        return $this->queue(self::DISABLE_TOKEN, array_values($results));
    }

    /**
     * @param  string|Throwable|Closure(string, string): string  ...$results
     */
    public function createCustomerReturns(string|Throwable|Closure ...$results): self
    {
        return $this->queue(self::CREATE_CUSTOMER, array_values($results));
    }

    public function authorize(PaymentRequest $request, string $idempotencyKey): GatewayResult
    {
        $result = $this->gatewayResult(self::AUTHORIZE, [$request, $idempotencyKey], $idempotencyKey, fn (): GatewayResult => GatewayResult::authorised(
            reference: self::id('psp'),
            merchantReference: $request->merchantReference,
            token: $request->token ?? ($request->storesMethod() ? self::id('tok') : null),
            method: self::summary($request->methodPayload),
            networkTransactionReference: $request->storesMethod() ? self::id('ntr') : $request->storedCredential->networkTransactionReference,
        ));

        return $this->remember($request->merchantReference, $result);
    }

    public function confirm(ConfirmRequest $request, string $idempotencyKey): GatewayResult
    {
        $result = $this->gatewayResult(self::CONFIRM, [$request, $idempotencyKey], $idempotencyKey, function () use ($request): GatewayResult {
            $previous = $this->payments[$request->merchantReference] ?? null;

            return GatewayResult::authorised(
                reference: $request->reference ?? $previous->reference ?? self::id('psp'),
                merchantReference: $request->merchantReference,
                token: $previous?->token,
                method: $previous->method ?? self::summary(null),
                networkTransactionReference: $previous?->networkTransactionReference,
            );
        });

        return $this->remember($request->merchantReference, $result);
    }

    public function setup(SetupRequest $request, string $idempotencyKey): GatewayResult
    {
        return $this->gatewayResult(self::SETUP, [$request, $idempotencyKey], $idempotencyKey, fn (): GatewayResult => GatewayResult::authorised(
            reference: self::id('psp'),
            merchantReference: $request->merchantReference,
            token: self::id('tok'),
            method: self::summary($request->methodPayload),
            networkTransactionReference: self::id('ntr'),
        ));
    }

    public function createSession(PaymentRequest $request, string $idempotencyKey): GatewaySession
    {
        $session = $this->respond(self::SESSION, [$request, $idempotencyKey], $idempotencyKey, function (): GatewaySession {
            $id = self::id('sess');

            return new GatewaySession($id, ['id' => $id, 'client_secret' => $id.'_secret'], new DateTimeImmutable('+60 minutes'));
        });

        return $session instanceof GatewaySession ? $session : throw self::wrongType(self::SESSION, GatewaySession::class);
    }

    public function capture(string $reference, Money $amount, bool $final, string $idempotencyKey): OperationResult
    {
        return $this->operationResult(self::CAPTURE, [$reference, $amount, $final, $idempotencyKey], $idempotencyKey);
    }

    public function cancel(string $reference, string $idempotencyKey): OperationResult
    {
        return $this->operationResult(self::CANCEL, [$reference, $idempotencyKey], $idempotencyKey);
    }

    public function refund(string $reference, Money $amount, ?string $reason, string $idempotencyKey): OperationResult
    {
        return $this->operationResult(self::REFUND, [$reference, $amount, $reason, $idempotencyKey], $idempotencyKey);
    }

    /**
     * Answers the last result for the merchant reference, unless scripted.
     */
    public function retrieve(string $reference, string $merchantReference): ?GatewayResult
    {
        $result = $this->respond(self::RETRIEVE, [$reference, $merchantReference], null, fn (): ?GatewayResult => $this->payments[$merchantReference] ?? null);

        return $result === null || $result instanceof GatewayResult ? $result : throw self::wrongType(self::RETRIEVE, GatewayResult::class);
    }

    public function disableToken(string $token, string $customerReference): void
    {
        $this->respond(self::DISABLE_TOKEN, [$token, $customerReference], null, fn (): null => null);
    }

    public function createCustomer(string $customerReference, string $idempotencyKey): string
    {
        $id = $this->respond(self::CREATE_CUSTOMER, [$customerReference, $idempotencyKey], $idempotencyKey, fn (): string => 'fake_cus_'.$customerReference);

        return is_string($id) ? $id : throw self::wrongType(self::CREATE_CUSTOMER, 'string');
    }

    /**
     * The calls that reached the gateway, optionally of one operation.
     *
     * @return list<array{operation: string, arguments: list<mixed>, idempotencyKey: string|null}>
     */
    public function sent(?string $operation = null): array
    {
        return array_values(array_filter($this->sent, fn (array $call): bool => $operation === null || $call['operation'] === $operation));
    }

    /**
     * @param  (Closure(PaymentRequest, string): bool)|null  $callback
     */
    public function assertAuthorized(?Closure $callback = null): void
    {
        $this->assertSentMatching(self::AUTHORIZE, $callback, 'No authorisation was sent.');
    }

    public function assertAuthorizedTimes(int $times): void
    {
        Assert::assertCount($times, $this->sent(self::AUTHORIZE), sprintf('Expected %d authorisations.', $times));
    }

    /**
     * @param  (Closure(ConfirmRequest, string): bool)|null  $callback
     */
    public function assertConfirmed(?Closure $callback = null): void
    {
        $this->assertSentMatching(self::CONFIRM, $callback, 'No confirmation was sent.');
    }

    /**
     * @param  (Closure(SetupRequest, string): bool)|null  $callback
     */
    public function assertSetUp(?Closure $callback = null): void
    {
        $this->assertSentMatching(self::SETUP, $callback, 'No method setup was sent.');
    }

    /**
     * @param  (Closure(PaymentRequest, string): bool)|null  $callback
     */
    public function assertSessionCreated(?Closure $callback = null): void
    {
        $this->assertSentMatching(self::SESSION, $callback, 'No session was created.');
    }

    /**
     * @param  (Closure(string, Money, bool, string): bool)|null  $callback
     */
    public function assertCaptured(?Closure $callback = null): void
    {
        $this->assertSentMatching(self::CAPTURE, $callback, 'No capture was sent.');
    }

    /**
     * @param  (Closure(string, string): bool)|null  $callback
     */
    public function assertCancelled(?Closure $callback = null): void
    {
        $this->assertSentMatching(self::CANCEL, $callback, 'No cancel was sent.');
    }

    /**
     * @param  (Closure(string, Money, ?string, string): bool)|null  $callback
     */
    public function assertRefunded(?Closure $callback = null): void
    {
        $this->assertSentMatching(self::REFUND, $callback, 'No refund was sent.');
    }

    /**
     * @param  (Closure(string, string): bool)|null  $callback
     */
    public function assertTokenDisabled(?Closure $callback = null): void
    {
        $this->assertSentMatching(self::DISABLE_TOKEN, $callback, 'No token was disabled.');
    }

    public function assertNotSent(string $operation): void
    {
        Assert::assertSame([], $this->sent($operation), sprintf('Unexpected [%s] calls were sent.', $operation));
    }

    public function assertNothingSent(): void
    {
        Assert::assertSame([], array_column($this->sent, 'operation'), 'Calls were sent to the fake gateway.');
    }

    /**
     * @param  list<mixed>  $results
     */
    private function queue(string $operation, array $results): self
    {
        $this->queues[$operation] = [...($this->queues[$operation] ?? []), ...$results];

        return $this;
    }

    /**
     * @param  list<mixed>  $arguments
     * @param  Closure(): GatewayResult  $default
     */
    private function gatewayResult(string $operation, array $arguments, string $idempotencyKey, Closure $default): GatewayResult
    {
        $result = $this->respond($operation, $arguments, $idempotencyKey, $default);

        return $result instanceof GatewayResult ? $result : throw self::wrongType($operation, GatewayResult::class);
    }

    /**
     * @param  list<mixed>  $arguments
     */
    private function operationResult(string $operation, array $arguments, string $idempotencyKey): OperationResult
    {
        $result = $this->respond($operation, $arguments, $idempotencyKey, fn (): OperationResult => OperationResult::succeeded(self::id($operation)));

        return $result instanceof OperationResult ? $result : throw self::wrongType($operation, OperationResult::class);
    }

    /**
     * The next scripted answer, or the default. Records the call unless it
     * was never sent.
     *
     * @param  list<mixed>  $arguments
     */
    private function respond(string $operation, array $arguments, ?string $idempotencyKey, Closure $default): mixed
    {
        $next = $this->queues[$operation] ?? [];
        $item = $next === [] ? $default : array_shift($next);
        $this->queues[$operation] = $next;

        try {
            $result = $item instanceof Closure ? $item(...$arguments) : $item;
        } catch (GatewayUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->record($operation, $arguments, $idempotencyKey);

            throw $exception;
        }

        if ($result instanceof GatewayUnavailableException) {
            throw $result;
        }

        if (! $result instanceof GatewayResult || $result->outcome !== GatewayOutcome::NotSent) {
            $this->record($operation, $arguments, $idempotencyKey);
        }

        if ($result instanceof Throwable) {
            throw $result;
        }

        return $result;
    }

    /**
     * @param  list<mixed>  $arguments
     */
    private function record(string $operation, array $arguments, ?string $idempotencyKey): void
    {
        $this->sent[] = ['operation' => $operation, 'arguments' => $arguments, 'idempotencyKey' => $idempotencyKey];
    }

    private function remember(string $merchantReference, GatewayResult $result): GatewayResult
    {
        if ($result->outcome->wasSent()) {
            $this->payments[$merchantReference] = $result;
        }

        return $result;
    }

    private function assertSentMatching(string $operation, ?Closure $callback, string $message): void
    {
        $calls = $this->sent($operation);

        Assert::assertNotEmpty($calls, $message);

        if ($callback === null) {
            return;
        }

        Assert::assertNotEmpty(
            array_filter($calls, fn (array $call): bool => $callback(...$call['arguments']) === true),
            sprintf('No [%s] call matched the expectation.', $operation),
        );
    }

    /**
     * A fake card summary. A client payload may name the `brand`,
     * `last_four`, `type` and `fingerprint` the fake reports.
     *
     * @param  array<string, mixed>|null  $payload
     */
    private static function summary(?array $payload): MethodSummary
    {
        $payload ??= [];
        $value = static fn (string $key, string $default): string => is_string($payload[$key] ?? null) ? $payload[$key] : $default;

        return new MethodSummary(
            type: $value('type', 'card'),
            brand: $value('brand', 'visa'),
            lastFour: $value('last_four', '4242'),
            expiryMonth: 12,
            expiryYear: 2030,
            funding: 'credit',
            fingerprint: $value('fingerprint', 'fake_fp_'.substr(hash('sha256', (string) json_encode($payload)), 0, 16)),
            issuerCountry: 'US',
        );
    }

    private static function id(string $prefix): string
    {
        return 'fake_'.$prefix.'_'.strtolower((string) Str::ulid());
    }

    private static function wrongType(string $operation, string $expected): LogicException
    {
        return new LogicException(sprintf('The fake gateway\'s [%s] answer must be a [%s].', $operation, $expected));
    }
}
