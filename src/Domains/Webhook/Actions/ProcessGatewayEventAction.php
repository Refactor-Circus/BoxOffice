<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Domains\Method\Actions\ApplyTokenEventAction;
use RefactorCircus\BoxOffice\Domains\Method\Actions\RecordMethodSetupResultAction;
use RefactorCircus\BoxOffice\Domains\Method\Data\MethodSetupResult;
use RefactorCircus\BoxOffice\Domains\Method\Enums\TokenEventOutcome;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordCaptureResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordDisputeAction;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordPaymentResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\RecordRefundResultAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CaptureResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\DisputeNotice;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Data\RefundResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\ResultOutcome;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventCategory;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventProcessedActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventProcessingActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventProcessingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Support\StoredNotification;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Apply one stored gateway event (AC 45) to what it is about, through the
 * action that owns that record, and store what came of it on the event.
 *
 * Only a `pending` or `failed` event is processed; any other is returned
 * as it is, so a second run (a duplicate job, a retry after success) does
 * nothing. Under the event's lock, by category:
 *
 * - `payment`: the payment whose merchant reference the event names, or a
 *   method setup (`seti_…`), through `RecordPaymentResultAction` /
 *   `RecordMethodSetupResultAction`; success is an authorisation (held or
 *   captured per the payment's capture method), failure a refusal;
 * - `capture`, `refund`: the payment (by the gateway reference the event
 *   modifies, else its merchant reference, else the capture's or refund's
 *   public id), through `RecordCaptureResultAction` /
 *   `RecordRefundResultAction` (an operation the package never requested
 *   is recorded as external);
 * - `cancel`: a successful cancellation cancels the payment; a refused
 *   one clears the pending cancellation reason;
 * - `dispute`: `RecordDisputeAction`;
 * - `token`: `ApplyTokenEventAction`;
 * - `other`: `unsupported`.
 *
 * The event ends `processed`; `ignored` (`ignored_duplicate`,
 * `ignored_out_of_order`, `ignored_no_change`); `mismatch` when its
 * gateway, merchant account, environment, currency or (for a payment) amount
 * differ from the record, or it names another gateway payment; `unmatched`
 * when no record is found; `unsupported`; or `failed` with the error code
 * of an exception, which is rethrown so the queue retries. Each run adds
 * one to `attempts` and sets `processed_at`.
 */
final class ProcessGatewayEventAction extends Action
{
    public const string IGNORED_DUPLICATE = 'ignored_duplicate';

    public const string IGNORED_OUT_OF_ORDER = 'ignored_out_of_order';

    public const string IGNORED_NO_CHANGE = 'ignored_no_change';

    public const string PAYLOAD_PRUNED = 'payload_pruned';

    public const string PROCESSING_ERROR = 'processing_error';

    public function __construct(
        private readonly RecordPaymentResultAction $recordPayment,
        private readonly RecordMethodSetupResultAction $recordSetup,
        private readonly RecordCaptureResultAction $recordCapture,
        private readonly RecordRefundResultAction $recordRefund,
        private readonly RecordDisputeAction $recordDispute,
        private readonly ApplyTokenEventAction $applyTokenEvent,
    ) {}

    /**
     * @throws Throwable when processing fails; the event is then `failed`
     */
    protected function handle(GatewayEventModel $event): GatewayEventModel
    {
        $announced = [$event->public_id, $event->category];

        GatewayEventProcessingActionEvent::dispatch(...$announced);

        try {
            $event = $this->perform($event);
        } catch (Throwable $exception) {
            GatewayEventProcessingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        GatewayEventProcessedActionEvent::dispatch($event);

        return $event;
    }

    /**
     * Whether an event in this status is processed when asked.
     */
    public static function processes(EventStatus $status): bool
    {
        return $status === EventStatus::Pending || $status === EventStatus::Failed;
    }

    private function perform(GatewayEventModel $event): GatewayEventModel
    {
        try {
            $processed = Tables::db()->transaction(function () use ($event): GatewayEventModel {
                $locked = GatewayEventModel::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

                if (! self::processes($locked->status)) {
                    return $locked;
                }

                [$status, $errorCode] = $this->route($locked);

                return $this->finish($locked, $status, $errorCode);
            });
        } catch (Throwable $exception) {
            $failed = Tables::db()->transaction(function () use ($event, $exception): ?GatewayEventModel {
                $locked = GatewayEventModel::query()->whereKey($event->id)->lockForUpdate()->first();

                return $locked instanceof GatewayEventModel ? $this->finish($locked, EventStatus::Failed, self::errorCode($exception)) : null;
            });

            if ($failed instanceof GatewayEventModel) {
                $event->setRawAttributes($failed->getAttributes(), true);
            }

            throw $exception;
        }

        // The caller's model sees what was recorded.
        $event->setRawAttributes($processed->getAttributes(), true);

        return $event;
    }

    private function finish(GatewayEventModel $event, EventStatus $status, ?string $errorCode): GatewayEventModel
    {
        $event->status = $status;
        $event->error_code = $errorCode;
        $event->attempts++;
        $event->processed_at = Carbon::now();
        $event->save();

        return $event;
    }

    /**
     * @return array{0: EventStatus, 1: string|null}
     */
    private function route(GatewayEventModel $event): array
    {
        $notification = StoredNotification::decode($event->payload);

        if (! $notification instanceof GatewayNotification) {
            return [EventStatus::Failed, self::PAYLOAD_PRUNED];
        }

        return match ($event->category) {
            EventCategory::Payment => $this->payment($event, $notification),
            EventCategory::Capture => $this->capture($event, $notification),
            EventCategory::Refund => $this->refund($event, $notification),
            EventCategory::Cancel => $this->cancel($event, $notification),
            EventCategory::Dispute => $this->dispute($event, $notification),
            EventCategory::Token => $this->token($event, $notification),
            EventCategory::Other => [EventStatus::Unsupported, null],
        };
    }

    /**
     * @return array{0: EventStatus, 1: string|null}
     */
    private function payment(GatewayEventModel $event, GatewayNotification $notification): array
    {
        $merchantReference = $notification->merchantReference;

        if ($merchantReference === null) {
            return [EventStatus::Unmatched, null];
        }

        if (PublicId::matches(PublicId::METHOD_SETUP, $merchantReference)) {
            return $this->setup($event, $notification, $merchantReference);
        }

        $payment = PaymentModel::query()->where('merchant_reference', $merchantReference)->first();

        if (! $payment instanceof PaymentModel) {
            return [EventStatus::Unmatched, null];
        }

        $mismatch = self::scopeMismatch($event, $payment->gateway, $payment->merchant_account, $payment->environment)
            ?? self::amountMismatch($payment, $notification->amount, exact: true);

        if ($mismatch !== null) {
            return [EventStatus::Mismatch, $mismatch];
        }

        $result = $notification->success
            ? GatewayResult::authorised($notification->reference, $merchantReference, $notification->token, $notification->method)
            : GatewayResult::refused(reference: $notification->reference, merchantReference: $merchantReference);

        return self::outcome($this->recordPayment->execute($payment, $result)->outcome);
    }

    /**
     * @return array{0: EventStatus, 1: string|null}
     */
    private function setup(GatewayEventModel $event, GatewayNotification $notification, string $merchantReference): array
    {
        $setup = MethodSetupModel::query()->where('public_id', $merchantReference)->first();

        if (! $setup instanceof MethodSetupModel) {
            return [EventStatus::Unmatched, null];
        }

        $mismatch = self::scopeMismatch($event, $setup->gateway, $setup->merchant_account, $setup->environment);

        if ($mismatch !== null) {
            return [EventStatus::Mismatch, $mismatch];
        }

        $result = MethodSetupResult::fromGateway($notification->success
            ? GatewayResult::authorised($notification->reference, $merchantReference, $notification->token, $notification->method)
            : GatewayResult::refused(reference: $notification->reference, merchantReference: $merchantReference));

        $before = $setup->status;
        $after = $this->recordSetup->execute($setup, $result)->status;

        if ($after !== $before) {
            return [EventStatus::Processed, null];
        }

        return [EventStatus::Ignored, $result->status === $before ? self::IGNORED_DUPLICATE : self::IGNORED_OUT_OF_ORDER];
    }

    /**
     * @return array{0: EventStatus, 1: string|null}
     */
    private function capture(GatewayEventModel $event, GatewayNotification $notification): array
    {
        $payment = $this->paymentFor($event, $notification);

        if (! $payment instanceof PaymentModel) {
            return [EventStatus::Unmatched, null];
        }

        $mismatch = self::scopeMismatch($event, $payment->gateway, $payment->merchant_account, $payment->environment)
            ?? self::amountMismatch($payment, $notification->amount, exact: false);

        if ($mismatch !== null) {
            return [EventStatus::Mismatch, $mismatch];
        }

        $capture = self::captureFor($payment, $notification->merchantReference);

        if (! $capture instanceof CaptureModel && $notification->reference === null) {
            return [EventStatus::Unmatched, null];
        }

        $result = $notification->success
            ? CaptureResult::succeeded($notification->reference, $notification->amount)
            : CaptureResult::failed('capture_failed', $notification->reference, $notification->amount);

        return self::outcome($this->recordCapture->execute($payment, $result, $capture)->outcome);
    }

    /**
     * @return array{0: EventStatus, 1: string|null}
     */
    private function refund(GatewayEventModel $event, GatewayNotification $notification): array
    {
        $payment = $this->paymentFor($event, $notification);

        if (! $payment instanceof PaymentModel) {
            return [EventStatus::Unmatched, null];
        }

        $mismatch = self::scopeMismatch($event, $payment->gateway, $payment->merchant_account, $payment->environment)
            ?? self::amountMismatch($payment, $notification->amount, exact: false);

        if ($mismatch !== null) {
            return [EventStatus::Mismatch, $mismatch];
        }

        $refund = self::refundFor($payment, $notification->merchantReference);

        if (! $refund instanceof RefundModel && $notification->reference === null) {
            return [EventStatus::Unmatched, null];
        }

        $result = $notification->success
            ? RefundResult::succeeded($notification->reference, $notification->amount)
            : RefundResult::failed('refund_failed', $notification->reference, $notification->amount);

        return self::outcome($this->recordRefund->execute($payment, $result, $refund)->outcome);
    }

    /**
     * @return array{0: EventStatus, 1: string|null}
     */
    private function cancel(GatewayEventModel $event, GatewayNotification $notification): array
    {
        $payment = $this->paymentFor($event, $notification);

        if (! $payment instanceof PaymentModel) {
            return [EventStatus::Unmatched, null];
        }

        $mismatch = self::scopeMismatch($event, $payment->gateway, $payment->merchant_account, $payment->environment);

        if ($mismatch !== null) {
            return [EventStatus::Mismatch, $mismatch];
        }

        if ($notification->success) {
            return self::outcome($this->recordPayment->execute($payment, PaymentResult::canceled($payment->cancellation_reason))->outcome);
        }

        // The gateway refused the void: the payment stays as it was.
        $locked = PaymentModel::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

        if ($locked->cancellation_reason === null) {
            return [EventStatus::Ignored, self::IGNORED_NO_CHANGE];
        }

        $locked->cancellation_reason = null;
        $locked->save();

        return [EventStatus::Processed, null];
    }

    /**
     * @return array{0: EventStatus, 1: string|null}
     */
    private function dispute(GatewayEventModel $event, GatewayNotification $notification): array
    {
        $payment = $this->paymentFor($event, $notification);

        if (! $payment instanceof PaymentModel) {
            return [EventStatus::Unmatched, null];
        }

        $mismatch = self::scopeMismatch($event, $payment->gateway, $payment->merchant_account, $payment->environment)
            ?? self::amountMismatch($payment, $notification->amount, exact: false);

        if ($mismatch !== null) {
            return [EventStatus::Mismatch, $mismatch];
        }

        $this->recordDispute->execute($payment, DisputeNotice::fromNotification($notification));

        return [EventStatus::Processed, null];
    }

    /**
     * @return array{0: EventStatus, 1: string|null}
     */
    private function token(GatewayEventModel $event, GatewayNotification $notification): array
    {
        $outcome = $this->applyTokenEvent->execute($notification, $event->gateway);

        return match (true) {
            $outcome === TokenEventOutcome::Applied => [EventStatus::Processed, null],
            $outcome === TokenEventOutcome::Ignored => [EventStatus::Ignored, self::IGNORED_NO_CHANGE],
            default => [EventStatus::Unmatched, null],
        };
    }

    /**
     * The payment a capture, refund, cancel or dispute event modifies: by
     * the gateway reference of the payment, else the payment's merchant
     * reference, else the capture or refund whose public id the gateway
     * echoes as the modification's merchant reference.
     */
    private function paymentFor(GatewayEventModel $event, GatewayNotification $notification): ?PaymentModel
    {
        if ($notification->originalReference !== null) {
            $payment = PaymentModel::query()
                ->where('gateway', $event->gateway)
                ->where('reference', $notification->originalReference)
                ->first();

            if ($payment instanceof PaymentModel) {
                return $payment;
            }
        }

        $merchantReference = $notification->merchantReference;

        if ($merchantReference === null) {
            return null;
        }

        $payment = PaymentModel::query()->where('merchant_reference', $merchantReference)->first();

        if ($payment instanceof PaymentModel) {
            return $payment;
        }

        $operation = match (true) {
            PublicId::matches(PublicId::CAPTURE, $merchantReference) => CaptureModel::query()->where('public_id', $merchantReference)->first(),
            PublicId::matches(PublicId::REFUND, $merchantReference) => RefundModel::query()->where('public_id', $merchantReference)->first(),
            default => null,
        };

        return $operation === null ? null : PaymentModel::query()->whereKey($operation->payment_id)->first();
    }

    /**
     * The payment's capture the event names by its public id.
     */
    private static function captureFor(PaymentModel $payment, ?string $merchantReference): ?CaptureModel
    {
        if ($merchantReference === null || ! PublicId::matches(PublicId::CAPTURE, $merchantReference)) {
            return null;
        }

        return CaptureModel::query()->where('payment_id', $payment->id)->where('public_id', $merchantReference)->first();
    }

    /**
     * The payment's refund the event names by its public id.
     */
    private static function refundFor(PaymentModel $payment, ?string $merchantReference): ?RefundModel
    {
        if ($merchantReference === null || ! PublicId::matches(PublicId::REFUND, $merchantReference)) {
            return null;
        }

        return RefundModel::query()->where('payment_id', $payment->id)->where('public_id', $merchantReference)->first();
    }

    /**
     * Why the event is not about the record's gateway scope, if it is not.
     */
    private static function scopeMismatch(GatewayEventModel $event, string $gateway, string $account, string $environment): ?string
    {
        return match (true) {
            $event->gateway !== $gateway => 'gateway_mismatch',
            $event->merchant_account !== $account => 'merchant_mismatch',
            $event->environment !== $environment => 'environment_mismatch',
            default => null,
        };
    }

    /**
     * Why the event's amount does not fit the payment, if it does not: a
     * currency of another payment always; for the payment's own
     * authorisation (`exact`), any other amount.
     */
    private static function amountMismatch(PaymentModel $payment, ?Money $amount, bool $exact): ?string
    {
        if (! $amount instanceof Money) {
            return null;
        }

        if ($amount->currencyCode() !== $payment->currency) {
            return 'currency_mismatch';
        }

        return $exact && $amount->minor !== $payment->amount_minor ? 'amount_mismatch' : null;
    }

    /**
     * @return array{0: EventStatus, 1: string|null}
     */
    private static function outcome(ResultOutcome $outcome): array
    {
        return match ($outcome) {
            ResultOutcome::Applied => [EventStatus::Processed, null],
            ResultOutcome::Repeated => [EventStatus::Ignored, self::IGNORED_DUPLICATE],
            ResultOutcome::OutOfOrder => [EventStatus::Ignored, $outcome->eventErrorCode()],
            ResultOutcome::ReferenceMismatch => [EventStatus::Mismatch, $outcome->eventErrorCode()],
        };
    }

    private static function errorCode(Throwable $exception): string
    {
        $code = $exception instanceof ProblemException ? $exception->problemType() : self::PROCESSING_ERROR;

        return Str::limit($code, 64, '');
    }
}
