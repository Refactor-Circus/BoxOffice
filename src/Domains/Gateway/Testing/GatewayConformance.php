<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Testing;

use Closure;
use PHPUnit\Framework\Assert;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CancelsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CapturesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CreatesSessions;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\DisablesTokens;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefundsPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\SetsUpMethods;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\OperationStatus;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\Money;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The scenarios every gateway driver must pass, so a third-party driver
 * can prove it behaves as the shipped ones do. Give it a harness for the
 * driver and run each scenario as its own test:
 *
 *     it('conforms', function (string $scenario): void {
 *         GatewayConformance::run(new MyDriverHarness, $scenario);
 *     })->with(GatewayConformance::names());
 *
 * A scenario for a capability the driver does not implement is skipped.
 */
final class GatewayConformance
{
    public const string MERCHANT_REFERENCE = 'pay_01conformance';

    public const string IDEMPOTENCY_KEY = 'pay_01conformance';

    /**
     * The scenario names, for a Pest dataset.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(fn (ConformanceScenario $scenario): string => $scenario->value, ConformanceScenario::cases());
    }

    public static function run(ConformanceHarness $harness, string|ConformanceScenario $scenario): void
    {
        $scenario = $scenario instanceof ConformanceScenario ? $scenario : ConformanceScenario::from($scenario);

        self::scenarios()[$scenario->value]($harness, $scenario);
    }

    /**
     * Each scenario by name.
     *
     * @return array<string, Closure(ConformanceHarness, ConformanceScenario): void>
     */
    public static function scenarios(): array
    {
        return [
            ConformanceScenario::AuthorizeAuthorised->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $result = self::authorize($harness, $scenario);

                Assert::assertSame(GatewayOutcome::Authorised, $result->outcome);
                Assert::assertNotEmpty($result->reference, 'An authorised payment has a gateway reference.');
                Assert::assertNotNull($result->method, 'An authorised card payment reports a method summary.');
                Assert::assertTrue($result->method->lastFour === null || preg_match('/^\d{4}$/', $result->method->lastFour) === 1, 'Only the last four digits are reported.');
            },
            ConformanceScenario::AuthorizeRefused->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $result = self::authorize($harness, $scenario);

                Assert::assertSame(GatewayOutcome::Refused, $result->outcome);
                Assert::assertNotEmpty($result->failureCode, 'A refusal has a code.');
                Assert::assertNotEmpty($result->failureMessage, 'A refusal has a shopper-safe message.');
            },
            ConformanceScenario::AuthorizeActionRequired->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $result = self::authorize($harness, $scenario);

                Assert::assertSame(GatewayOutcome::ActionRequired, $result->outcome);
                Assert::assertNotNull($result->nextAction, 'An action-required result says what to do.');
                Assert::assertNotEmpty($result->nextAction->clientPayload, 'The next action carries the client payload.');
            },
            ConformanceScenario::AuthorizeUnknown->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                Assert::assertSame(GatewayOutcome::Unknown, self::authorize($harness, $scenario)->outcome);
            },
            ConformanceScenario::AuthorizeNotSent->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                try {
                    $outcome = self::authorize($harness, $scenario)->outcome;
                } catch (GatewayUnavailableException) {
                    $outcome = GatewayOutcome::NotSent;
                }

                Assert::assertSame(GatewayOutcome::NotSent, $outcome);
            },
            ConformanceScenario::Confirm->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $harness->arrange($scenario);

                $result = $harness->gateway()->confirm(new ConfirmRequest(self::MERCHANT_REFERENCE, ['details' => ['result' => 'conformance']]), self::IDEMPOTENCY_KEY.':confirm');

                Assert::assertSame(GatewayOutcome::Authorised, $result->outcome);
            },
            ConformanceScenario::CapturePartial->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $gateway = self::capability($harness, CapturesPayments::class);
                $harness->arrange($scenario);

                $result = $gateway->capture('conformance-reference', Money::of(400, 'USD'), false, 'cap_01conformance');

                Assert::assertContains($result->status, [OperationStatus::Pending, OperationStatus::Succeeded]);
                Assert::assertNotEmpty($result->reference, 'An accepted capture has a gateway reference.');
            },
            ConformanceScenario::Cancel->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $gateway = self::capability($harness, CancelsPayments::class);
                $harness->arrange($scenario);

                $result = $gateway->cancel('conformance-reference', self::IDEMPOTENCY_KEY.':cancel');

                Assert::assertContains($result->status, [OperationStatus::Pending, OperationStatus::Succeeded]);
            },
            ConformanceScenario::Refund->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $gateway = self::capability($harness, RefundsPayments::class);
                $harness->arrange($scenario);

                $result = $gateway->refund('conformance-reference', Money::of(250, 'USD'), 'requested_by_customer', 're_01conformance');

                Assert::assertContains($result->status, [OperationStatus::Pending, OperationStatus::Succeeded]);
                Assert::assertNotEmpty($result->reference, 'An accepted refund has a gateway reference.');
            },
            ConformanceScenario::Setup->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $gateway = self::capability($harness, SetsUpMethods::class);
                $harness->arrange($scenario);

                $result = $gateway->setup(new SetupRequest('seti_01conformance', 'cus_01conformance', Currency::of('USD'), self::methodPayload()), 'seti_01conformance');

                Assert::assertSame(GatewayOutcome::Authorised, $result->outcome);
                Assert::assertNotEmpty($result->token, 'A successful setup returns a token.');
            },
            ConformanceScenario::Session->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $gateway = self::capability($harness, CreatesSessions::class);
                $harness->arrange($scenario);

                $session = $gateway->createSession(self::paymentRequest(returnUrl: 'https://shop.example/return'), self::IDEMPOTENCY_KEY);

                Assert::assertNotEmpty($session->reference);
                Assert::assertNotEmpty($session->clientPayload);
            },
            ConformanceScenario::DisableToken->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $gateway = self::capability($harness, DisablesTokens::class);
                $harness->arrange($scenario);

                $disabled = false;

                try {
                    $gateway->disableToken('conformance-token', 'cus_01conformance');
                    $disabled = true;
                } catch (GatewayUnavailableException) {
                    // Reported below.
                }

                Assert::assertTrue($disabled, 'The token could not be disabled.');
            },
            ConformanceScenario::Notification->value => function (ConformanceHarness $harness, ConformanceScenario $scenario): void {
                $harness->arrange($scenario);
                $parser = $harness->gateway()->notifications();
                $amount = Money::of(1000, 'USD');

                $notifications = $parser->parse($harness->notification(self::MERCHANT_REFERENCE, $amount));
                $again = $parser->parse($harness->notification(self::MERCHANT_REFERENCE, $amount));

                Assert::assertCount(1, $notifications);
                Assert::assertSame(EventCategory::Payment, $notifications[0]->category);
                Assert::assertTrue($notifications[0]->success);
                Assert::assertSame(self::MERCHANT_REFERENCE, $notifications[0]->merchantReference);
                Assert::assertTrue($notifications[0]->amount?->equals($amount) === true, 'The notification carries the amount.');
                Assert::assertNotEmpty($notifications[0]->dedupeKey);
                Assert::assertCount(1, $again);
                Assert::assertSame($notifications[0]->dedupeKey, $again[0]->dedupeKey, 'A redelivery has the same dedupe key.');

                $acknowledgement = $parser->acknowledge();
                Assert::assertGreaterThanOrEqual(200, $acknowledgement->getStatusCode());
                Assert::assertLessThan(300, $acknowledgement->getStatusCode());

                try {
                    $parser->parse($harness->forgedNotification(self::MERCHANT_REFERENCE, $amount));
                    Assert::fail('A forged notification was accepted.');
                } catch (HttpException $exception) {
                    Assert::assertSame(403, $exception->getStatusCode());
                }
            },
        ];
    }

    /**
     * The payment every authorisation scenario sends.
     */
    public static function paymentRequest(?string $returnUrl = null): PaymentRequest
    {
        return new PaymentRequest(
            merchantReference: self::MERCHANT_REFERENCE,
            amount: Money::of(1000, 'USD'),
            methodPayload: self::methodPayload(),
            customerReference: 'cus_01conformance',
            setupFutureUsage: SetupFutureUsage::None,
            returnUrl: $returnUrl ?? 'https://shop.example/return',
        );
    }

    /**
     * A client SDK payload, as a driver's hosted fields would produce.
     *
     * @return array<string, mixed>
     */
    public static function methodPayload(): array
    {
        return ['type' => 'scheme', 'client_payload' => 'conformance'];
    }

    private static function authorize(ConformanceHarness $harness, ConformanceScenario $scenario): GatewayResult
    {
        $harness->arrange($scenario);

        return $harness->gateway()->authorize(self::paymentRequest(), self::IDEMPOTENCY_KEY);
    }

    /**
     * The gateway as a capability, or skip the scenario.
     *
     * @template TCapability of object
     *
     * @param  class-string<TCapability>  $capability
     * @return TCapability&Gateway
     */
    private static function capability(ConformanceHarness $harness, string $capability): object
    {
        $gateway = $harness->gateway();

        if (! $gateway instanceof $capability || $gateway->capabilities()->withholds($capability)) {
            Assert::markTestSkipped(sprintf('The [%s] gateway does not implement [%s].', $gateway->name(), $capability));
        }

        return $gateway;
    }
}
