<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\DisablesTokens;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Method\Contracts\MethodRemovalGuard;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodDeletedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodDeletingActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodDeletingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Remove a stored method (AC 36), after the policy allowed it:
 *
 * 1. The bound `MethodRemovalGuard` is asked with the payer's other usable
 *    methods; a refusal fails under `method`.
 * 2. Outside any transaction, while `box-office.methods.disable_on_delete`
 *    is on (default) and the method's gateway `DisablesTokens`, the token
 *    is disabled there (skipped when a token event already disabled it).
 *    Any failure leaves the method as it was and throws
 *    `GatewayUnavailableException` (503 `gateway_unavailable`), so a token
 *    that may still be charged is never forgotten.
 * 3. One transaction: the method is marked disabled (when the gateway
 *    disabled it) and soft-deleted.
 *
 * A removed or disabled token is never saved again for the customer
 * (`SaveMethodAction`) nor charged (`StoredMethods`).
 */
final class DeleteMethodAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly MethodRemovalGuard $guard,
        private readonly Repository $config,
    ) {}

    protected function handle(MethodModel $method): MethodModel
    {
        $announced = [$method->public_id];

        MethodDeletingActionEvent::dispatch(...$announced);

        try {
            $method = $this->perform($method);
        } catch (Throwable $exception) {
            MethodDeletingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        MethodDeletedActionEvent::dispatch($method);

        return $method;
    }

    private function perform(MethodModel $method): MethodModel
    {
        $payer = new Payer($method->payer_type, $method->payer_id);
        $remaining = MethodModel::query()
            ->where('payer_type', $method->payer_type)
            ->where('payer_id', $method->payer_id)
            ->whereKeyNot($method->id)
            ->whereNull('disabled_at')
            ->oldest('id')
            ->get();

        if (! $this->guard->allows($payer, $method, $remaining)) {
            throw ValidationException::withMessages(['method' => 'This payment method cannot be removed.']);
        }

        $disabled = $this->disableToken($method);

        return Tables::db()->transaction(function () use ($method, $disabled): MethodModel {
            $locked = MethodModel::query()->withTrashed()->whereKey($method->id)->lockForUpdate()->firstOrFail();

            if ($disabled && $locked->disabled_at === null) {
                $locked->disabled_at = Carbon::now();
                $locked->save();
            }

            if (! $locked->trashed()) {
                $locked->delete();
            }

            return $locked;
        });
    }

    /**
     * Disable the token at the gateway; whether it was.
     *
     * @throws GatewayUnavailableException
     */
    private function disableToken(MethodModel $method): bool
    {
        if ($method->isDisabled() || $this->config->get('box-office.methods.disable_on_delete', true) === false) {
            return false;
        }

        $gateway = $this->gateways->gateway($method->gateway);

        if (! $this->gateways->supports(DisablesTokens::class, $gateway)) {
            return false;
        }

        try {
            $this->gateways->capability(DisablesTokens::class, $gateway)->disableToken($method->token, $method->customer->reference);
        } catch (GatewayUnavailableException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw GatewayUnavailableException::failed($gateway->name(), 'disable the payment method');
        }

        return true;
    }
}
