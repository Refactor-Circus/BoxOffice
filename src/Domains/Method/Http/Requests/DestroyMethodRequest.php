<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Http\Requests;

use Illuminate\Http\Response;
use RefactorCircus\BoxOffice\Domains\Method\Actions\DeleteMethodAction;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Support\Approvals\OperationApprovals;

/**
 * `DELETE methods/{method}`: remove a stored method, disabling its token at
 * the gateway. Answers `204`, `422` when the removal guard refuses, or
 * `503 gateway_unavailable` when the token could not be disabled (the
 * method stays). Staff removing another payer's method need an approval
 * while Guardian approvals are on (`403 approval_required`, D-14).
 */
final class DestroyMethodRequest extends MethodRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('delete', $this->storedMethod());
    }

    public function persist(): Response
    {
        $method = $this->storedMethod();

        app(OperationApprovals::class)->deleteMethod($this, $method, static fn (): MethodModel => app(DeleteMethodAction::class)->execute($method));

        return response()->noContent();
    }
}
