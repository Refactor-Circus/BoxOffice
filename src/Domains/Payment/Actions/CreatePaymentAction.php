<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\BillingAddress;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\BrowserInfo;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\StoredCredential;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Domains\Payer\Actions\EnsureCustomerAction;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\BillingAddressResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreatePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\StoredCredentialUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCreatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCreatingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCreatingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Exceptions\PaymentOutcomeUnknownException;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Services\PaymentReservations;
use RefactorCircus\BoxOffice\Domains\Payment\Support\StoredMethods;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Rules\ReturnUrl;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Create a payment and authorise it at the gateway (AC 19).
 *
 * 1. A payment already made with the request key is returned as it is
 *    (AC 16): an expired `Idempotency-Key` never charges twice.
 * 2. Outside any transaction: the payable prices the selection, the stored
 *    method (if any) is checked (AC 20), the payer's gateway customer is
 *    found or created.
 * 3. One transaction (`PaymentReservations::reserve()`): lock the customer
 *    (and the method), insert the payment as `processing`, its lines and one
 *    claim per line, call `Payable::reserve()`. A claim another payment
 *    holds fails under `payable`.
 * 4. After commit: `Gateway::authorize()` with the idempotency key
 *    `{public_id}`. `GatewayUnavailableException` or a `not_sent` answer
 *    fails the payment with `gateway_unavailable` and releases its claims
 *    (nothing was sent). Any other throwable makes it `unknown`, reported as
 *    `PaymentOutcomeUnknownException` with the public id only.
 * 5. The result goes through `RecordPaymentResultAction`.
 *
 * Customer-initiated (CIT) on every HTTP route; merchant-initiated (MIT)
 * only through `BoxOffice::chargeOffSession()`, which needs a stored method
 * saved under the same `subscription` or `unscheduled` agreement and sends
 * its network transaction reference.
 */
final class CreatePaymentAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly PayableRegistry $payables,
        private readonly PaymentReservations $reservations,
        private readonly EnsureCustomerAction $ensureCustomer,
        private readonly RecordPaymentResultAction $recordResult,
        private readonly BillingAddressResolver $billingAddresses,
        private readonly IdempotencyContext $idempotency,
    ) {}

    protected function handle(CreatePaymentData $data, Payer $payer, ?Model $actor = null, Initiator $initiator = Initiator::Customer, ?string $requestKey = null): PaymentModel
    {
        $announced = [$data->payableType, $payer->type, $payer->id, $initiator, $data->storedMethodId()];

        PaymentCreatingActionEvent::dispatch(...$announced);

        try {
            $payment = $this->perform($data, $payer, $actor, $initiator, $requestKey ?? $this->idempotency->requestKey());
        } catch (Throwable $exception) {
            PaymentCreatingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        PaymentCreatedActionEvent::dispatch(PaymentSnapshot::of($payment));

        return $payment;
    }

    private function perform(CreatePaymentData $data, Payer $payer, ?Model $actor, Initiator $initiator, string $requestKey): PaymentModel
    {
        $existing = $this->reservations->existing($requestKey);

        if ($existing instanceof PaymentModel) {
            return $existing;
        }

        $payable = $this->payables->get($data->payableType);
        $method = $data->storedMethodId() === null ? null : StoredMethods::find($data->storedMethodId(), $payer);
        $gateway = $this->gateways->gateway($method?->gateway);

        if ($method instanceof MethodModel) {
            StoredMethods::assertUsable($method, $payer, $gateway->scope());
        }

        $credential = $this->credential($data, $initiator, $method);
        $prepared = $this->reservations->prepare($payable, $payer, $data->payable, $gateway, $method);
        $customer = $this->ensureCustomer->execute($payer, $gateway);
        $publicId = PublicId::generate(PublicId::PAYMENT);
        $returnUrl = $data->returnUrl === null ? null : ReturnUrl::withReference($data->returnUrl, $publicId);
        $billingAddress = $data->billingAddress === null ? $this->billingAddresses->onFile($payer) : BillingAddress::fromArray($data->billingAddress);
        $browserInfo = $data->browserInfo === null ? null : BrowserInfo::fromArray($data->browserInfo);

        try {
            $payment = $this->reservations->reserve($payable, $prepared, $customer, $method, $payer, $gateway, [
                'public_id' => $publicId,
                'merchant_reference' => $prepared->merchantReference ?? $publicId,
                'request_key' => $requestKey,
                'payer_type' => $payer->type,
                'payer_id' => $payer->id,
                ...$this->reservations->actor($actor),
                'customer_id' => $customer->id,
                'payable_type' => $data->payableType,
                'claim_scope' => $prepared->claimScope,
                ...$gateway->scope()->toArray(),
                'method_id' => $method?->id,
                'method_type' => $method?->type,
                'capture_method' => $this->reservations->captureMethod($prepared, $data->captureMethod),
                'setup_future_usage' => $method instanceof MethodModel ? SetupFutureUsage::None : $data->setupFutureUsage,
                'initiator' => $initiator,
                'stored_credential_usage' => $credential->usage,
                'agreement' => $credential->agreement,
                'currency' => $prepared->total->currencyCode(),
                'amount_minor' => $prepared->total->minor,
                'status' => PaymentStatus::Processing,
                'encrypted_context' => [
                    'billing_address' => $billingAddress?->toArray(),
                    'browser_info' => $browserInfo?->toArray(),
                    'consent' => $data->consent,
                    'ip_address' => $data->ipAddress,
                    'user_agent' => $data->userAgent,
                ],
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            // The same request, sent twice at once: the other one made it.
            return $this->reservations->existing($requestKey) ?? throw $exception;
        }

        $request = $this->reservations->request(
            $payment,
            $gateway,
            $prepared,
            $customer,
            $credential,
            methodPayload: $method instanceof MethodModel ? null : $data->gatewayPayload(),
            method: $method,
            returnUrl: $returnUrl,
            browserInfo: $browserInfo,
            billingAddress: $billingAddress,
            ipAddress: $data->ipAddress,
        );

        $this->recordResult->execute($payment, $this->authorize($gateway, $request, $payment));

        return $payment->load('lines');
    }

    /**
     * Send the authorisation. Nothing sent is `not_sent`; a failure after
     * sending is `unknown` and reported.
     */
    private function authorize(Gateway $gateway, PaymentRequest $request, PaymentModel $payment): GatewayResult
    {
        try {
            return $gateway->authorize($request, $payment->public_id);
        } catch (GatewayUnavailableException) {
            return GatewayResult::notSent('gateway_unavailable');
        } catch (Throwable $exception) {
            report(PaymentOutcomeUnknownException::for($payment->public_id, 'authorize', class_basename($exception)));

            return GatewayResult::unknown('exception');
        }
    }

    /**
     * The stored-credential flags (AC 21): a stored method is a subsequent
     * use (its network transaction reference sent only when the merchant
     * initiates); a method being saved is its first use; otherwise none.
     */
    private function credential(CreatePaymentData $data, Initiator $initiator, ?MethodModel $method): StoredCredential
    {
        if ($initiator === Initiator::Merchant) {
            return $this->merchantCredential($data, $method);
        }

        if ($method instanceof MethodModel) {
            return new StoredCredential(Initiator::Customer, StoredCredentialUsage::Subsequent, $method->agreement ?? Agreement::CardOnFile);
        }

        if ($data->setupFutureUsage === SetupFutureUsage::None) {
            return StoredCredential::none();
        }

        $agreement = $data->agreement ?? ($data->setupFutureUsage === SetupFutureUsage::OffSession ? Agreement::Unscheduled : Agreement::CardOnFile);

        return new StoredCredential(Initiator::Customer, StoredCredentialUsage::First, $agreement);
    }

    /**
     * A merchant-initiated charge needs a stored method saved under the
     * agreement asked for, which must be `subscription` or `unscheduled`.
     */
    private function merchantCredential(CreatePaymentData $data, ?MethodModel $method): StoredCredential
    {
        if (! $method instanceof MethodModel) {
            throw ValidationException::withMessages([StoredMethods::FIELD => 'A merchant-initiated payment needs a stored method.']);
        }

        if ($data->agreement === null || $data->agreement === Agreement::CardOnFile || $method->agreement !== $data->agreement) {
            throw ValidationException::withMessages(['agreement' => 'The stored method was not saved under an agreement that allows this merchant-initiated payment.']);
        }

        return new StoredCredential(Initiator::Merchant, StoredCredentialUsage::Subsequent, $data->agreement, $method->network_transaction_reference);
    }
}
