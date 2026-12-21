<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Support;

use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RetrievesPayments;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use Throwable;

/**
 * What the gateway says about a payment, for an operator deciding a
 * recovery (D-15): only through `RetrievesPayments`, a read; a recovery
 * never calls a gateway method that changes anything. Null when the driver
 * cannot look payments up (Adyen Checkout).
 *
 * The view is `{outcome, reference, merchant_reference, failure_code}`;
 * `outcome` is `not_found` when the gateway has no such payment and
 * `lookup_failed` when the lookup threw (the error is reported).
 */
final readonly class GatewayView
{
    /**
     * Outcomes that say the gateway holds the payment.
     *
     * @var list<string>
     */
    public const array PRESENT = ['authorised', 'pending', 'action_required'];

    /**
     * Outcomes that say the gateway took no money.
     *
     * @var list<string>
     */
    public const array ABSENT = ['not_found', 'refused'];

    public function __construct(private GatewayManager $gateways) {}

    /**
     * @return array<string, mixed>|null
     */
    public function of(PaymentModel $payment): ?array
    {
        try {
            if (! $this->gateways->supports(RetrievesPayments::class, $payment->gateway)) {
                return null;
            }

            $result = $this->gateways->capability(RetrievesPayments::class, $payment->gateway)->retrieve($payment->reference ?? '', $payment->merchant_reference);
        } catch (Throwable $exception) {
            report($exception);

            return ['outcome' => 'lookup_failed', 'reference' => null, 'merchant_reference' => $payment->merchant_reference, 'failure_code' => null];
        }

        if ($result === null) {
            return ['outcome' => 'not_found', 'reference' => null, 'merchant_reference' => $payment->merchant_reference, 'failure_code' => null];
        }

        return [
            'outcome' => $result->outcome === GatewayOutcome::NotSent ? 'not_found' : $result->outcome->value,
            'reference' => $result->reference,
            'merchant_reference' => $result->merchantReference ?? $payment->merchant_reference,
            'failure_code' => $result->failureCode,
        ];
    }

    /**
     * Why the view contradicts the operator's confirmation, if it does.
     *
     * @param  array<string, mixed>|null  $view
     */
    public static function contradiction(?array $view, ?string $confirmation): ?string
    {
        $outcome = is_string($view['outcome'] ?? null) ? $view['outcome'] : null;

        return match (true) {
            $outcome === null, $confirmation === null => null,
            $confirmation === 'absent' && in_array($outcome, self::PRESENT, true) => sprintf('The gateway reports the payment as [%s], not absent.', $outcome),
            $confirmation === 'present' && in_array($outcome, self::ABSENT, true) => sprintf('The gateway reports the payment as [%s], not present.', $outcome),
            default => null,
        };
    }
}
