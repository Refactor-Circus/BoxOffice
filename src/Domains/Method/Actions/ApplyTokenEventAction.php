<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\TokenEvent;
use RefactorCircus\BoxOffice\Domains\Method\Data\MethodSetupResult;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Enums\TokenEventOutcome;
use RefactorCircus\BoxOffice\Domains\Method\Events\TokenEventAppliedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\TokenEventApplyingActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\TokenEventApplyingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Apply a token lifecycle notification (AC 38) to the stored methods of the
 * gateway scope it came from (`$gateway` is the configured gateway name the
 * webhook arrived for; the notification gives the account and
 * environment). The method is found by the token's blind index, and by the
 * customer reference when the notification carries one:
 *
 * - `disabled`: the method is marked disabled (`disabled_at`), removed or
 *   not; it is never charged or saved again;
 * - `created` / `updated`: a usable method takes the new expiry and
 *   network-token flag; a removed or disabled one is left alone (never
 *   revived): `ignored`;
 * - `created` for a token no method has completes the customer's latest
 *   setup still `processing` (a gateway that gives the token only by
 *   notification);
 * - anything else for an unknown token is `unmatched`: the webhook inbox
 *   holds the event and ages it to `requires_reconciliation`.
 *
 * Not a token notification, or one without a token: `ignored`.
 */
final class ApplyTokenEventAction extends Action
{
    public function __construct(
        private readonly BlindIndex $index,
        private readonly RecordMethodSetupResultAction $recordSetupResult,
    ) {}

    protected function handle(GatewayNotification $notification, string $gateway): TokenEventOutcome
    {
        TokenEventApplyingActionEvent::dispatch($gateway, $notification->tokenEvent);

        try {
            [$outcome, $methodId] = $this->perform($notification, $gateway);
        } catch (Throwable $exception) {
            TokenEventApplyingFailedActionEvent::dispatch($exception, $gateway, $notification->tokenEvent);

            throw $exception;
        }

        TokenEventAppliedActionEvent::dispatch($gateway, $outcome, $methodId);

        return $outcome;
    }

    /**
     * @return array{0: TokenEventOutcome, 1: string|null}
     */
    private function perform(GatewayNotification $notification, string $gateway): array
    {
        $event = $notification->tokenEvent;
        $token = $notification->token;

        if ($notification->category !== EventCategory::Token || ! $event instanceof TokenEvent || $token === null || $token === '') {
            return [TokenEventOutcome::Ignored, null];
        }

        $methods = $this->methods($notification, $gateway, $token);

        if ($methods === []) {
            return $event === TokenEvent::Created ? $this->completeSetup($notification, $gateway, $token) : [TokenEventOutcome::Unmatched, null];
        }

        return Tables::db()->transaction(function () use ($methods, $notification, $event): array {
            $applied = null;

            foreach ($methods as $method) {
                $locked = MethodModel::query()->withTrashed()->whereKey($method->id)->lockForUpdate()->firstOrFail();

                if ($this->apply($locked, $event, $notification)) {
                    $applied ??= $locked->public_id;
                }
            }

            return $applied === null ? [TokenEventOutcome::Ignored, null] : [TokenEventOutcome::Applied, $applied];
        });
    }

    /**
     * The stored methods with this token in the gateway scope, removed ones
     * included.
     *
     * @return list<MethodModel>
     */
    private function methods(GatewayNotification $notification, string $gateway, string $token): array
    {
        return array_values(MethodModel::query()->withTrashed()
            ->where('token_hash', $this->index->hash($token))
            ->where('gateway', $gateway)
            ->where('merchant_account', $notification->account)
            ->where('environment', $notification->environment)
            ->when($notification->customerReference !== null, fn (Builder $query): Builder => $query->whereHas(
                'customer',
                fn (Builder $customer): Builder => $customer->where('reference', $notification->customerReference),
            ))
            ->oldest('id')
            ->get()
            ->all());
    }

    /**
     * Whether the event changed the method.
     */
    private function apply(MethodModel $method, TokenEvent $event, GatewayNotification $notification): bool
    {
        if ($event === TokenEvent::Disabled) {
            if ($method->disabled_at !== null) {
                return false;
            }

            $method->disabled_at = Carbon::now();
            $method->save();

            return true;
        }

        $summary = $notification->method;

        if ($method->trashed() || $method->isDisabled() || $summary === null) {
            return false;
        }

        if ($summary->expiryMonth !== null && $summary->expiryYear !== null) {
            $method->exp_month = $summary->expiryMonth;
            $method->exp_year = $summary->expiryYear;
        }

        $method->network_token = $event === TokenEvent::Updated ? $summary->networkToken : ($method->network_token || $summary->networkToken);

        if (! $method->isDirty()) {
            return false;
        }

        $method->save();

        return true;
    }

    /**
     * A `created` token for no stored method: the customer's latest setup
     * still waiting for its token gets it.
     *
     * @return array{0: TokenEventOutcome, 1: string|null}
     */
    private function completeSetup(GatewayNotification $notification, string $gateway, string $token): array
    {
        $customer = $notification->customerReference === null ? null : CustomerModel::query()
            ->where('reference', $notification->customerReference)
            ->where('gateway', $gateway)
            ->where('merchant_account', $notification->account)
            ->where('environment', $notification->environment)
            ->first();

        $setup = $customer === null ? null : MethodSetupModel::query()
            ->where('customer_id', $customer->id)
            ->where('status', SetupStatus::Processing)
            ->latest('id')
            ->first();

        if (! $setup instanceof MethodSetupModel) {
            return [TokenEventOutcome::Unmatched, null];
        }

        $setup = $this->recordSetupResult->execute($setup, MethodSetupResult::succeeded($token, $notification->method, $notification->reference));
        $method = $setup->method_id === null ? null : $setup->method()->first();

        // No method: the token was disabled or removed before, and stays so.
        return $method instanceof MethodModel ? [TokenEventOutcome::Applied, $method->public_id] : [TokenEventOutcome::Ignored, null];
    }
}
