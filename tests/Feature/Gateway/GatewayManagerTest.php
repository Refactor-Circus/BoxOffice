<?php

declare(strict_types=1);

use Illuminate\Contracts\Container\Container;
use RefactorCircus\BoxOffice\BoxOffice as BoxOfficeService;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CapturesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RetrievesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenRefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\OperationNotSupportedException;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\UnknownGatewayException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Support\Money;

it('binds the manager as a singleton behind BoxOffice::gateways()', function (): void {
    expect(app(GatewayManager::class))->toBe(app(GatewayManager::class))
        ->and(BoxOffice::gateways())->toBe(app(GatewayManager::class))
        ->and(app(BoxOfficeService::class)->gateways())->toBe(app(GatewayManager::class));
});

it('resolves the default gateway from box-office.default_gateway', function (): void {
    $gateway = BoxOffice::gateway();

    expect($gateway)->toBeInstanceOf(FakeGateway::class)
        ->and($gateway->name())->toBe('fake')
        ->and(app(GatewayManager::class)->defaultName())->toBe('fake');
});

it('resolves a gateway by name through its driver, once', function (): void {
    $manager = app(GatewayManager::class);
    $gateway = $manager->gateway('adyen');

    expect($gateway)->toBeInstanceOf(AdyenGateway::class)
        ->and($gateway->name())->toBe('adyen')
        ->and($manager->gateway('adyen'))->toBe($gateway)
        ->and($manager->names())->toBe(['adyen', 'fake']);
});

it('resolves several gateways on one driver', function (): void {
    config()->set('box-office.gateways.adyen-eu', ['driver' => 'adyen', 'merchant_account' => 'EuMerchant']);

    $gateway = app(GatewayManager::class)->gateway('adyen-eu');

    expect($gateway->name())->toBe('adyen-eu')
        ->and($gateway->scope()->account)->toBe('EuMerchant')
        ->and($gateway->scope()->environment)->toBe('test');
});

it('refuses an unknown gateway name or driver', function (): void {
    config()->set('box-office.gateways.mystery', ['driver' => 'mystery']);

    expect(fn () => app(GatewayManager::class)->gateway('nope'))->toThrow(UnknownGatewayException::class, '[nope]')
        ->and(fn () => app(GatewayManager::class)->gateway('mystery'))->toThrow(UnknownGatewayException::class, '[mystery]');
});

it('adds a driver with extend()', function (): void {
    config()->set('box-office.gateways.custom', ['driver' => 'custom', 'merchant_account' => 'Acme']);

    BoxOffice::gateways()->extend('custom', function (array $config, string $name, Container $container): FakeGateway {
        expect($container)->toBe(app());

        return FakeGateway::fromConfig($name, $config);
    });

    $gateway = BoxOffice::gateway('custom');

    expect($gateway)->toBeInstanceOf(FakeGateway::class)
        ->and($gateway->name())->toBe('custom')
        ->and($gateway->scope()->account)->toBe('Acme');
});

it('swaps every gateway for the fake with BoxOffice::fake()', function (): void {
    $fake = BoxOffice::fake();

    expect(app(GatewayManager::class)->isFaked())->toBeTrue()
        ->and(BoxOffice::gateway())->toBe($fake)
        ->and(BoxOffice::gateway('adyen'))->toBe($fake);

    app(GatewayManager::class)->forget();

    expect(BoxOffice::gateway('adyen'))->toBeInstanceOf(AdyenGateway::class);
});

it('says which capabilities a gateway offers', function (): void {
    $manager = app(GatewayManager::class);

    expect($manager->supports(CapturesPayments::class, 'adyen'))->toBeTrue()
        ->and($manager->supports(RetrievesPayments::class, 'adyen'))->toBeFalse()
        ->and($manager->supports(RetrievesPayments::class))->toBeTrue()
        ->and($manager->capability(CapturesPayments::class, 'adyen'))->toBeInstanceOf(AdyenGateway::class);

    BoxOffice::fake()->withoutCapability(CapturesPayments::class);

    expect($manager->supports(CapturesPayments::class))->toBeFalse()
        ->and(fn () => $manager->capability(CapturesPayments::class))->toThrow(OperationNotSupportedException::class);
});

it('renders operation_not_supported and gateway_unavailable as problem documents', function (): void {
    $notSupported = OperationNotSupportedException::for('adyen', RetrievesPayments::class)->render();
    $unavailable = GatewayUnavailableException::notSent('adyen')->render();

    expect($notSupported->getStatusCode())->toBe(422)
        ->and($notSupported->headers->get('Content-Type'))->toBe('application/problem+json')
        ->and(json_decode((string) $notSupported->getContent(), true))->toMatchArray([
            'type' => 'urn:box-office:problem:operation_not_supported',
            'status' => 422,
            'gateway' => 'adyen',
            'operation' => 'retrieves_payments',
        ])
        ->and($unavailable->getStatusCode())->toBe(503)
        ->and(json_decode((string) $unavailable->getContent(), true))->toMatchArray([
            'type' => 'urn:box-office:problem:gateway_unavailable',
            'title' => 'The payment gateway is unavailable.',
            'gateway' => 'adyen',
        ]);
});

it('binds shopper-safe refusal messages from the lang file', function (): void {
    $messages = app(RefusalMessages::class);

    expect($messages)->toBeInstanceOf(AdyenRefusalMessages::class)
        ->and($messages->message('6'))->toBe('This card has expired. Please use another card.')
        ->and($messages->message('20'))->toBe(__('box-office::adyen.refusals.generic'));
});

it('builds signed fake webhooks the fake gateway accepts', function (): void {
    $request = BoxOffice::fakeWebhook()->paymentAuthorised('pay_01', Money::of(500, 'USD'))->toRequest();

    expect(BoxOffice::gateway()->notifications()->parse($request))->toHaveCount(1);
});
