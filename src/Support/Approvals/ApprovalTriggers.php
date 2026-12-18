<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * When a JSON API call needs an approval (shape.md D-14 defaults), while
 * `box-office.guardian.enabled` is on:
 *
 * - staff acting on another payer: paying for them, capturing, voiding or
 *   refunding their payment, or removing their method;
 * - any refund at or over `box-office.guardian.refund_threshold.{CURRENCY}`
 *   (minor units); a currency the map leaves out gates every refund.
 *
 * Every MCP write is gated, whoever calls it. Which of these Guardian then
 * enforces, and how, is Guardian approval policy.
 */
final readonly class ApprovalTriggers
{
    public function __construct(
        private Repository $config,
        private PayerResolver $payers,
    ) {}

    public function enabled(): bool
    {
        return $this->config->get('box-office.guardian.enabled') === true;
    }

    /**
     * Whether the actor acts on a payer other than their own: the record
     * (`payer_type`, `payer_id`) is not owned by the payer the actor
     * resolves to.
     */
    public function actsForAnotherPayer(?Authenticatable $actor, Model|Payer $record): bool
    {
        if ($actor === null) {
            return false;
        }

        $own = $this->payers->forActor($actor);

        return $record instanceof Payer ? ! $own->is($record) : ! $own->owns($record);
    }

    /**
     * Whether a refund of this amount needs an approval by size alone.
     *
     * @param  array{value: int, currency: string}  $amount
     */
    public function refundNeedsApproval(array $amount): bool
    {
        $thresholds = $this->config->get('box-office.guardian.refund_threshold');
        $thresholds = is_array($thresholds) ? array_change_key_case($thresholds, CASE_UPPER) : [];
        $threshold = $thresholds[strtoupper($amount['currency'])] ?? null;

        if (! is_int($threshold) && ! (is_string($threshold) && ctype_digit($threshold))) {
            return true;
        }

        return $amount['value'] >= (int) $threshold;
    }
}
