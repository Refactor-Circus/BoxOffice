<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeWebhookBuilder;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\DisputeStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Support\Money;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * @param  Closure(): mixed  $callback
 */
function fakeWebhookStatus(Closure $callback): ?int
{
    try {
        $callback();
    } catch (HttpException $exception) {
        return $exception->getStatusCode();
    }

    return null;
}

it('builds a signed notification for each category', function (Closure $build, EventCategory $category, bool $success, ?DisputeStatus $dispute, ?TokenEvent $token): void {
    $webhook = BoxOffice::fakeWebhook();
    $build($webhook);

    $notification = BoxOffice::gateway()->notifications()->parse($webhook->toRequest())[0];

    expect($notification->category)->toBe($category)
        ->and($notification->success)->toBe($success)
        ->and($notification->disputeStatus)->toBe($dispute)
        ->and($notification->tokenEvent)->toBe($token);
})->with([
    'payment authorised' => [fn (FakeWebhookBuilder $w) => $w->paymentAuthorised('pay_01', Money::of(100, 'USD')), EventCategory::Payment, true, null, null],
    'payment refused' => [fn (FakeWebhookBuilder $w) => $w->paymentRefused('pay_01', Money::of(100, 'USD')), EventCategory::Payment, false, null, null],
    'capture' => [fn (FakeWebhookBuilder $w) => $w->captureSucceeded('psp', Money::of(100, 'USD')), EventCategory::Capture, true, null, null],
    'capture failed' => [fn (FakeWebhookBuilder $w) => $w->captureFailed('psp', Money::of(100, 'USD')), EventCategory::Capture, false, null, null],
    'cancel' => [fn (FakeWebhookBuilder $w) => $w->cancelled('psp'), EventCategory::Cancel, true, null, null],
    'refund' => [fn (FakeWebhookBuilder $w) => $w->refundSucceeded('psp', Money::of(100, 'USD')), EventCategory::Refund, true, null, null],
    'refund failed' => [fn (FakeWebhookBuilder $w) => $w->refundFailed('psp', Money::of(100, 'USD')), EventCategory::Refund, false, null, null],
    'dispute opened' => [fn (FakeWebhookBuilder $w) => $w->disputeOpened('psp', Money::of(100, 'USD'), respondBy: new DateTimeImmutable('+7 days')), EventCategory::Dispute, true, DisputeStatus::NeedsResponse, null],
    'dispute won' => [fn (FakeWebhookBuilder $w) => $w->disputeWon('psp', Money::of(100, 'USD')), EventCategory::Dispute, true, DisputeStatus::Won, null],
    'dispute lost' => [fn (FakeWebhookBuilder $w) => $w->disputeLost('psp', Money::of(100, 'USD')), EventCategory::Dispute, true, DisputeStatus::Lost, null],
    'token created' => [fn (FakeWebhookBuilder $w) => $w->tokenCreated('tok', 'cus_01', new MethodSummary(brand: 'visa', expiryMonth: 1, expiryYear: 2031)), EventCategory::Token, true, null, TokenEvent::Created],
    'token updated' => [fn (FakeWebhookBuilder $w) => $w->tokenUpdated('tok', 'cus_01'), EventCategory::Token, true, null, TokenEvent::Updated],
    'token disabled' => [fn (FakeWebhookBuilder $w) => $w->tokenDisabled('tok', 'cus_01'), EventCategory::Token, true, null, TokenEvent::Disabled],
]);

it('carries references, amounts and token details', function (): void {
    $webhook = BoxOffice::fakeWebhook()
        ->paymentAuthorised('pay_01', Money::of(1500, 'JPY'), 'psp_1', 'tok_1', 'cus_01')
        ->refundSucceeded('psp_1', Money::of(500, 'JPY'), 'pay_01', 'ref_1');

    [$payment, $refund] = BoxOffice::gateway()->notifications()->parse($webhook->toRequest());

    expect($payment)->reference->toBe('psp_1')->merchantReference->toBe('pay_01')->token->toBe('tok_1')->customerReference->toBe('cus_01')
        ->and($payment->amount?->equals(Money::of(1500, 'JPY')))->toBeTrue()
        ->and($payment->method?->lastFour)->toBe('4242')
        ->and($refund)->reference->toBe('ref_1')->originalReference->toBe('psp_1');
});

it('gives a redelivery the same dedupe key', function (): void {
    $webhook = BoxOffice::fakeWebhook()->captureSucceeded('psp', Money::of(100, 'USD'));
    $parser = BoxOffice::gateway()->notifications();

    expect($parser->parse($webhook->toRequest())[0]->dedupeKey)->toBe($parser->parse($webhook->toRequest())[0]->dedupeKey);
});

it('answers 503 without a secret, 403 on a bad signature or environment, 400 outside 1 to 100 items', function (): void {
    $gateway = BoxOffice::fake();

    expect(fakeWebhookStatus(fn () => $gateway->notifications()->parse((new FakeWebhookBuilder('s'))->cancelled('psp')->toRequest())))->toBe(503);

    $webhook = BoxOffice::fakeWebhook()->cancelled('psp');
    $parser = $gateway->notifications();

    expect(fakeWebhookStatus(fn () => $parser->parse((clone $webhook)->signedWith('wrong')->toRequest())))->toBe(403)
        ->and(fakeWebhookStatus(fn () => $parser->parse((clone $webhook)->signedWith(null)->toRequest())))->toBe(403)
        ->and(fakeWebhookStatus(fn () => $parser->parse((clone $webhook)->environment('live')->toRequest())))->toBe(403)
        ->and(fakeWebhookStatus(fn () => $parser->parse(BoxOffice::fakeWebhook()->toRequest())))->toBe(400);

    $many = BoxOffice::fakeWebhook();

    foreach (range(1, 101) as $index) {
        $many->cancelled('psp_'.$index);
    }

    expect(fakeWebhookStatus(fn () => $parser->parse($many->toRequest())))->toBe(400);
});

it('drops notifications for another account', function (): void {
    $gateway = BoxOffice::gateways()->fake(new FakeGateway('fake', 'acct_1', 'test', 'secret'));

    $webhook = $gateway->webhook()->cancelled('psp_mine')->account('acct_2')->cancelled('psp_other');

    expect(array_map(fn ($notification) => $notification->originalReference, $gateway->notifications()->parse($webhook->toRequest())))->toBe(['psp_mine']);
});

it('acknowledges with a 200', function (): void {
    expect(BoxOffice::fake()->notifications()->acknowledge()->getStatusCode())->toBe(200);
});
