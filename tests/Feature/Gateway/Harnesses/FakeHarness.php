<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Feature\Gateway\Harnesses;

use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\NextAction;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeWebhookBuilder;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\NextActionType;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Testing\ConformanceHarness;
use RefactorCircus\BoxOffice\Domains\Gateway\Testing\ConformanceScenario;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * Runs the conformance scenarios against the fake driver.
 */
final class FakeHarness implements ConformanceHarness
{
    private readonly FakeGateway $gateway;

    /**
     * @var array<string, FakeWebhookBuilder>
     */
    private array $webhooks = [];

    public function __construct()
    {
        $this->gateway = new FakeGateway('fake', '', 'test', 'conformance-secret');
    }

    public function gateway(): FakeGateway
    {
        return $this->gateway;
    }

    public function arrange(ConformanceScenario $scenario): void
    {
        match ($scenario) {
            ConformanceScenario::AuthorizeRefused => $this->gateway->authorizeReturns(GatewayResult::refused('card_declined', 'The card was declined.')),
            ConformanceScenario::AuthorizeActionRequired => $this->gateway->authorizeReturns(GatewayResult::actionRequired(new NextAction(NextActionType::ThreeDsChallenge, ['token' => 'challenge']))),
            ConformanceScenario::AuthorizeUnknown => $this->gateway->authorizeReturns(GatewayResult::unknown('timeout', 504)),
            ConformanceScenario::AuthorizeNotSent => $this->gateway->authorizeReturns(GatewayUnavailableException::notSent('fake')),
            default => null,
        };
    }

    public function notification(string $merchantReference, Money $amount): Request
    {
        $key = $merchantReference.':'.$amount->minor.':'.$amount->currencyCode();
        $this->webhooks[$key] ??= $this->gateway->webhook()->paymentAuthorised($merchantReference, $amount);

        return $this->webhooks[$key]->toRequest();
    }

    public function forgedNotification(string $merchantReference, Money $amount): Request
    {
        return $this->gateway->webhook()->paymentAuthorised($merchantReference, $amount)->signedWith('not-the-secret')->toRequest();
    }
}
