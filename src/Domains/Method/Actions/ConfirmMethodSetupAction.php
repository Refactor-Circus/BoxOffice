<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Actions;

use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\NextAction;
use RefactorCircus\BoxOffice\Domains\Gateway\Enums\GatewayOutcome;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\GatewayUnavailableException;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\Fingerprint;
use RefactorCircus\BoxOffice\Domains\Method\Data\ConfirmMethodSetupData;
use RefactorCircus\BoxOffice\Domains\Method\Data\MethodSetupResult;
use RefactorCircus\BoxOffice\Domains\Method\Enums\SetupStatus;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSetupConfirmedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSetupConfirmingActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSetupConfirmingFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Exceptions\MethodSetupOutcomeUnknownException;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Continue a method setup after its next action (AC 23, AC 33): under lock,
 * a setup in `requires_action` moves to `processing` (any other status
 * fails under `setup`), then, after commit, `Gateway::confirm()` gets the
 * client SDK's result with the idempotency key `{public_id}:confirm:` plus
 * the start of the payload's SHA-256 (64 characters in all), and the answer
 * is recorded.
 *
 * Nothing sent (`GatewayUnavailableException`, `not_sent`) puts the setup
 * back in `requires_action` with its next action and throws
 * `GatewayUnavailableException` (503): the client may confirm again. A
 * failure after sending leaves it `processing`, reported with the public
 * id only.
 */
final class ConfirmMethodSetupAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly RecordMethodSetupResultAction $recordResult,
    ) {}

    protected function handle(MethodSetupModel $setup, ConfirmMethodSetupData $data): MethodSetupModel
    {
        $announced = [$setup->public_id];

        MethodSetupConfirmingActionEvent::dispatch(...$announced);

        try {
            $setup = $this->perform($setup, $data);
        } catch (Throwable $exception) {
            MethodSetupConfirmingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        MethodSetupConfirmedActionEvent::dispatch($setup);

        return $setup;
    }

    private function perform(MethodSetupModel $setup, ConfirmMethodSetupData $data): MethodSetupModel
    {
        $nextAction = Tables::db()->transaction(function () use ($setup): NextAction {
            $locked = MethodSetupModel::query()->whereKey($setup->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== SetupStatus::RequiresAction) {
                throw ValidationException::withMessages(['setup' => 'The method setup is not waiting for an action.']);
            }

            $nextAction = NextAction::fromArray($locked->next_action ?? []);

            $this->recordResult->execute($setup, MethodSetupResult::processing());

            return $nextAction;
        });

        $gateway = $this->gateways->gateway($setup->gateway);
        $request = new ConfirmRequest($setup->public_id, $data->payload, $setup->reference);

        try {
            $result = $gateway->confirm($request, self::idempotencyKey($setup, $data->payload));
        } catch (GatewayUnavailableException $exception) {
            $this->recordResult->execute($setup, MethodSetupResult::requiresAction($nextAction));

            throw $exception;
        } catch (Throwable $exception) {
            report(MethodSetupOutcomeUnknownException::for($setup->public_id, 'confirm', class_basename($exception)));

            return $setup->load('method');
        }

        if ($result->outcome === GatewayOutcome::NotSent) {
            $this->recordResult->execute($setup, MethodSetupResult::requiresAction($nextAction));

            throw GatewayUnavailableException::notSent($gateway->name());
        }

        return $this->recordResult->execute($setup, $result)->load('method');
    }

    /**
     * `{public_id}:confirm:` and the start of the payload's SHA-256, at most
     * 64 characters: the same payload confirms once.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function idempotencyKey(MethodSetupModel $setup, array $payload): string
    {
        $prefix = $setup->public_id.':confirm:';

        return $prefix.substr(hash('sha256', Fingerprint::canonical($payload)), 0, max(16, 64 - strlen($prefix)));
    }
}
