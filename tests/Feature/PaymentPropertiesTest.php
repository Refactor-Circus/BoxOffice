<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Database\Factories\DisputeFactory;
use RefactorCircus\BoxOffice\Database\Factories\MethodFactory;
use RefactorCircus\BoxOffice\Database\Factories\PaymentFactory;
use RefactorCircus\BoxOffice\Database\Factories\RefundFactory;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodDeletedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSavedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ReceiptData;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeOpenedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Analytics\PaymentProperties;

function analyticsReceipt(PaymentModel $payment, ?string $brand): ReceiptData
{
    return new ReceiptData(
        paymentId: $payment->public_id,
        merchantReference: $payment->merchant_reference,
        payableType: $payment->payable_type,
        amount: $payment->money(),
        amountCaptured: $payment->money(),
        lines: [],
        methodType: 'card',
        methodBrand: $brand,
        methodLastFour: '4242',
        reference: 'gw-1',
        paidAt: null,
    );
}

it('gives a payment\'s id, payable type, method type, brand, amount, currency and gateway', function (): void {
    $payment = PaymentFactory::new()->amount(1250, 'USD')->status(PaymentStatus::Succeeded)->create(['method_type' => 'card']);

    $properties = (new PaymentProperties)(new PaymentSucceededActionEvent(PaymentSnapshot::of($payment), analyticsReceipt($payment, 'visa')));

    expect($properties)->toBe([
        'payment_id' => $payment->public_id,
        'payable_type' => $payment->payable_type,
        'method_type' => 'card',
        'brand' => 'visa',
        'amount' => 1250,
        'currency' => 'USD',
        'gateway' => $payment->gateway,
    ]);
});

it('gives a failed payment without a brand', function (): void {
    $payment = PaymentFactory::new()->amount(500, 'JPY')->status(PaymentStatus::Failed)->create();

    expect((new PaymentProperties)(new PaymentFailedActionEvent(PaymentSnapshot::of($payment))))
        ->toMatchArray(['payment_id' => $payment->public_id, 'brand' => null, 'amount' => 500, 'currency' => 'JPY']);
});

it('gives a refund\'s and a dispute\'s own id and amount', function (): void {
    $payment = PaymentFactory::new()->amount(1000, 'USD')->status(PaymentStatus::Succeeded)->create();
    $refund = RefundFactory::new()->create(['payment_id' => $payment->id, 'amount_minor' => 300, 'currency' => 'USD']);
    $dispute = DisputeFactory::new()->create(['payment_id' => $payment->id, 'amount_minor' => 1000, 'currency' => 'USD']);

    $refunded = (new PaymentProperties)->refund(new RefundSucceededActionEvent($refund, PaymentSnapshot::of($payment), analyticsReceipt($payment, 'mc')));
    $disputed = (new PaymentProperties)->dispute(new DisputeOpenedActionEvent($dispute, PaymentSnapshot::of($payment)));

    expect($refunded)->toMatchArray(['refund_id' => $refund->public_id, 'payment_id' => $payment->public_id, 'brand' => 'mc', 'amount' => 300])
        ->and($disputed)->toMatchArray(['dispute_id' => $dispute->public_id, 'payment_id' => $payment->public_id, 'amount' => 1000]);
});

it('gives a stored method\'s id, type, brand and gateway, and never its token', function (): void {
    $method = MethodFactory::new()->create(['brand' => 'visa']);

    $saved = (new PaymentProperties)->method(new MethodSavedActionEvent($method));

    expect($saved)->toBe(['method_id' => $method->public_id, 'method_type' => $method->type, 'brand' => 'visa', 'gateway' => $method->gateway])
        ->and((new PaymentProperties)->method(new MethodDeletedActionEvent($method)))->toBe($saved)
        ->and((new PaymentProperties)->method(new MethodSavedActionEvent(null)))->toBe([]);
});
