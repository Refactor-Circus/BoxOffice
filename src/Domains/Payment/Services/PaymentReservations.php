<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Services;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\BillingAddress;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\BrowserInfo;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\StoredCredential;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payable\Contracts\Payable;
use RefactorCircus\BoxOffice\Domains\Payable\Data\PreparedPayable;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Support\GatewayAmounts;
use RefactorCircus\BoxOffice\Domains\Payment\Support\StoredMethods;
use RefactorCircus\BoxOffice\Support\Tables;

/**
 * What creating a payment and creating a payment session share: pricing the
 * payable and checking it against the gateway, then reserving it in one
 * transaction, and building the gateway request.
 *
 * `reserve()` takes the locks in the package's order (the payer's customer
 * row, then the stored method), inserts the payment, its lines and one claim
 * per line (`insertOrIgnore` on the unique (payable type, claim scope, key)
 * index: a claim another payment holds fails the whole reservation under
 * `payable` with the payable's own message), and calls `Payable::reserve()`.
 */
final class PaymentReservations
{
    public function __construct(private readonly Repository $config) {}

    /**
     * The payment already made with this request key (AC 16), with its
     * lines.
     */
    public function existing(string $requestKey): ?PaymentModel
    {
        return PaymentModel::query()->where('request_key', $requestKey)->with('lines')->first();
    }

    /**
     * Price the selection and check it can be paid through the gateway: the
     * currency is accepted there (`box-office.currencies`), the gateway can
     * express the amount, the stored method's type is allowed, and a
     * merchant reference the payable chose is not taken.
     *
     * @param  array<array-key, mixed>  $input
     */
    public function prepare(Payable $payable, Payer $payer, array $input, Gateway $gateway, ?MethodModel $method): PreparedPayable
    {
        $prepared = $payable->prepare($payer, $input);
        $currency = $prepared->total->currencyCode();

        if (! $this->acceptsCurrency($gateway, $currency)) {
            throw ValidationException::withMessages(['payable' => sprintf('Payments in %s are not accepted.', $currency)]);
        }

        GatewayAmounts::toGateway($prepared->total, $gateway);

        if ($method instanceof MethodModel && ! $prepared->allowsMethodType($method->type)) {
            throw ValidationException::withMessages([StoredMethods::FIELD => 'The selected payment method cannot pay for this.']);
        }

        if ($prepared->merchantReference !== null && PaymentModel::query()->where('merchant_reference', $prepared->merchantReference)->exists()) {
            throw ValidationException::withMessages(['payable' => 'This has already been paid for under the same reference.']);
        }

        return $prepared;
    }

    /**
     * Whether the gateway accepts the currency: `box-office.currencies` may
     * list the accepted codes per gateway name; a gateway left out accepts
     * every currency.
     */
    public function acceptsCurrency(Gateway $gateway, string $currency): bool
    {
        $accepted = $this->config->get('box-office.currencies.'.$gateway->name());

        if (! is_array($accepted) || $accepted === []) {
            return true;
        }

        return in_array(strtoupper($currency), array_map(static fn (mixed $code): string => is_string($code) ? strtoupper($code) : '', $accepted), true);
    }

    /**
     * Insert the payment, its lines and claims, under lock, and call
     * `Payable::reserve()`.
     *
     * @param  array<string, mixed>  $attributes  the payment's columns
     */
    public function reserve(Payable $payable, PreparedPayable $prepared, CustomerModel $customer, ?MethodModel $method, Payer $payer, Gateway $gateway, array $attributes): PaymentModel
    {
        return Tables::db()->transaction(function () use ($payable, $prepared, $customer, $method, $payer, $gateway, $attributes): PaymentModel {
            CustomerModel::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            if ($method instanceof MethodModel) {
                $locked = MethodModel::query()->withTrashed()->whereKey($method->id)->lockForUpdate()->firstOrFail();
                StoredMethods::assertUsable($locked, $payer, $gateway->scope());
            }

            $payment = PaymentModel::query()->create($attributes);
            $now = Carbon::now();
            $claims = [];

            foreach ($prepared->lines as $line) {
                PaymentLineModel::query()->create([
                    'payment_id' => $payment->id,
                    'payable_key' => $line->key,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'amount_minor' => $line->amount->minor,
                    'currency' => $line->amount->currencyCode(),
                    'meta' => $line->meta === [] ? null : $line->meta,
                ]);

                $claims[] = [
                    'payment_id' => $payment->id,
                    'payable_type' => $payment->payable_type,
                    'claim_scope' => $prepared->claimScope,
                    'payable_key' => $line->key,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (ClaimModel::query()->insertOrIgnore($claims) !== count($claims)) {
                throw ValidationException::withMessages(['payable' => $payable->claimConflictMessage()]);
            }

            $payable->reserve($payment, $prepared);

            return $payment->load('lines');
        });
    }

    /**
     * The payment as its gateway receives it. The amount is in the gateway's
     * minor units; level 2/3 data goes only where the gateway counts the
     * currency as ISO 4217 does (its amounts are in ISO minor units).
     *
     * @param  array<string, mixed>|null  $methodPayload
     */
    public function request(
        PaymentModel $payment,
        Gateway $gateway,
        PreparedPayable $prepared,
        CustomerModel $customer,
        StoredCredential $credential,
        ?array $methodPayload = null,
        ?MethodModel $method = null,
        ?string $returnUrl = null,
        ?BrowserInfo $browserInfo = null,
        ?BillingAddress $billingAddress = null,
        ?string $ipAddress = null,
    ): PaymentRequest {
        return new PaymentRequest(
            merchantReference: $payment->merchant_reference,
            amount: GatewayAmounts::toGateway($payment->money(), $gateway),
            methodPayload: $methodPayload,
            token: $method?->token,
            customerReference: $customer->reference,
            captureMethod: $payment->capture_method,
            setupFutureUsage: $method instanceof MethodModel ? SetupFutureUsage::None : $payment->setup_future_usage,
            storedCredential: $credential,
            returnUrl: $returnUrl,
            browserInfo: $browserInfo,
            billingAddress: $billingAddress,
            enhancedData: GatewayAmounts::matchesIso($payment->money(), $gateway) ? $prepared->enhancedData : null,
            ipAddress: $ipAddress,
        );
    }

    /**
     * The capture method: the payable's when it forces one, else the
     * caller's, else automatic.
     */
    public function captureMethod(PreparedPayable $prepared, ?CaptureMethod $requested): CaptureMethod
    {
        return $prepared->captureMethod ?? $requested ?? CaptureMethod::Automatic;
    }

    /**
     * `actor_type` and `actor_id` for who made the payment.
     *
     * @return array{actor_type: string|null, actor_id: string|null}
     */
    public function actor(?Model $actor): array
    {
        $key = $actor?->getKey();

        return [
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => is_scalar($key) ? (string) $key : null,
        ];
    }
}
