<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;

/**
 * A gateway's answer to an authorisation, confirmation, setup or lookup,
 * gateway-neutral.
 *
 * `reference` is the gateway's id for the payment; `token` the stored
 * method's token when one was stored (or used); `method` the displayable
 * summary; `nextAction` what the client must do for `action_required`;
 * `failureCode` and `failureMessage` (shopper-safe) explain `refused`.
 * `transient` marks an answer the gateway said may be retried with the
 * same idempotency key.
 */
final readonly class GatewayResult
{
    public function __construct(
        public GatewayOutcome $outcome,
        public ?string $reference = null,
        public ?string $merchantReference = null,
        public ?string $token = null,
        public ?string $networkTransactionReference = null,
        public ?MethodSummary $method = null,
        public ?NextAction $nextAction = null,
        public ?string $failureCode = null,
        public ?string $failureMessage = null,
        public ?int $httpStatus = null,
        public bool $transient = false,
    ) {}

    public static function authorised(?string $reference = null, ?string $merchantReference = null, ?string $token = null, ?MethodSummary $method = null, ?string $networkTransactionReference = null): self
    {
        return new self(GatewayOutcome::Authorised, $reference, $merchantReference, $token, $networkTransactionReference, $method);
    }

    public static function pending(?string $reference = null, ?string $merchantReference = null): self
    {
        return new self(GatewayOutcome::Pending, $reference, $merchantReference);
    }

    public static function actionRequired(NextAction $nextAction, ?string $reference = null, ?string $merchantReference = null): self
    {
        return new self(GatewayOutcome::ActionRequired, $reference, $merchantReference, nextAction: $nextAction);
    }

    public static function refused(?string $failureCode = null, ?string $failureMessage = null, ?string $reference = null, ?string $merchantReference = null, ?int $httpStatus = null): self
    {
        return new self(GatewayOutcome::Refused, $reference, $merchantReference, failureCode: $failureCode, failureMessage: $failureMessage, httpStatus: $httpStatus);
    }

    public static function unknown(?string $failureCode = null, ?int $httpStatus = null, bool $transient = false, ?string $reference = null, ?string $merchantReference = null): self
    {
        return new self(GatewayOutcome::Unknown, $reference, $merchantReference, failureCode: $failureCode, httpStatus: $httpStatus, transient: $transient);
    }

    public static function notSent(?string $failureCode = null): self
    {
        return new self(GatewayOutcome::NotSent, failureCode: $failureCode);
    }
}
