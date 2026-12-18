<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Data;

use InvalidArgumentException;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\EnhancedData;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * A payer's selection, priced by its payable: the lines, the total (in the
 * payable's currency, which becomes the payment's), the claim scope the
 * line keys are claimed in, and optionally a forced capture method, the
 * method types allowed (empty: any), level 2/3 data, a display name and a
 * merchant reference (at most 64 characters; default the payment's public
 * id).
 *
 * The lines are never empty, have distinct keys, share the total's
 * currency and add up to it, so receipts and claims always match the
 * amount charged.
 */
final readonly class PreparedPayable
{
    /**
     * @param  list<PayableLine>  $lines
     * @param  list<string>  $methodTypes
     */
    public function __construct(
        public array $lines,
        public Money $total,
        public string $displayName,
        public string $claimScope = 'default',
        public ?CaptureMethod $captureMethod = null,
        public array $methodTypes = [],
        public ?EnhancedData $enhancedData = null,
        public ?string $merchantReference = null,
    ) {
        if ($lines === []) {
            throw new InvalidArgumentException('A prepared payable needs at least one line.');
        }

        if ($claimScope === '' || strlen($claimScope) > 64) {
            throw new InvalidArgumentException('A claim scope must be 1 to 64 characters.');
        }

        if ($merchantReference !== null && ($merchantReference === '' || strlen($merchantReference) > 64)) {
            throw new InvalidArgumentException('A merchant reference must be 1 to 64 characters.');
        }

        if (! $total->isPositive()) {
            throw new InvalidArgumentException('A prepared payable\'s total must be positive.');
        }

        $sum = Money::zero($total->currency);
        $keys = [];

        foreach ($lines as $line) {
            $sum = $sum->add($line->amount);
            $keys[$line->key] = true;
        }

        if (count($keys) !== count($lines)) {
            throw new InvalidArgumentException('A prepared payable\'s line keys must be distinct.');
        }

        if (! $sum->equals($total)) {
            throw new InvalidArgumentException('A prepared payable\'s lines must add up to its total.');
        }
    }

    /**
     * Whether a method type may pay for it.
     */
    public function allowsMethodType(string $type): bool
    {
        return $this->methodTypes === [] || in_array($type, $this->methodTypes, true);
    }
}
