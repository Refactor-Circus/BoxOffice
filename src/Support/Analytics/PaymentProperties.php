<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Analytics;

use RefactorCircus\BoxOffice\Domains\Method\Events\MethodDeletedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSavedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeOpenedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundSucceededActionEvent;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * Analytics properties of BoxOffice's outcome events, for a host that
 * tracks them (Spotlight's `spotlight.events` resolvers, AC 67): the public
 * id, payable type, method type, brand, amount (minor units), currency and
 * gateway. Never an email, an address, a token or a payload. BoxOffice
 * names no analytics package: this class only reads its own events.
 *
 *     PaymentSucceededActionEvent::class => ['as' => 'Payment Succeeded', 'properties' => PaymentProperties::class],
 *     RefundSucceededActionEvent::class => ['as' => 'Refund Succeeded', 'properties' => [PaymentProperties::class, 'refund']],
 */
final class PaymentProperties
{
    /**
     * A payment's outcome: succeeded (with its receipt's brand) or failed.
     *
     * @return array{payment_id: string, payable_type: string, method_type: string|null, brand: string|null, amount: int, currency: string, gateway: string}
     */
    public function __invoke(PaymentSucceededActionEvent|PaymentFailedActionEvent $event): array
    {
        $brand = $event instanceof PaymentSucceededActionEvent ? $event->receipt->methodBrand : null;

        return $this->payment($event->payment, $brand, $event->payment->amount);
    }

    /**
     * A refund that succeeded: the refund's own id and amount.
     *
     * @return array{refund_id: string, payment_id: string, payable_type: string, method_type: string|null, brand: string|null, amount: int, currency: string, gateway: string}
     */
    public function refund(RefundSucceededActionEvent $event): array
    {
        return ['refund_id' => $event->refund->public_id] + $this->payment($event->payment, $event->receipt->methodBrand, $event->refund->money());
    }

    /**
     * A dispute opened against a payment: the dispute's id and amount.
     *
     * @return array{dispute_id: string, payment_id: string, payable_type: string, method_type: string|null, brand: string|null, amount: int, currency: string, gateway: string}
     */
    public function dispute(DisputeOpenedActionEvent $event): array
    {
        return ['dispute_id' => $event->dispute->public_id] + $this->payment($event->payment, null, $event->dispute->money());
    }

    /**
     * A stored method saved or removed (no amount: none was taken).
     *
     * @return array{method_id: string, method_type: string, brand: string|null, gateway: string}|array{}
     */
    public function method(MethodSavedActionEvent|MethodDeletedActionEvent $event): array
    {
        $method = $event->method;

        if (! $method instanceof MethodModel) {
            return [];
        }

        return [
            'method_id' => $method->public_id,
            'method_type' => $method->type,
            'brand' => $method->brand,
            'gateway' => $method->gateway,
        ];
    }

    /**
     * @return array{payment_id: string, payable_type: string, method_type: string|null, brand: string|null, amount: int, currency: string, gateway: string}
     */
    private function payment(PaymentSnapshot $payment, ?string $brand, Money $amount): array
    {
        return [
            'payment_id' => $payment->id,
            'payable_type' => $payment->payableType,
            'method_type' => $payment->methodType,
            'brand' => $brand,
            'amount' => $amount->minor,
            'currency' => $amount->currencyCode(),
            'gateway' => $payment->gateway,
        ];
    }
}
