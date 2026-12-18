<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Mcp\Requests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CreatePaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreatePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentResult;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\PaymentStatus;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentResource;
use RefactorCircus\BoxOffice\Domains\Payment\Support\PaymentInputRules;
use RefactorCircus\BoxOffice\Mcp\Request;
use RefactorCircus\BoxOffice\Mcp\WriteOperation;
use RefactorCircus\BoxOffice\Mcp\WriteRequest;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CreatePaymentApproval;
use RefactorCircus\BoxOffice\Support\Approvals\OperationApprovals;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\BoxOffice\Support\Rules\ProhibitsCardData;

/**
 * `create-payment-tool`: pay a payable with one of the caller's stored
 * methods, as `POST payments` does with `{"stored": "pm_..."}`. Agents
 * never handle card entry: a gateway payload or any card field is refused.
 * The payment's own failure answers `payment_declined` (or
 * `gateway_unavailable`) with the payment, as over HTTP.
 */
final class CreatePaymentMcpRequest extends WriteRequest
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('create', PaymentModel::class);
    }

    protected function tool(): string
    {
        return 'create-payment-tool';
    }

    protected function inputRules(): array
    {
        $type = $this->get('payable_type');

        return PaymentInputRules::payable(is_string($type) ? $type : null) + [
            'payment_method' => ['required', 'string', 'max:64'],
            'capture_method' => ['sometimes', 'nullable', Rule::enum(CaptureMethod::class)],
            'gateway_payload' => ['prohibited'],
        ] + ProhibitsCardData::topLevel();
    }

    protected function operation(array $validated): WriteOperation
    {
        $caller = $this->caller();
        $payer = $this->payer();
        $payable = $validated['payable'] ?? [];
        $captureMethod = $validated['capture_method'] ?? null;

        $data = new CreatePaymentData(
            payableType: is_string($validated['payable_type'] ?? null) ? $validated['payable_type'] : '',
            payable: is_array($payable) ? $payable : [],
            paymentMethod: ['stored' => is_string($validated['payment_method'] ?? null) ? $validated['payment_method'] : ''],
            captureMethod: is_string($captureMethod) ? CaptureMethod::from($captureMethod) : null,
        );

        return new WriteOperation(
            CreatePaymentApproval::KEY,
            OperationApprovals::createPaymentParameters($data, $payer),
            static fn (): PaymentModel => app(CreatePaymentAction::class)->execute($data, $payer, $caller instanceof Model ? $caller : null),
            static fn (mixed $payment): Response|ResponseFactory => self::answer($payment),
        );
    }

    private static function answer(mixed $payment): Response|ResponseFactory
    {
        if (! $payment instanceof PaymentModel) {
            return Response::error('The payment was not made.');
        }

        $payment->loadMissing(['lines', 'method']);
        $resource = new PaymentResource($payment);

        if ($payment->status !== PaymentStatus::Failed) {
            return $resource->toStructuredResponse();
        }

        $problem = $payment->failure_code === PaymentResult::GATEWAY_UNAVAILABLE
            ? Problem::make('gateway_unavailable', 503, $payment->failure_message)
            : Problem::make('payment_declined', 402, $payment->failure_message);

        return Request::problem($problem->with(['payment' => $resource->resolve(request())])->toArray());
    }
}
