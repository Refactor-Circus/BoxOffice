<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Actions;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use RefactorCircus\BoxOffice\Domains\Webhook\Enums\EventStatus;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventsRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventsRecordingActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Events\GatewayEventsRecordingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Webhook\Jobs\ProcessGatewayEventJob;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Support\NotificationAmounts;
use RefactorCircus\BoxOffice\Domains\Webhook\Support\StoredNotification;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Support\Transactions;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Store a gateway's verified notifications in the webhook inbox (AC 44),
 * each as a `pending` gateway event: what it is about, the references it
 * names, its amount in ISO 4217 minor units, and the raw notification
 * (encrypted, with the driver's normalised reading of it).
 *
 * `dedupe_key` is unique per gateway and rows are inserted with
 * `INSERT ... IGNORE`, so a redelivered notification is stored once.
 * Only events new to the inbox are queued (`ProcessGatewayEventJob`),
 * after the transaction commits. A queue that refuses the job is reported
 * and the event stays `pending` for `box-office:dispatch-pending`. Nothing
 * is processed here: the webhook is acknowledged first.
 */
final class RecordGatewayEventsAction extends Action
{
    public function __construct(private readonly Dispatcher $bus) {}

    /**
     * @param  list<GatewayNotification>  $notifications
     * @return list<GatewayEventModel> the events new to the inbox
     */
    protected function handle(Gateway $gateway, array $notifications): array
    {
        $announced = [$gateway->name(), count($notifications)];

        GatewayEventsRecordingActionEvent::dispatch(...$announced);

        try {
            $stored = $this->perform($gateway, $notifications);
        } catch (Throwable $exception) {
            GatewayEventsRecordingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        GatewayEventsRecordedActionEvent::dispatch($gateway->name(), array_map(static fn (GatewayEventModel $event): string => $event->public_id, $stored));

        return $stored;
    }

    /**
     * @param  list<GatewayNotification>  $notifications
     * @return list<GatewayEventModel>
     */
    private function perform(Gateway $gateway, array $notifications): array
    {
        /** @var list<GatewayEventModel> $stored */
        $stored = Tables::db()->transaction(function () use ($gateway, $notifications): array {
            $stored = [];

            foreach ($notifications as $notification) {
                $event = $this->insert($gateway, $notification);

                if ($event instanceof GatewayEventModel) {
                    $stored[] = $event;
                }
            }

            return $stored;
        });

        $ids = array_map(static fn (GatewayEventModel $event): int => $event->id, $stored);

        Transactions::afterCommit(function () use ($ids): void {
            foreach ($ids as $id) {
                try {
                    $this->bus->dispatch(new ProcessGatewayEventJob($id));
                } catch (Throwable $exception) {
                    // Left pending: the scheduled dispatcher queues it again.
                    report($exception);
                }
            }
        });

        return $stored;
    }

    /**
     * Insert the notification unless the gateway sent it before; the new
     * event, or null for a redelivery.
     */
    private function insert(Gateway $gateway, GatewayNotification $notification): ?GatewayEventModel
    {
        $amount = NotificationAmounts::toIso($notification->amount, $gateway);
        $now = Carbon::now();

        // Filled through the model so the casts (encryption, enums, dates)
        // shape the row the query inserts.
        $event = new GatewayEventModel([
            'public_id' => PublicId::generate(PublicId::GATEWAY_EVENT),
            'gateway' => $gateway->name(),
            'merchant_account' => $notification->account,
            'environment' => $notification->environment,
            'category' => $notification->category,
            'type' => mb_substr($notification->type, 0, 100),
            'dedupe_key' => $notification->dedupeKey,
            'reference' => $notification->reference,
            'original_reference' => $notification->originalReference,
            'merchant_reference' => $notification->merchantReference === null ? null : mb_substr($notification->merchantReference, 0, 64),
            'success' => $notification->success,
            'amount_minor' => $amount?->minor,
            'currency' => $amount?->currencyCode(),
            'occurred_at' => Carbon::instance($notification->occurredAt),
            'payload' => StoredNotification::encode(new GatewayNotification(
                category: $notification->category,
                type: $notification->type,
                dedupeKey: $notification->dedupeKey,
                success: $notification->success,
                occurredAt: $notification->occurredAt,
                account: $notification->account,
                environment: $notification->environment,
                payload: $notification->payload,
                reference: $notification->reference,
                originalReference: $notification->originalReference,
                merchantReference: $notification->merchantReference,
                amount: $amount,
                reason: $notification->reason,
                token: $notification->token,
                customerReference: $notification->customerReference,
                method: $notification->method,
                disputeStatus: $notification->disputeStatus,
                respondBy: $notification->respondBy,
                tokenEvent: $notification->tokenEvent,
            )),
            'status' => EventStatus::Pending,
            'attempts' => 0,
        ]);

        $inserted = GatewayEventModel::query()->insertOrIgnore([
            ...$event->getAttributes(),
            'created_at' => $event->fromDateTime($now),
            'updated_at' => $event->fromDateTime($now),
        ]);

        if ($inserted === 0) {
            return null;
        }

        return GatewayEventModel::query()->where('public_id', $event->public_id)->first();
    }
}
