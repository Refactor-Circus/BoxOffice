<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\Gateway\Data\BillingAddress;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\BrowserInfo;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\EnhancedData;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\EnhancedLine;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\StoredCredential;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenOptions;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenPayloads;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\StoredCredentialUsage;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\Money;

function adyenOptions(bool $sendShopperEmail = false): AdyenOptions
{
    return new AdyenOptions(apiKey: 'key', merchantAccount: 'TestMerchant', sendShopperEmail: $sendShopperEmail);
}

it('maps a new card payment from a customer', function (): void {
    $body = AdyenPayloads::payment(new PaymentRequest(
        merchantReference: 'pay_01',
        amount: Money::of(1050, 'USD'),
        methodPayload: ['type' => 'scheme', 'encryptedCardNumber' => 'adyenjs_...'],
        returnUrl: 'https://shop.example/return?payment=pay_01',
        browserInfo: new BrowserInfo('Mozilla/5.0', 'text/html', 'en-US', 24, 900, 1440, -60),
        billingAddress: new BillingAddress('1 Main St', 'Springfield', '12345', 'US', 'Apt 2', 'IL'),
        email: 'payer@example.com',
        ipAddress: '203.0.113.9',
    ), adyenOptions());

    expect($body)->toMatchArray([
        'merchantAccount' => 'TestMerchant',
        'amount' => ['value' => 1050, 'currency' => 'USD'],
        'reference' => 'pay_01',
        'channel' => 'Web',
        'shopperInteraction' => 'Ecommerce',
        'paymentMethod' => ['type' => 'scheme', 'encryptedCardNumber' => 'adyenjs_...'],
        'returnUrl' => 'https://shop.example/return?payment=pay_01',
        'shopperIP' => '203.0.113.9',
        'billingAddress' => ['street' => '1 Main St', 'houseNumberOrName' => 'Apt 2', 'city' => 'Springfield', 'stateOrProvince' => 'IL', 'postalCode' => '12345', 'country' => 'US'],
    ])
        ->and($body['browserInfo'])->toMatchArray(['userAgent' => 'Mozilla/5.0', 'acceptHeader' => 'text/html', 'colorDepth' => 24, 'timeZoneOffset' => -60, 'javaEnabled' => false])
        ->and($body)->not->toHaveKeys(['shopperEmail', 'storePaymentMethod', 'recurringProcessingModel', 'shopperReference', 'additionalData']);
});

it('sends the shopper email only when configured to', function (): void {
    $request = new PaymentRequest('pay_01', Money::of(100, 'USD'), ['type' => 'scheme'], email: 'payer@example.com');

    expect(AdyenPayloads::payment($request, adyenOptions(sendShopperEmail: true)))->toHaveKey('shopperEmail', 'payer@example.com')
        ->and(AdyenPayloads::payment($request, adyenOptions()))->not->toHaveKey('shopperEmail');
});

it('asks for manual capture', function (): void {
    $body = AdyenPayloads::payment(new PaymentRequest('pay_01', Money::of(100, 'USD'), ['type' => 'scheme'], captureMethod: CaptureMethod::Manual), adyenOptions());

    expect($body['additionalData'])->toBe(['manualCapture' => 'true']);
});

it('stores the method for later use under the agreement', function (Agreement $agreement, string $model): void {
    $body = AdyenPayloads::payment(new PaymentRequest(
        'pay_01',
        Money::of(100, 'USD'),
        ['type' => 'scheme'],
        customerReference: 'cus_01',
        setupFutureUsage: SetupFutureUsage::OffSession,
        storedCredential: new StoredCredential(Initiator::Customer, StoredCredentialUsage::First, $agreement),
    ), adyenOptions());

    expect($body)->toMatchArray([
        'storePaymentMethod' => true,
        'shopperReference' => 'cus_01',
        'shopperInteraction' => 'Ecommerce',
        'recurringProcessingModel' => $model,
    ]);
})->with([
    [Agreement::CardOnFile, 'CardOnFile'],
    [Agreement::Subscription, 'Subscription'],
    [Agreement::Unscheduled, 'UnscheduledCardOnFile'],
]);

it('pays with a stored method in a customer-initiated payment', function (): void {
    $body = AdyenPayloads::payment(new PaymentRequest(
        'pay_01',
        Money::of(100, 'USD'),
        token: 'M5N7TQ4TG5PFWR50',
        customerReference: 'cus_01',
        storedCredential: new StoredCredential(Initiator::Customer, StoredCredentialUsage::Subsequent, Agreement::CardOnFile, 'NTR-1'),
    ), adyenOptions());

    expect($body)->toMatchArray([
        'paymentMethod' => ['type' => 'scheme', 'storedPaymentMethodId' => 'M5N7TQ4TG5PFWR50'],
        'shopperReference' => 'cus_01',
        'shopperInteraction' => 'Ecommerce',
        'recurringProcessingModel' => 'CardOnFile',
    ])->and($body)->not->toHaveKey('additionalData');
});

it('marks a subsequent merchant-initiated payment and sends the network transaction reference', function (): void {
    $body = AdyenPayloads::payment(new PaymentRequest(
        'pay_01',
        Money::of(100, 'USD'),
        token: 'M5N7TQ4TG5PFWR50',
        customerReference: 'cus_01',
        storedCredential: new StoredCredential(Initiator::Merchant, StoredCredentialUsage::Subsequent, Agreement::Subscription, 'NTR-1'),
    ), adyenOptions());

    expect($body)->toMatchArray([
        'shopperInteraction' => 'ContAuth',
        'recurringProcessingModel' => 'Subscription',
        'additionalData' => ['networkTxReference' => 'NTR-1'],
    ]);
});

it('sends level 2 and 3 data when every line is whole minor units', function (): void {
    $data = new EnhancedData(
        customerReference: 'PO-77',
        tax: Money::of(80, 'USD'),
        destinationPostalCode: '12345',
        orderDate: new DateTimeImmutable('2026-12-18'),
        lines: [new EnhancedLine('Widget', 3, Money::of(900, 'USD'), productCode: 'W-1', unitOfMeasure: 'EA')],
    );

    $body = AdyenPayloads::payment(new PaymentRequest('pay_01', Money::of(980, 'USD'), ['type' => 'scheme'], enhancedData: $data), adyenOptions());

    expect($body['additionalData'])->toBe([
        'enhancedSchemeData.customerReference' => 'PO-77',
        'enhancedSchemeData.totalTaxAmount' => '80',
        'enhancedSchemeData.destinationPostalCode' => '12345',
        'enhancedSchemeData.orderDate' => '181226',
        'enhancedSchemeData.itemDetailLine1.description' => 'Widget',
        'enhancedSchemeData.itemDetailLine1.productCode' => 'W-1',
        'enhancedSchemeData.itemDetailLine1.quantity' => '3',
        'enhancedSchemeData.itemDetailLine1.unitOfMeasure' => 'EA',
        'enhancedSchemeData.itemDetailLine1.unitPrice' => '300',
        'enhancedSchemeData.itemDetailLine1.totalAmount' => '900',
    ]);
});

it('drops the enhanced data as a whole when a line is not whole minor units', function (): void {
    $data = new EnhancedData(customerReference: 'PO-77', lines: [
        new EnhancedLine('Widget', 2, Money::of(200, 'USD')),
        new EnhancedLine('Gadget', 3, Money::of(1000, 'USD')),
    ]);

    $body = AdyenPayloads::payment(new PaymentRequest('pay_01', Money::of(1200, 'USD'), ['type' => 'scheme'], enhancedData: $data), adyenOptions());

    expect($body)->not->toHaveKey('additionalData');
});

it('sets up a method with a zero-amount authorisation that stores it', function (): void {
    $body = AdyenPayloads::setup(new SetupRequest('seti_01', 'cus_01', Currency::of('EUR'), ['type' => 'scheme'], Agreement::Unscheduled), adyenOptions());

    expect($body)->toMatchArray([
        'amount' => ['value' => 0, 'currency' => 'EUR'],
        'reference' => 'seti_01',
        'shopperReference' => 'cus_01',
        'storePaymentMethod' => true,
        'shopperInteraction' => 'Ecommerce',
        'recurringProcessingModel' => 'UnscheduledCardOnFile',
    ]);
});

it('allow-lists the client SDK result sent to /payments/details', function (): void {
    expect(AdyenPayloads::details(new ConfirmRequest('pay_01', ['details' => ['threeDSResult' => 'abc'], 'paymentData' => 'pd', 'merchantAccount' => 'Other', 'amount' => 1])))
        ->toBe(['details' => ['threeDSResult' => 'abc'], 'paymentData' => 'pd']);
});

it('leaves the method and browser out of a session', function (): void {
    $body = AdyenPayloads::session(new PaymentRequest('pay_01', Money::of(100, 'USD'), ['type' => 'scheme'], returnUrl: 'https://shop.example/r', browserInfo: new BrowserInfo('ua', 'accept'), ipAddress: '203.0.113.9'), adyenOptions());

    expect($body)->not->toHaveKeys(['paymentMethod', 'browserInfo', 'shopperIP'])
        ->and($body['returnUrl'])->toBe('https://shop.example/r');
});

it('maps refund reasons', function (): void {
    expect(AdyenPayloads::refundReason('duplicate'))->toBe('DUPLICATE')
        ->and(AdyenPayloads::refundReason('fraudulent'))->toBe('FRAUD')
        ->and(AdyenPayloads::refundReason('requested_by_customer'))->toBe('CUSTOMER REQUEST')
        ->and(AdyenPayloads::refundReason('other'))->toBe('OTHER')
        ->and(AdyenPayloads::refundReason(null))->toBeNull();
});

it('caps metadata at Adyen\'s limits', function (): void {
    $metadata = [];

    foreach (range(1, 25) as $index) {
        $metadata['key'.$index] = str_repeat('x', 100);
    }

    $body = AdyenPayloads::payment(new PaymentRequest('pay_01', Money::of(100, 'USD'), ['type' => 'scheme'], metadata: $metadata), adyenOptions());

    expect($body['metadata'])->toHaveCount(20)
        ->and(strlen($body['metadata']['key1']))->toBe(80);
});
