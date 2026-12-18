<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Method\Actions\ApplyTokenEventAction;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Enums\TokenEventOutcome;
use RefactorCircus\BoxOffice\Domains\Method\Events\TokenEventAppliedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\TokenEventApplyingActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Tests\Fixtures\Methods\Methods;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    $this->gateway = BoxOffice::fake();
    $this->payer = user();
});

function applyTokenEvent(GatewayNotification $notification): TokenEventOutcome
{
    return app(ApplyTokenEventAction::class)->execute($notification, 'fake');
}

it('takes a new expiry and the network-token flag from an update', function (): void {
    $method = Payments::method($this->payer, ['token' => 'tok_1', 'exp_month' => 1, 'exp_year' => 2027, 'network_token' => false]);
    $reference = CustomerModel::query()->sole()->reference;

    $outcome = applyTokenEvent(Methods::tokenEvent(TokenEvent::Updated, 'tok_1', $reference, new MethodSummary(expiryMonth: 9, expiryYear: 2031, networkToken: true)));

    $method->refresh();

    expect($outcome)->toBe(TokenEventOutcome::Applied)
        ->and($method->exp_month)->toBe(9)
        ->and($method->exp_year)->toBe(2031)
        ->and($method->network_token)->toBeTrue();

    expect(applyTokenEvent(Methods::tokenEvent(TokenEvent::Updated, 'tok_1', $reference, new MethodSummary(expiryMonth: 9, expiryYear: 2031, networkToken: true))))
        ->toBe(TokenEventOutcome::Ignored);
});

it('disables the method a disabled token belongs to', function (): void {
    $method = Payments::method($this->payer, ['token' => 'tok_1']);

    expect(applyTokenEvent(Methods::tokenEvent(TokenEvent::Disabled, 'tok_1')))->toBe(TokenEventOutcome::Applied)
        ->and($method->refresh()->isDisabled())->toBeTrue()
        ->and($method->trashed())->toBeFalse()
        ->and(applyTokenEvent(Methods::tokenEvent(TokenEvent::Disabled, 'tok_1')))->toBe(TokenEventOutcome::Ignored);
});

it('marks a removed method disabled too, but never revives one', function (): void {
    $method = Payments::method($this->payer, ['token' => 'tok_1', 'exp_year' => 2027]);
    $method->delete();

    expect(applyTokenEvent(Methods::tokenEvent(TokenEvent::Updated, 'tok_1', null, new MethodSummary(expiryMonth: 1, expiryYear: 2035))))->toBe(TokenEventOutcome::Ignored)
        ->and(applyTokenEvent(Methods::tokenEvent(TokenEvent::Disabled, 'tok_1')))->toBe(TokenEventOutcome::Applied);

    $method = MethodModel::query()->withTrashed()->sole();

    expect($method->exp_year)->toBe(2027)
        ->and($method->trashed())->toBeTrue()
        ->and($method->isDisabled())->toBeTrue();
});

it('holds an event for a token no method has as unmatched', function (TokenEvent $event): void {
    Payments::method($this->payer, ['token' => 'tok_known']);

    expect(applyTokenEvent(Methods::tokenEvent($event, 'tok_unknown', 'cus_nobody', new MethodSummary)))->toBe(TokenEventOutcome::Unmatched);
})->with([TokenEvent::Created, TokenEvent::Updated, TokenEvent::Disabled]);

it('matches only the gateway scope and customer the event is for', function (): void {
    Payments::method($this->payer, ['token' => 'tok_1']);

    expect(applyTokenEvent(Methods::tokenEvent(TokenEvent::Disabled, 'tok_1', environment: 'live')))->toBe(TokenEventOutcome::Unmatched)
        ->and(applyTokenEvent(Methods::tokenEvent(TokenEvent::Disabled, 'tok_1', 'cus_someone_else')))->toBe(TokenEventOutcome::Unmatched)
        ->and(app(ApplyTokenEventAction::class)->execute(Methods::tokenEvent(TokenEvent::Disabled, 'tok_1'), 'adyen'))->toBe(TokenEventOutcome::Unmatched)
        ->and(MethodModel::query()->sole()->isDisabled())->toBeFalse();
});

it('ignores what is not a token event or has no token', function (): void {
    $notification = Methods::tokenEvent(TokenEvent::Disabled, 'tok_1');
    $payment = new GatewayNotification(EventCategory::Payment, 'AUTHORISATION', 'dedupe', true, new DateTimeImmutable, '', 'test', [], token: 'tok_1', tokenEvent: TokenEvent::Disabled);
    $noToken = new GatewayNotification(EventCategory::Token, 'token.disabled', 'dedupe-2', true, new DateTimeImmutable, '', 'test', [], tokenEvent: TokenEvent::Disabled);

    Payments::method($this->payer, ['token' => 'tok_1']);

    expect(applyTokenEvent($payment))->toBe(TokenEventOutcome::Ignored)
        ->and(applyTokenEvent($noToken))->toBe(TokenEventOutcome::Ignored)
        ->and(applyTokenEvent($notification))->toBe(TokenEventOutcome::Applied);
});

it('completes a setup that waits for its token', function (): void {
    $this->gateway->setupReturns(GatewayResult::authorised('PSP-1'));
    $setupId = Methods::setUp($this->payer, Methods::body())->assertAccepted()->assertJsonPath('data.status', 'processing')->json('data.id');
    $reference = CustomerModel::query()->sole()->reference;

    $outcome = applyTokenEvent(Methods::tokenEvent(TokenEvent::Created, 'tok_late', $reference, new MethodSummary(lastFour: '0005', expiryMonth: 4, expiryYear: 2032)));

    $setup = MethodSetupModel::query()->where('public_id', $setupId)->sole();
    $method = MethodModel::query()->sole();

    expect($outcome)->toBe(TokenEventOutcome::Applied)
        ->and($setup->status)->toBe(SetupStatus::Succeeded)
        ->and($setup->method_id)->toBe($method->id)
        ->and($method->token)->toBe('tok_late')
        ->and($method->last4)->toBe('0005')
        ->and(ConsentModel::query()->sole()->notice_version)->toBe('v3');

    $this->actingAs($this->payer)->getJson(route('box-office.method-setups.show', $setupId))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.method.id', $method->public_id);
});

it('announces the outcome without the token', function (): void {
    Event::fake([TokenEventApplyingActionEvent::class, TokenEventAppliedActionEvent::class]);
    $method = Payments::method($this->payer, ['token' => 'tok_secret_value']);

    applyTokenEvent(Methods::tokenEvent(TokenEvent::Disabled, 'tok_secret_value'));

    Event::assertDispatched(TokenEventApplyingActionEvent::class, fn (TokenEventApplyingActionEvent $event): bool => $event->gateway === 'fake' && $event->event === TokenEvent::Disabled);
    Event::assertDispatched(TokenEventAppliedActionEvent::class, fn (TokenEventAppliedActionEvent $event): bool => $event->outcome === TokenEventOutcome::Applied
        && $event->methodId === $method->public_id
        && ! str_contains(serialize($event), 'tok_secret_value'));
});
