<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen;

use DateTimeImmutable;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CancelsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CapturesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CreatesSessions;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\DisablesTokens;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\NotificationParser;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefundsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\SetsUpMethods;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayCapabilities;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayScope;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewaySession;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\OperationResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * Adyen's Checkout API v71, called with Laravel's HTTP client (no SDK).
 *
 * Every POST carries the `Idempotency-Key` header and the API key; the
 * client follows no redirects and times out after 5 s to connect and 30 s
 * in all (configurable). Neither requests nor responses are logged here.
 * An answer Adyen marks transient is retried with the same key, backing
 * off exponentially, up to `box-office.gateway_retries` times.
 *
 * Captures, cancels and refunds are accepted with `received` and confirmed
 * only by webhook, so they answer `pending`. Checkout has no payment
 * lookup, so this driver does not implement `RetrievesPayments`: unknown
 * payments resolve by webhook or through an operator.
 */
final readonly class AdyenGateway implements CancelsPayments, CapturesPayments, CreatesSessions, DisablesTokens, Gateway, RefundsPayments, SetsUpMethods
{
    /**
     * The first retry waits this long; each further one twice as long.
     */
    private const int BACKOFF_MILLISECONDS = 200;

    /**
     * cURL errors raised before any byte of the request was sent: the
     * proxy or host could not be resolved, or the connection was refused.
     *
     * @var list<int>
     */
    private const array NEVER_SENT = [5, 6, 7];

    private AdyenResults $results;

    public function __construct(
        private string $name,
        private AdyenOptions $options,
        private HttpFactory $http,
        RefusalMessages $messages,
    ) {
        $this->results = new AdyenResults($messages);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function scope(): GatewayScope
    {
        return new GatewayScope($this->name, $this->options->merchantAccount, $this->options->effectiveEnvironment());
    }

    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities(multipleCaptures: true, partialCaptures: true, partialRefunds: true, cancelsProcessing: false, networkTokens: true);
    }

    /**
     * Adyen counts minor units as ISO 4217 does for every currency the
     * package takes.
     */
    public function minorUnits(Currency $currency): ?int
    {
        return null;
    }

    public function options(): AdyenOptions
    {
        return $this->options;
    }

    public function authorize(PaymentRequest $request, string $idempotencyKey): GatewayResult
    {
        return $this->paymentCall('/payments', AdyenPayloads::payment($request, $this->options), $idempotencyKey);
    }

    public function confirm(ConfirmRequest $request, string $idempotencyKey): GatewayResult
    {
        return $this->paymentCall('/payments/details', AdyenPayloads::details($request), $idempotencyKey);
    }

    public function setup(SetupRequest $request, string $idempotencyKey): GatewayResult
    {
        return $this->paymentCall('/payments', AdyenPayloads::setup($request, $this->options), $idempotencyKey);
    }

    public function createSession(PaymentRequest $request, string $idempotencyKey): GatewaySession
    {
        $answer = $this->post('/sessions', AdyenPayloads::session($request, $this->options), $idempotencyKey);
        $body = $answer['body'];
        $id = $body['id'] ?? null;
        $sessionData = $body['sessionData'] ?? null;

        if (! $answer['sent'] || $answer['status'] < 200 || $answer['status'] >= 300 || ! is_string($id) || ! is_string($sessionData)) {
            throw GatewayUnavailableException::failed($this->name, 'create a session');
        }

        return new GatewaySession($id, ['id' => $id, 'sessionData' => $sessionData], self::date($body['expiresAt'] ?? null));
    }

    public function capture(string $reference, Money $amount, bool $final, string $idempotencyKey): OperationResult
    {
        return $this->operationCall('/payments/'.rawurlencode($reference).'/captures', [
            'merchantAccount' => $this->options->merchantAccount,
            'amount' => AdyenPayloads::amount($amount),
            'reference' => $idempotencyKey,
        ], $idempotencyKey, 'capture the payment');
    }

    public function cancel(string $reference, string $idempotencyKey): OperationResult
    {
        return $this->operationCall('/payments/'.rawurlencode($reference).'/cancels', [
            'merchantAccount' => $this->options->merchantAccount,
            'reference' => $idempotencyKey,
        ], $idempotencyKey, 'cancel the payment');
    }

    public function refund(string $reference, Money $amount, ?string $reason, string $idempotencyKey): OperationResult
    {
        return $this->operationCall('/payments/'.rawurlencode($reference).'/refunds', array_filter([
            'merchantAccount' => $this->options->merchantAccount,
            'amount' => AdyenPayloads::amount($amount),
            'reference' => $idempotencyKey,
            'merchantRefundReason' => AdyenPayloads::refundReason($reason),
        ], fn (mixed $value): bool => $value !== null), $idempotencyKey, 'refund the payment');
    }

    public function disableToken(string $token, string $customerReference): void
    {
        try {
            $response = $this->client()
                ->withQueryParameters(['shopperReference' => $customerReference, 'merchantAccount' => $this->options->merchantAccount])
                ->delete('/storedPaymentMethods/'.rawurlencode($token));
        } catch (ConnectionException) {
            throw GatewayUnavailableException::failed($this->name, 'disable the token');
        }

        // Gone already counts as disabled.
        if (! $response->successful() && $response->status() !== 404) {
            throw GatewayUnavailableException::failed($this->name, 'disable the token');
        }
    }

    public function notifications(): NotificationParser
    {
        return new AdyenNotificationParser($this->options);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function paymentCall(string $path, array $body, string $idempotencyKey): GatewayResult
    {
        $answer = $this->post($path, $body, $idempotencyKey);

        if (! $answer['sent']) {
            return GatewayResult::notSent('connection_failed');
        }

        return $this->results->payment($answer['status'], $answer['body'], $answer['transient']);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function operationCall(string $path, array $body, string $idempotencyKey, string $operation): OperationResult
    {
        $answer = $this->post($path, $body, $idempotencyKey);

        if (! $answer['sent'] || $answer['status'] === 429) {
            throw GatewayUnavailableException::failed($this->name, $operation);
        }

        return $this->results->operation($answer['status'], $answer['body']);
    }

    /**
     * POST with the idempotency key, retrying transient answers with the
     * same key. `status` 0 means the connection failed after the request
     * may have been sent; `sent` false means it certainly was not.
     *
     * @param  array<string, mixed>  $body
     * @return array{sent: bool, status: int, body: array<array-key, mixed>, transient: bool}
     */
    private function post(string $path, array $body, string $idempotencyKey): array
    {
        $attempt = 0;

        while (true) {
            try {
                $response = $this->client()->withHeaders(['Idempotency-Key' => $idempotencyKey])->post($path, $body);
            } catch (ConnectionException $exception) {
                return ['sent' => ! self::neverSent($exception), 'status' => 0, 'body' => [], 'transient' => false];
            }

            $answer = self::answer($response);

            if (! $answer['transient'] || $attempt >= $this->options->retries) {
                return $answer;
            }

            Sleep::for(self::BACKOFF_MILLISECONDS * (2 ** $attempt))->milliseconds();
            $attempt++;
        }
    }

    /**
     * @return array{sent: bool, status: int, body: array<array-key, mixed>, transient: bool}
     */
    private static function answer(Response $response): array
    {
        $body = $response->json();
        $body = is_array($body) ? $body : [];

        return [
            'sent' => true,
            'status' => $response->status(),
            'body' => $body,
            'transient' => AdyenResults::isTransient($response->status(), $body, $response->header('transient-error')),
        ];
    }

    /**
     * @throws GatewayUnavailableException when the endpoint is misconfigured
     */
    private function client(): PendingRequest
    {
        return $this->http
            ->baseUrl($this->options->baseUrl($this->name))
            ->withHeaders(['x-API-key' => $this->options->apiKey])
            ->acceptJson()
            ->asJson()
            ->connectTimeout($this->options->connectTimeout)
            ->timeout($this->options->requestTimeout)
            ->withoutRedirecting();
    }

    /**
     * Whether a connection error happened before anything was sent: the
     * host or proxy did not resolve, the connection was refused, or the
     * connect phase timed out.
     */
    private static function neverSent(ConnectionException $exception): bool
    {
        $message = $exception->getMessage();
        $errno = preg_match('/cURL error (\d+)/', $message, $matches) === 1 ? (int) $matches[1] : null;

        if (in_array($errno, self::NEVER_SENT, true)) {
            return true;
        }

        return $errno === 28 && str_contains($message, 'Connection timed out');
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }
}
