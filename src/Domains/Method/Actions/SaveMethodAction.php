<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Actions;

use RefactorCircus\BoxOffice\Domains\Method\Data\SaveMethodData;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSavedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSavingActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSavingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Support\Encryption\BlindIndex;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Save a gateway token as the customer's stored method, under the
 * customer's lock, once:
 *
 * - the same token (by its blind index `token_hash`) already saved returns
 *   that method, with a newer expiry, network-token flag and missing network
 *   transaction reference filled in;
 * - a token that was disabled or removed is never saved again: null;
 * - the same card or account (the gateway's fingerprint) already saved and
 *   usable returns that method;
 * - otherwise a new method is written: the token and network transaction
 *   reference encrypted, the token's blind index, what may be shown in
 *   clear, the gateway scope of the customer and the agreement.
 *
 * `wasRecentlyCreated` tells a new method from an existing one.
 */
final class SaveMethodAction extends Action
{
    public function __construct(private readonly BlindIndex $index) {}

    protected function handle(CustomerModel $customer, SaveMethodData $data): ?MethodModel
    {
        MethodSavingActionEvent::dispatch($customer->public_id, $data->type);

        try {
            $method = $this->perform($customer, $data);
        } catch (Throwable $exception) {
            MethodSavingFailedActionEvent::dispatch($exception, $customer->public_id, $data->type);

            throw $exception;
        }

        MethodSavedActionEvent::dispatch($method);

        return $method;
    }

    private function perform(CustomerModel $customer, SaveMethodData $data): ?MethodModel
    {
        return Tables::db()->transaction(function () use ($customer, $data): ?MethodModel {
            $customer = CustomerModel::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $hash = $this->index->hash($data->token);

            $sameToken = MethodModel::query()->withTrashed()
                ->where('customer_id', $customer->id)
                ->where('token_hash', $hash)
                ->first();

            if ($sameToken instanceof MethodModel) {
                return $sameToken->trashed() || $sameToken->isDisabled() ? null : $this->refresh($sameToken, $data);
            }

            $sameMethod = $data->fingerprint === null ? null : MethodModel::query()
                ->where('customer_id', $customer->id)
                ->where('fingerprint', $data->fingerprint)
                ->whereNull('disabled_at')
                ->oldest('id')
                ->first();

            if ($sameMethod instanceof MethodModel) {
                return $sameMethod;
            }

            return MethodModel::query()->create([
                'customer_id' => $customer->id,
                'payer_type' => $customer->payer_type,
                'payer_id' => $customer->payer_id,
                'gateway' => $customer->gateway,
                'merchant_account' => $customer->merchant_account,
                'environment' => $customer->environment,
                'type' => $data->type,
                'brand' => $data->brand,
                'last4' => $data->lastFour,
                'exp_month' => $data->expiryMonth,
                'exp_year' => $data->expiryYear,
                'funding' => $data->funding,
                'issuer_country' => $data->issuerCountry,
                'bank_name' => $data->bankName,
                'account_type' => $data->accountType,
                'fingerprint' => $data->fingerprint,
                'network_token' => $data->networkToken,
                'agreement' => $data->agreement,
                'token' => $data->token,
                'token_hash' => $hash,
                'network_transaction_reference' => $data->networkTransactionReference,
                'billing_address' => $data->billingAddress,
                'label' => $data->label,
            ]);
        });
    }

    /**
     * Newer facts about a token already saved.
     */
    private function refresh(MethodModel $method, SaveMethodData $data): MethodModel
    {
        if ($data->expiryMonth !== null && $data->expiryYear !== null) {
            $method->exp_month = $data->expiryMonth;
            $method->exp_year = $data->expiryYear;
        }

        $method->network_token = $method->network_token || $data->networkToken;
        $method->network_transaction_reference ??= $data->networkTransactionReference;
        $method->agreement ??= $data->agreement;
        $method->save();

        return $method;
    }
}
