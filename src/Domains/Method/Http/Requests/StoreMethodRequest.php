<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Method\Actions\SetupMethodAction;
use RefactorCircus\BoxOffice\Domains\Method\Data\SetupMethodData;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Support\MethodSetupResponse;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Http\Requests\Request;

/**
 * `POST methods`: save a payment method for the caller's payer. Answers
 * `201` with the method, `202` with the setup while it waits for the payer
 * or the gateway, `402 method_declined` or `503 gateway_unavailable` with
 * the setup.
 */
final class StoreMethodRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('create', MethodModel::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return SetupMethodData::rules();
    }

    public function persist(): JsonResponse
    {
        $data = SetupMethodData::fromValidated([...$this->validated(), 'ip_address' => $this->ip(), 'user_agent' => $this->userAgent()]);

        $setup = app(SetupMethodAction::class)->execute($data, app(PayerResolver::class)->forRequest($this));

        return MethodSetupResponse::created($setup);
    }

    /**
     * Raw bank numbers lose their spaces, dots and dashes before they are
     * checked.
     */
    protected function prepareForValidation(): void
    {
        $this->replace(SetupMethodData::normalise($this->all()));
    }
}
