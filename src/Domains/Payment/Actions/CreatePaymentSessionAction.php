<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CreatesSessions;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewaySession;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\StoredCredential;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Domains\Payer\Actions\EnsureCustomerAction;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreatePaymentSessionData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\SetupFutureUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\StoredCredentialUsage;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSessionCreatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSessionCreatingActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSessionCreatingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Exceptions\PaymentOutcomeUnknownException;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Services\PaymentReservations;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Rules\ReturnUrl;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Create a payment that waits for the shopper in a gateway client session
 * (AC 27): Adyen `/sessions`, a Stripe client secret. The gateway must
 * offer sessions (`CreatesSessions`), else `operation_not_supported`.
 *
 * The payment is reserved like any other (claims taken, `Payable::reserve()`)
 * in `requires_payment_method`; after commit the session is created with
 * the idempotency key `{public_id}` and kept, encrypted, in the payment's
 * context for the client. The outcome arrives by webhook and goes through
 * `RecordPaymentResultAction`. A session not paid within
 * `box-office.sessions.ttl_minutes` is canceled by
 * `ExpirePaymentSessionsAction`, releasing its claims.
 *
 * A gateway that cannot be reached fails the payment with
 * `gateway_unavailable`; a failure after sending makes it `unknown`.
 */
final class CreatePaymentSessionAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly PayableRegistry $payables,
        private readonly PaymentReservations $reservations,
        private readonly EnsureCustomerAction $ensureCustomer,
        private readonly RecordPaymentResultAction $recordResult,
        private readonly IdempotencyContext $idempotency,
    ) {}

    protected function handle(CreatePaymentSessionData $data, Payer $payer, ?Model $actor = null, ?string $requestKey = null): PaymentModel
    {
        PaymentSessionCreatingActionEvent::dispatch($data->payableType, $payer->type, $payer->id);

        try {
            $payment = $this->perform($data, $payer, $actor, $requestKey ?? $this->idempotency->requestKey());
        } catch (Throwable $exception) {
            PaymentSessionCreatingFailedActionEvent::dispatch($exception, $data->payableType, $payer->type, $payer->id);

            throw $exception;
        }

        PaymentSessionCreatedActionEvent::dispatch(PaymentSnapshot::of($payment));

        return $payment;
    }

    private function perform(CreatePaymentSessionData $data, Payer $payer, ?Model $actor, string $requestKey): PaymentModel
    {
        $existing = $this->reservations->existing($requestKey);

        if ($existing instanceof PaymentModel) {
            return $existing;
        }

        $gateway = $this->gateways->capability(CreatesSessions::class);
        $payable = $this->payables->get($data->payableType);
        $prepared = $this->reservations->prepare($payable, $payer, $data->payable, $gateway, null);
        $customer = $this->ensureCustomer->execute($payer, $gateway);
        $publicId = PublicId::generate(PublicId::PAYMENT);
        $credential = $data->setupFutureUsage === SetupFutureUsage::None
            ? StoredCredential::none()
            : new StoredCredential(Initiator::Customer, StoredCredentialUsage::First, $data->agreement ?? ($data->setupFutureUsage === SetupFutureUsage::OffSession ? Agreement::Unscheduled : Agreement::CardOnFile));

        try {
            $payment = $this->reservations->reserve($payable, $prepared, $customer, null, $payer, $gateway, [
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
                'capture_method' => $this->reservations->captureMethod($prepared, $data->captureMethod),
                'setup_future_usage' => $data->setupFutureUsage,
                'initiator' => Initiator::Customer,
                'stored_credential_usage' => $credential->usage,
                'agreement' => $credential->agreement,
                'currency' => $prepared->total->currencyCode(),
                'amount_minor' => $prepared->total->minor,
                'status' => PaymentStatus::RequiresPaymentMethod,
                'encrypted_context' => [
                    'consent' => $data->consent,
                    'ip_address' => $data->ipAddress,
                    'user_agent' => $data->userAgent,
                ],
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->reservations->existing($requestKey) ?? throw $exception;
        }

        $request = $this->reservations->request(
            $payment,
            $gateway,
            $prepared,
            $customer,
            $credential,
            returnUrl: $data->returnUrl === null ? null : ReturnUrl::withReference($data->returnUrl, $publicId),
            ipAddress: $data->ipAddress,
        );

        try {
            $session = $gateway->createSession($request, $payment->public_id);
        } catch (GatewayUnavailableException) {
            $this->recordResult->execute($payment, PaymentResult::gatewayUnavailable());

            return $payment->load('lines');
        } catch (Throwable $exception) {
            report(PaymentOutcomeUnknownException::for($payment->public_id, 'createSession', class_basename($exception)));
            $this->recordResult->execute($payment, new PaymentResult(PaymentStatus::Unknown, failureCode: 'exception'));

            return $payment->load('lines');
        }

        $this->keep($payment, $session);

        return $payment->load('lines');
    }

    /**
     * Keep the session for the client, in the payment's encrypted context.
     */
    private function keep(PaymentModel $payment, GatewaySession $session): void
    {
        Tables::db()->transaction(function () use ($payment, $session): void {
            $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $locked->encrypted_context = [...($locked->encrypted_context ?? []), 'session' => [
                'id' => $session->reference,
                'client_payload' => $session->clientPayload,
                'expires_at' => $session->expiresAt?->format(DATE_ATOM),
            ]];
            $locked->save();

            $payment->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
