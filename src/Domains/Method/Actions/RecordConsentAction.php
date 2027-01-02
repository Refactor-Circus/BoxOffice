<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Actions;

use RefactorCircus\BoxOffice\Domains\Method\Data\RecordConsentData;
use RefactorCircus\BoxOffice\Domains\Method\Events\ConsentRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\ConsentRecordingActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\ConsentRecordingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Append one entry to the stored-credential consent ledger. Entries are
 * never changed: a withdrawal is a new entry with `granted` false.
 */
final class RecordConsentAction extends Action
{
    protected function handle(RecordConsentData $data): ConsentModel
    {
        ConsentRecordingActionEvent::dispatch($data->payerType, $data->payerId, $data->agreement, $data->source);

        try {
            $consent = $this->perform($data);
        } catch (Throwable $exception) {
            ConsentRecordingFailedActionEvent::dispatch($exception, $data->payerType, $data->payerId, $data->agreement, $data->source);

            throw $exception;
        }

        ConsentRecordedActionEvent::dispatch($consent);

        return $consent;
    }

    private function perform(RecordConsentData $data): ConsentModel
    {
        return Tables::db()->transaction(fn (): ConsentModel => ConsentModel::query()->create([
            'payer_type' => $data->payerType,
            'payer_id' => $data->payerId,
            'payment_id' => $data->paymentId,
            'method_setup_id' => $data->methodSetupId,
            'agreement' => $data->agreement,
            'granted' => $data->granted,
            'notice_version' => $data->noticeVersion,
            'notice_text' => $data->noticeText,
            'ip_address' => $data->ipAddress,
            'user_agent' => $data->userAgent,
            'source' => $data->source,
            'token_hash' => $data->tokenHash,
            'reference' => $data->reference,
        ]));
    }
}
