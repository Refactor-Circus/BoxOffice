<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Data;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\MethodSummary;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\NextAction;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;

/**
 * A result to record on a method setup through
 * `RecordMethodSetupResultAction`: the status it proposes and what the
 * gateway said with it.
 *
 * `fromGateway()` maps a gateway's answer: `authorised` becomes
 * `succeeded` (the method is saved when a token came with it, otherwise the
 * setup waits in `processing` for the token notification); `pending` and
 * `unknown` stay `processing` (the answer arrives by webhook);
 * `action_required` becomes `requires_action`; `refused` `failed`;
 * `not_sent` `failed` with `gateway_unavailable`.
 */
final readonly class MethodSetupResult
{
    public const string GATEWAY_UNAVAILABLE = 'gateway_unavailable';

    public function __construct(
        public SetupStatus $status,
        public ?string $reference = null,
        public ?string $merchantReference = null,
        public ?string $token = null,
        public ?string $networkTransactionReference = null,
        public ?MethodSummary $method = null,
        public ?NextAction $nextAction = null,
        public ?string $failureCode = null,
    ) {}

    public static function fromGateway(GatewayResult $result): self
    {
        $status = match ($result->outcome) {
            GatewayOutcome::Authorised => SetupStatus::Succeeded,
            GatewayOutcome::Pending, GatewayOutcome::Unknown => SetupStatus::Processing,
            GatewayOutcome::ActionRequired => SetupStatus::RequiresAction,
            GatewayOutcome::Refused, GatewayOutcome::NotSent => SetupStatus::Failed,
        };

        $failureCode = match ($result->outcome) {
            GatewayOutcome::NotSent => self::GATEWAY_UNAVAILABLE,
            GatewayOutcome::Refused => $result->failureCode ?? 'refused',
            default => null,
        };

        return new self(
            status: $status,
            reference: $result->reference,
            merchantReference: $result->merchantReference,
            token: $result->token,
            networkTransactionReference: $result->networkTransactionReference,
            method: $result->method,
            nextAction: $result->nextAction,
            failureCode: $failureCode,
        );
    }

    /**
     * The gateway stored the method: its token and summary.
     */
    public static function succeeded(string $token, ?MethodSummary $method = null, ?string $reference = null): self
    {
        return new self(SetupStatus::Succeeded, $reference, token: $token, method: $method);
    }

    public static function processing(): self
    {
        return new self(SetupStatus::Processing);
    }

    public static function requiresAction(NextAction $nextAction): self
    {
        return new self(SetupStatus::RequiresAction, nextAction: $nextAction);
    }

    /**
     * Nothing reached the gateway.
     */
    public static function gatewayUnavailable(): self
    {
        return new self(SetupStatus::Failed, failureCode: self::GATEWAY_UNAVAILABLE);
    }
}
