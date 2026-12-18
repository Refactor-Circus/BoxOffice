<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Requests;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Method\Actions\ListMethodsAction;
use RefactorCircus\BoxOffice\Domains\Method\Data\ListMethodsData;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Resources\MethodResource;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Http\Requests\Request;

/**
 * `GET methods`: the caller's own stored methods. With `manage_any_method`
 * (and authorization on) `payer_type` and `payer_id` name another payer;
 * without it naming one is forbidden.
 */
final class IndexMethodsRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', MethodModel::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ListMethodsData::rules();
    }

    public function persist(): JsonResponse
    {
        $data = ListMethodsData::fromValidated($this->validated());

        $methods = app(ListMethodsAction::class)->execute($data, $this->payer($data));

        return MethodResource::collection($methods)->response();
    }

    /**
     * @throws AuthorizationException
     */
    private function payer(ListMethodsData $data): Payer
    {
        if (! $data->namesPayer()) {
            return app(PayerResolver::class)->forRequest($this);
        }

        if (config('box-office.authorization.enabled') !== true || ! $this->holds('manage_any_method')) {
            throw new AuthorizationException('Listing another payer\'s methods needs the manage-any ability.');
        }

        return new Payer((string) $data->payerType, (string) $data->payerId);
    }
}
