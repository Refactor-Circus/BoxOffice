<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payable\Services\PayableRegistry;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CancelPaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CapturePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreatePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreateRefundData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Support\StoredMethods;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CancelPaymentApproval;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CapturePaymentApproval;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CreatePaymentApproval;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CreateRefundApproval;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\DeleteMethodApproval;

/**
 * The JSON API's gated operations (D-14): each decides, by
 * `ApprovalTriggers`, whether the call needs an approval, and if so runs
 * its work through `ActionApprovals::http()` with the operation's
 * parameters (the amount pinned, see `ApprovalAmounts`). Called from a
 * request's `persist()`, outside any transaction. The holder is always the
 * signed-in caller: staff approve what they do to another payer's money
 * with their own factor.
 */
final readonly class OperationApprovals
{
    public function __construct(
        private ActionApprovals $approvals,
        private ApprovalTriggers $triggers,
    ) {}

    /**
     * `POST payments`: gated when the caller pays for another payer.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    public function createPayment(Request $request, CreatePaymentData $data, Payer $payer, Closure $work): mixed
    {
        $actor = $this->actor($request);

        if ($actor === null || ! $this->triggers->actsForAnotherPayer($actor, $payer)) {
            return $work();
        }

        return $this->approvals->http($request, CreatePaymentApproval::KEY, $actor, self::createPaymentParameters($data, $payer), $work);
    }

    /**
     * `POST payments/{payment}/captures`: gated for staff on another
     * payer's payment.
     *
     * @template TResult
     *
     * @param  Closure(CapturePaymentData): TResult  $work
     * @return TResult
     */
    public function capture(Request $request, PaymentModel $payment, CapturePaymentData $data, Closure $work): mixed
    {
        $actor = $this->actor($request);

        if ($actor === null || ! $this->triggers->actsForAnotherPayer($actor, $payment)) {
            return $work($data);
        }

        $pinned = ApprovalAmounts::capture($payment, $data);

        return $this->approvals->http($request, CapturePaymentApproval::KEY, $actor,
            CapturePaymentApproval::parameters($payment, $pinned, ApprovalAmounts::of($pinned->amount, $payment)),
            static fn (): mixed => $work($pinned));
    }

    /**
     * `POST payments/{payment}/cancel`: gated for staff on another payer's
     * payment.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    public function cancel(Request $request, PaymentModel $payment, CancelPaymentData $data, Closure $work): mixed
    {
        $actor = $this->actor($request);

        if ($actor === null || ! $this->triggers->actsForAnotherPayer($actor, $payment)) {
            return $work();
        }

        return $this->approvals->http($request, CancelPaymentApproval::KEY, $actor, CancelPaymentApproval::parameters($payment, $data), $work);
    }

    /**
     * `POST payments/{payment}/refunds`: gated for staff on another payer's
     * payment, and for any refund at or over the currency's threshold.
     *
     * @template TResult
     *
     * @param  Closure(CreateRefundData): TResult  $work
     * @return TResult
     */
    public function refund(Request $request, PaymentModel $payment, CreateRefundData $data, Closure $work): mixed
    {
        $actor = $this->actor($request);

        if ($actor === null) {
            return $work($data);
        }

        $pinned = ApprovalAmounts::refund($payment, $data);
        $amount = ApprovalAmounts::of($pinned->amount, $payment);

        // Nothing left to refund: let the action refuse it at once.
        if ($amount['value'] === 0 || (! $this->triggers->actsForAnotherPayer($actor, $payment) && ! $this->triggers->refundNeedsApproval($amount))) {
            return $work($data);
        }

        return $this->approvals->http($request, CreateRefundApproval::KEY, $actor,
            CreateRefundApproval::parameters($payment, $pinned, $amount),
            static fn (): mixed => $work($pinned));
    }

    /**
     * `DELETE methods/{method}`: gated for staff removing another payer's
     * method.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    public function deleteMethod(Request $request, MethodModel $method, Closure $work): mixed
    {
        $actor = $this->actor($request);

        if ($actor === null || ! $this->triggers->actsForAnotherPayer($actor, $method)) {
            return $work();
        }

        return $this->approvals->http($request, DeleteMethodApproval::KEY, $actor, DeleteMethodApproval::parameters($method), $work);
    }

    /**
     * What a new payment is bound to: the payable priced for the payer and
     * the stored method it charges. A selection the payable refuses, or a
     * method that is not the payer's, fails validation here, before any
     * approval is asked for.
     *
     * @return array<string, mixed>
     */
    public static function createPaymentParameters(CreatePaymentData $data, Payer $payer): array
    {
        $prepared = app(PayableRegistry::class)->get($data->payableType)->prepare($payer, $data->payable);
        $stored = $data->storedMethodId();

        return CreatePaymentApproval::parameters($data, $payer, $prepared, $stored === null ? null : StoredMethods::find($stored, $payer));
    }

    /**
     * The signed-in caller, while approvals are on; null runs the work
     * ungated.
     */
    private function actor(Request $request): ?Authenticatable
    {
        $user = $request->user();

        return $this->approvals->enabled() && $user instanceof Authenticatable ? $user : null;
    }
}
