<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Console\Commands;

use Illuminate\Console\Command;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ListPaymentEventsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ShowPaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListPaymentEventsData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Resources\GatewayEventResource;

/**
 * Everything an operator needs before a recovery, read-only: the payment
 * as the API shows it (lines, captures, refunds, disputes), its gateway
 * events, its follow-ups and its past recoveries. It calls no gateway.
 */
final class InspectPaymentCommand extends Command
{
    public const string READ_ONLY = 'Read-only: nothing was changed.';

    protected $signature = 'box-office:inspect
        {payment : The payment\'s public id (pay_...) or merchant reference}';

    protected $description = 'Show a BoxOffice payment, its events, follow-ups and recoveries (read-only)';

    public function handle(ShowPaymentAction $show, ListPaymentEventsAction $events): int
    {
        $reference = $this->text('payment');
        $payment = PaymentModel::query()->where('public_id', $reference)->orWhere('merchant_reference', $reference)->first();

        if (! $payment instanceof PaymentModel) {
            $this->components->error(sprintf('No payment [%s].', $reference));
            $this->line(self::READ_ONLY);

            return self::FAILURE;
        }

        $payment = $show->execute($payment);

        $this->components->info('Payment');
        $this->line((string) json_encode((new PaymentResource($payment))->resolve(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $this->components->info('Gateway events');
        $this->table(['Id', 'Category', 'Type', 'Status', 'Error', 'Occurred'], array_map(
            static function (mixed $event): array {
                $view = $event instanceof GatewayEventModel ? (new GatewayEventResource($event))->resolve() : [];

                return [$view['id'] ?? '', $view['category'] ?? '', $view['type'] ?? '', $view['status'] ?? '', $view['error_code'] ?? '-', $view['occurred_at'] ?? '-'];
            },
            $events->execute($payment, ListPaymentEventsData::from(['per_page' => 100]))->items(),
        ));

        $this->components->info('Follow-ups');
        $this->table(['Name', 'State', 'Attempts', 'Error', 'Reconciliation', 'Lease expires', 'Updated'], FollowUpModel::query()
            ->where('payment_id', $payment->id)
            ->orderBy('id')
            ->get()
            ->map(static fn (FollowUpModel $followUp): array => [
                $followUp->name,
                $followUp->state->value,
                $followUp->attempts,
                $followUp->error_code ?? '-',
                $followUp->reconciliation->value ?? '-',
                $followUp->lease_expires_at?->toIso8601String() ?? '-',
                $followUp->updated_at?->toIso8601String() ?? '-',
            ])
            ->all());

        $this->components->info('Recoveries');
        $this->table(['When', 'Subject', 'Operation', 'Actor', 'Outcome'], RecoveryModel::query()
            ->where('payment_id', $payment->id)
            ->orderBy('id')
            ->get()
            ->map(static fn (RecoveryModel $recovery): array => [
                $recovery->created_at?->toIso8601String() ?? '-',
                $recovery->subject_type.' '.$recovery->subject_id,
                $recovery->operation,
                $recovery->actor === '' ? '-' : $recovery->actor,
                $recovery->outcome,
            ])
            ->all());

        $this->line(self::READ_ONLY);

        return self::SUCCESS;
    }

    private function text(string $argument): string
    {
        $value = $this->argument($argument);

        return is_string($value) ? $value : '';
    }
}
