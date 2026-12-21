<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Mcp\Requests;

use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Method\Actions\ListMethodsAction;
use RefactorCircus\BoxOffice\Domains\Method\Data\ListMethodsData;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodResource;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Mcp\Request;

/**
 * `list-payment-methods-tool`: the caller's stored methods; another payer's
 * with `manage_any_method` (and authorization on), as `GET methods`
 * answers. Never a token or billing address.
 */
final class ListPaymentMethodsMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', MethodModel::class);
    }

    protected function rules(): array
    {
        return ListMethodsData::rules();
    }

    protected function respond(array $validated): ResponseFactory
    {
        $data = ListMethodsData::fromValidated($validated);

        return MethodResource::collection(app(ListMethodsAction::class)->execute($data, $this->payerFor($data)))->toStructuredResponse();
    }

    /**
     * @throws AuthorizationException
     */
    private function payerFor(ListMethodsData $data): Payer
    {
        if (! $data->namesPayer()) {
            return $this->payer();
        }

        if (config('box-office.authorization.enabled') !== true || ! $this->holds('manage_any_method')) {
            throw new AuthorizationException;
        }

        return new Payer((string) $data->payerType, (string) $data->payerId);
    }
}
