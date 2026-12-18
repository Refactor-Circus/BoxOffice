<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Data;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\NextAction;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;

/**
 * A result to record on a payment through `RecordPaymentResultAction`: the
 * status it proposes and what the gateway said with it.
 *
 * `fromGateway()` maps a gateway's answer: `authorised` becomes
 * `requires_capture` for manual capture and `succeeded` otherwise;
 * `pending` becomes `processing`; `action_required` `requires_action`;
 * `refused` `failed`; `unknown` `unknown`; `not_sent` `failed` with
 * `gateway_unavailable`. The named constructors serve the package's own
 * moves: `processing()` before a confirmation, `canceled()` for a void or an
 * expired session, `succeeded()` when a manual capture completes.
 */
final readonly class PaymentResult
{
    public const string GATEWAY_UNAVAILABLE = 'gateway_unavailable';

    public function __construct(
        public PaymentStatus $status,
        public ?string $reference = null,
        public ?string $merchantReference = null,
        public ?string $token = null,
        public ?string $networkTransactionReference = null,
        public ?MethodSummary $method = null,
        public ?NextAction $nextAction = null,
        public ?string $failureCode = null,
        public ?string $failureMessage = null,
        public ?string $cancellationReason = null,
    ) {}

    public static function fromGateway(GatewayResult $result, CaptureMethod $captureMethod): self
    {
        $status = match ($result->outcome) {
            GatewayOutcome::Authorised => $captureMethod === CaptureMethod::Manual ? PaymentStatus::RequiresCapture : PaymentStatus::Succeeded,
            GatewayOutcome::Pending => PaymentStatus::Processing,
            GatewayOutcome::ActionRequired => PaymentStatus::RequiresAction,
            GatewayOutcome::Refused, GatewayOutcome::NotSent => PaymentStatus::Failed,
            GatewayOutcome::Unknown => PaymentStatus::Unknown,
        };

        $notSent = $result->outcome === GatewayOutcome::NotSent;

        return new self(
            status: $status,
            reference: $result->reference,
            merchantReference: $result->merchantReference,
            token: $result->token,
            networkTransactionReference: $result->networkTransactionReference,
            method: $result->method,
            nextAction: $result->nextAction,
            failureCode: $notSent ? self::GATEWAY_UNAVAILABLE : ($status === PaymentStatus::Failed ? ($result->failureCode ?? 'refused') : $result->failureCode),
            failureMessage: $notSent ? 'The payment gateway could not be reached. Nothing was charged.' : $result->failureMessage,
        );
    }

    public static function processing(): self
    {
        return new self(PaymentStatus::Processing);
    }

    public static function requiresAction(NextAction $nextAction): self
    {
        return new self(PaymentStatus::RequiresAction, nextAction: $nextAction);
    }

    public static function succeeded(?string $reference = null): self
    {
        return new self(PaymentStatus::Succeeded, $reference);
    }

    public static function canceled(?string $reason = null): self
    {
        return new self(PaymentStatus::Canceled, cancellationReason: $reason);
    }

    public static function failed(string $code, ?string $message = null): self
    {
        return new self(PaymentStatus::Failed, failureCode: $code, failureMessage: $message);
    }

    /**
     * The payment failed because nothing reached the gateway.
     */
    public static function gatewayUnavailable(): self
    {
        return self::failed(self::GATEWAY_UNAVAILABLE, 'The payment gateway could not be reached. Nothing was charged.');
    }
}
