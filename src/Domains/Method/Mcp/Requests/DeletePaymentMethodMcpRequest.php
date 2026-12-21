<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Mcp\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Method\Actions\DeleteMethodAction;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodResource;
use RefactorCircus\BoxOffice\Mcp\WriteOperation;
use RefactorCircus\BoxOffice\Mcp\WriteRequest;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\DeleteMethodApproval;

/**
 * `delete-payment-method-tool`: remove a stored method and disable its
 * token at the gateway, as `DELETE methods/{method}` does. Answers the
 * removed method.
 */
final class DeletePaymentMethodMcpRequest extends WriteRequest
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('delete', $this->storedMethod());
    }

    protected function tool(): string
    {
        return 'delete-payment-method-tool';
    }

    protected function inputRules(): array
    {
        return ['method' => ['required', 'string', 'max:64']];
    }

    protected function operation(array $validated): WriteOperation
    {
        $method = $this->storedMethod();

        // Found removed only so a repeat under the same key replays: a new
        // key on a removed method finds nothing.
        if ($method->trashed()) {
            throw (new ModelNotFoundException)->setModel(MethodModel::class);
        }

        return new WriteOperation(
            DeleteMethodApproval::KEY,
            DeleteMethodApproval::parameters($method),
            static fn (): MethodModel => app(DeleteMethodAction::class)->execute($method),
            static fn (mixed $removed): ResponseFactory => (new MethodResource($removed))->toStructuredResponse(),
        );
    }

    /**
     * The stored method the call names, removed ones included.
     */
    private function storedMethod(): MethodModel
    {
        $id = $this->get('method');

        return MethodModel::query()->withTrashed()->where('public_id', is_string($id) ? $id : '')->firstOrFail();
    }
}
