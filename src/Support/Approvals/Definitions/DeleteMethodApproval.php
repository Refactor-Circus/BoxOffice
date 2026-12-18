<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals\Definitions;

use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Support\Approvals\ApprovalSummary;

/**
 * `box-office.method.delete`: remove a stored method and disable its token
 * at the gateway. There is no amount.
 */
final class DeleteMethodApproval extends ApprovalDefinition
{
    public const string KEY = 'box-office.method.delete';

    public function title(): string
    {
        return 'Remove a saved payment method';
    }

    /**
     * @return array<string, mixed>
     */
    public static function parameters(MethodModel $method): array
    {
        return [
            'payer' => ApprovalSummary::payerLabel(new Payer($method->payer_type, $method->payer_id)),
            'method' => ApprovalSummary::method($method),
            'method_id' => $method->public_id,
        ];
    }

    protected function extraLines(array $parameters): array
    {
        return self::line($parameters, 'method_id', 'Saved method');
    }
}
