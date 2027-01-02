<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\SetsUpMethods;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\BillingAddress;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\BrowserInfo;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\BoxOffice\Domains\Method\Data\MethodSetupResult;
use RefactorCircus\BoxOffice\Domains\Method\Data\SetupMethodData;
use RefactorCircus\BoxOffice\Domains\Method\Enums\MethodType;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSettingUpActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSettingUpFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSetUpActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Exceptions\MethodSetupOutcomeUnknownException;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payer\Actions\EnsureCustomerAction;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\BillingAddressResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Rules\ReturnUrl;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * Save a payment method without a payment (AC 33).
 *
 * 1. A setup already made with the request key is returned as it is
 *    (AC 16).
 * 2. Outside any transaction: the method type must be enabled
 *    (`box-office.methods.card.enabled`, `bank_account.enabled`), the
 *    default gateway must set up methods (`SetsUpMethods`, else 422
 *    `operation_not_supported`), and the payer's gateway customer is found
 *    or created.
 * 3. One transaction: insert the setup as `processing` in the gateway's
 *    scope, keeping the agreement, label, billing address, consent notice,
 *    IP address and user agent encrypted for when the method is saved.
 * 4. After commit: `SetsUpMethods::setup()` with the idempotency key
 *    `{setup public id}`. The method is the client SDK's payload or a raw
 *    bank account (raw entry only); it goes into the gateway request and
 *    nowhere else. `GatewayUnavailableException` or a `not_sent` answer
 *    fails the setup with `gateway_unavailable`. Any other throwable leaves
 *    it `processing` for the webhook, reported with the public id only.
 * 5. The result goes through `RecordMethodSetupResultAction`.
 */
final class SetupMethodAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly EnsureCustomerAction $ensureCustomer,
        private readonly RecordMethodSetupResultAction $recordResult,
        private readonly BillingAddressResolver $billingAddresses,
        private readonly IdempotencyContext $idempotency,
        private readonly Repository $config,
    ) {}

    protected function handle(SetupMethodData $data, Payer $payer, ?string $requestKey = null): MethodSetupModel
    {
        $announced = [$payer->type, $payer->id, $data->methodType()];

        MethodSettingUpActionEvent::dispatch(...$announced);

        try {
            $setup = $this->perform($data, $payer, $requestKey ?? $this->idempotency->requestKey());
        } catch (Throwable $exception) {
            MethodSettingUpFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        MethodSetUpActionEvent::dispatch($setup);

        return $setup;
    }

    private function perform(SetupMethodData $data, Payer $payer, string $requestKey): MethodSetupModel
    {
        $existing = self::existing($requestKey);

        if ($existing instanceof MethodSetupModel) {
            return $existing;
        }

        $this->assertTypeAccepted($data->methodType());

        $gateway = $this->gateways->gateway();
        $setsUp = $this->gateways->capability(SetsUpMethods::class, $gateway);
        $customer = $this->ensureCustomer->execute($payer, $gateway);
        $currency = $this->currency($data, $gateway);
        $billingAddress = $data->billingAddress === null ? $this->billingAddresses->onFile($payer) : BillingAddress::fromArray($data->billingAddress);
        $agreement = $data->agreement ?? Agreement::CardOnFile;
        $publicId = PublicId::generate(PublicId::METHOD_SETUP);

        try {
            $setup = Tables::db()->transaction(fn (): MethodSetupModel => MethodSetupModel::query()->create([
                'public_id' => $publicId,
                'request_key' => $requestKey,
                'customer_id' => $customer->id,
                'payer_type' => $payer->type,
                'payer_id' => $payer->id,
                ...$gateway->scope()->toArray(),
                'type' => $data->methodType(),
                'status' => SetupStatus::Processing,
                'encrypted_context' => [
                    'agreement' => $agreement->value,
                    'label' => $data->label,
                    'billing_address' => $billingAddress?->toArray(),
                    'consent' => $data->consent,
                    'ip_address' => $data->ipAddress,
                    'user_agent' => $data->userAgent,
                ],
            ]));
        } catch (UniqueConstraintViolationException $exception) {
            // The same request, sent twice at once: the other one made it.
            return self::existing($requestKey) ?? throw $exception;
        }

        $this->idempotency->recordResource('method_setup', $setup->public_id);

        $request = new SetupRequest(
            merchantReference: $setup->public_id,
            customerReference: $customer->reference,
            currency: $currency,
            methodPayload: $data->methodPayload(),
            agreement: $agreement,
            returnUrl: $data->returnUrl === null ? null : ReturnUrl::withReference($data->returnUrl, $setup->public_id),
            browserInfo: $data->browserInfo === null ? null : BrowserInfo::fromArray($data->browserInfo),
            billingAddress: $billingAddress,
            ipAddress: $data->ipAddress,
        );

        return $this->recordResult->execute($setup, $this->send($setsUp, $request, $setup));
    }

    /**
     * Send the setup. Nothing sent fails it; a failure after sending leaves
     * it waiting and is reported.
     */
    private function send(SetsUpMethods $gateway, SetupRequest $request, MethodSetupModel $setup): GatewayResult|MethodSetupResult
    {
        try {
            return $gateway->setup($request, $setup->public_id);
        } catch (GatewayUnavailableException) {
            return MethodSetupResult::gatewayUnavailable();
        } catch (Throwable $exception) {
            report(MethodSetupOutcomeUnknownException::for($setup->public_id, 'setup', class_basename($exception)));

            return MethodSetupResult::processing();
        }
    }

    private static function existing(string $requestKey): ?MethodSetupModel
    {
        return MethodSetupModel::query()->where('request_key', $requestKey)->with('method')->first();
    }

    /**
     * Cards and bank accounts may each be switched off.
     */
    private function assertTypeAccepted(string $type): void
    {
        $feature = match ($type) {
            MethodType::Card->value => 'cards',
            MethodType::BankAccount->value => 'bank-accounts',
            default => null,
        };

        if ($feature !== null && ! app(PackageRegistry::class)->get('box-office')->active($feature)) {
            throw ValidationException::withMessages(['type' => $feature === 'cards' ? 'Cards are not accepted.' : 'Bank accounts are not accepted.']);
        }
    }

    /**
     * The currency of the zero-amount check: the request's, else the first
     * the gateway accepts (`box-office.currencies.{gateway}`), else USD.
     */
    private function currency(SetupMethodData $data, Gateway $gateway): Currency
    {
        if ($data->currency !== null) {
            return Currency::of($data->currency);
        }

        $accepted = $this->config->get('box-office.currencies.'.$gateway->name());
        $first = is_array($accepted) ? reset($accepted) : null;

        return Currency::of(is_string($first) && Currency::isKnown($first) ? $first : 'USD');
    }
}
