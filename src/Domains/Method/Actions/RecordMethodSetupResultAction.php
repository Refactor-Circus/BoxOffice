<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Actions;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Method\Data\MethodSetupResult;
use RefactorCircus\BoxOffice\Domains\Method\Data\RecordConsentData;
use RefactorCircus\BoxOffice\Domains\Method\Data\SaveMethodData;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSetupResultRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSetupResultRecordingActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSetupResultRecordingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * The only writer of a method setup's `status` (AC 33). The synchronous
 * answer, a confirmation, a token notification and a webhook all record
 * through it.
 *
 * Under the locks of the payer's customer row and the setup, it:
 *
 * - ignores a result about another gateway request (its merchant reference
 *   is not the setup's public id);
 * - treats the setup's own status again as a repeat (filling in a missing
 *   reference or a newer next action);
 * - ignores a move `SetupStatus::canTransitionTo()` does not allow (a
 *   succeeded or failed setup never changes);
 * - otherwise moves the setup. A success with a token saves the method
 *   through `SaveMethodAction` (the existing method when the token or the
 *   gateway's fingerprint is already saved for the customer) and appends a
 *   granted consent (`source` `method_setup`) with the notice, IP address
 *   and user agent kept from the request. A success without a token waits
 *   in `processing` for the token notification. A token that was disabled
 *   or removed before is never saved again: the setup fails with
 *   `token_disabled`.
 *
 * Its transaction nests as a savepoint inside a caller's.
 */
final class RecordMethodSetupResultAction extends Action
{
    public const string TOKEN_DISABLED = 'token_disabled';

    public function __construct(
        private readonly SaveMethodAction $saveMethod,
        private readonly RecordConsentAction $recordConsent,
    ) {}

    protected function handle(MethodSetupModel $setup, GatewayResult|MethodSetupResult $result): MethodSetupModel
    {
        $result = $result instanceof GatewayResult ? MethodSetupResult::fromGateway($result) : $result;

        $announced = [$setup->public_id, $result->status];

        MethodSetupResultRecordingActionEvent::dispatch(...$announced);

        try {
            $setup = $this->perform($setup, $result);
        } catch (Throwable $exception) {
            MethodSetupResultRecordingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        MethodSetupResultRecordedActionEvent::dispatch($setup);

        return $setup;
    }

    private function perform(MethodSetupModel $setup, MethodSetupResult $result): MethodSetupModel
    {
        $recorded = Tables::db()->transaction(function () use ($setup, $result): MethodSetupModel {
            CustomerModel::query()->whereKey($setup->customer_id)->lockForUpdate()->first();

            $locked = MethodSetupModel::query()->whereKey($setup->id)->lockForUpdate()->firstOrFail();

            if ($result->merchantReference !== null && $result->merchantReference !== $locked->public_id) {
                return $locked;
            }

            $status = $this->effectiveStatus($result);

            if ($status === $locked->status) {
                $this->repeat($locked, $result);

                return $locked;
            }

            if (! $locked->status->canTransitionTo($status)) {
                return $locked;
            }

            $this->apply($locked, $result, $status);

            return $locked;
        });

        // The caller's model sees what was recorded.
        $setup->setRawAttributes($recorded->getAttributes(), true);
        $setup->unsetRelation('method');

        return $setup;
    }

    /**
     * A success without a token is not finished: the token comes by
     * notification.
     */
    private function effectiveStatus(MethodSetupResult $result): SetupStatus
    {
        return $result->status === SetupStatus::Succeeded && ($result->token === null || $result->token === '')
            ? SetupStatus::Processing
            : $result->status;
    }

    private function repeat(MethodSetupModel $setup, MethodSetupResult $result): void
    {
        $setup->reference ??= $result->reference;

        if ($setup->status === SetupStatus::RequiresAction && $result->nextAction !== null) {
            $setup->next_action = $result->nextAction->toArray();
        }

        if ($setup->isDirty()) {
            $setup->save();
        }
    }

    private function apply(MethodSetupModel $setup, MethodSetupResult $result, SetupStatus $status): void
    {
        $setup->status = $status;
        $setup->reference ??= $result->reference;
        $setup->next_action = $status === SetupStatus::RequiresAction ? $result->nextAction?->toArray() : null;

        if ($status === SetupStatus::Failed) {
            $setup->failure_code = $result->failureCode ?? 'refused';
        }

        if ($status === SetupStatus::Succeeded) {
            $this->succeed($setup, $result);
        }

        $setup->save();
    }

    /**
     * Save the method and record the consent; a token that may never be
     * saved again fails the setup.
     */
    private function succeed(MethodSetupModel $setup, MethodSetupResult $result): void
    {
        $context = $setup->encrypted_context ?? [];
        $agreement = Agreement::tryFrom(self::string($context, 'agreement') ?? '') ?? Agreement::CardOnFile;
        $summary = $result->method;
        $address = is_array($context['billing_address'] ?? null) ? $context['billing_address'] : null;

        /** @var array<string, mixed>|null $address */
        $data = SaveMethodData::fromGateway((string) $result->token, $summary, $result->networkTransactionReference, $agreement, $address);

        $method = $this->saveMethod->execute($setup->customer, new SaveMethodData(
            token: $data->token,
            type: $summary === null ? $setup->type : $data->type,
            brand: $data->brand,
            lastFour: $data->lastFour,
            expiryMonth: $data->expiryMonth,
            expiryYear: $data->expiryYear,
            funding: $data->funding,
            issuerCountry: $data->issuerCountry,
            bankName: $data->bankName,
            accountType: $data->accountType,
            fingerprint: $data->fingerprint,
            networkToken: $data->networkToken,
            networkTransactionReference: $data->networkTransactionReference,
            agreement: $data->agreement,
            billingAddress: $data->billingAddress,
            label: self::string($context, 'label'),
        ));

        if (! $method instanceof MethodModel) {
            $setup->status = SetupStatus::Failed;
            $setup->failure_code = self::TOKEN_DISABLED;

            return;
        }

        $setup->method_id = $method->id;
        $setup->type = $method->type;

        $consent = is_array($context['consent'] ?? null) ? $context['consent'] : [];

        $this->recordConsent->execute(new RecordConsentData(
            payerType: $setup->payer_type,
            payerId: $setup->payer_id,
            agreement: $method->agreement ?? $agreement,
            granted: true,
            source: RecordConsentData::SOURCE_METHOD_SETUP,
            methodSetupId: $setup->id,
            noticeVersion: self::string($consent, 'notice_version'),
            noticeText: self::string($consent, 'notice_text'),
            ipAddress: self::string($context, 'ip_address'),
            userAgent: self::string($context, 'user_agent'),
            tokenHash: $method->token_hash,
            reference: $setup->reference,
        ));
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function string(array $values, string $key): ?string
    {
        return is_string($values[$key] ?? null) && $values[$key] !== '' ? $values[$key] : null;
    }
}
