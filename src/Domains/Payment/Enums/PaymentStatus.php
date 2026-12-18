<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Enums;

/**
 * Where a payment's authorisation is, after Stripe's PaymentIntent, plus
 * `unknown`: the gateway's outcome is not known (a timeout after sending, a
 * 5xx), so the payment is never sent again and waits for a webhook, a status
 * lookup or an operator.
 *
 * The allowed moves are declared once, in `TRANSITIONS`:
 *
 *     requires_payment_method ─┬─> requires_action ─┬─> processing ─┬─> requires_capture ─> succeeded
 *                              │                     │               └─> succeeded
 *                              └─> (any later state; sessions learn their outcome by webhook)
 *     unknown ──> any resolved state
 *     succeeded, canceled, failed: terminal
 *
 * - `requires_payment_method` (a session waiting for the shopper) may move to
 *   any later state, since a session's outcome arrives by webhook.
 * - `requires_action` and `processing` may move to each other (an
 *   asynchronous method may still ask for authentication), or on.
 * - `requires_capture` (funds held) may only be captured (`succeeded`),
 *   voided (`canceled`) or lost (`failed`: the authorisation expired or the
 *   gateway refused it later). It never becomes `unknown`: an unclear capture
 *   or void is tracked on the capture, not on the held authorisation.
 * - `unknown` may move to any resolved state except
 *   `requires_payment_method`, which no gateway answer can mean.
 * - Terminal states never move: captures, refunds and disputes still attach
 *   to them as their own records. A failed payment is retried as a new one.
 *
 * A move to the same state is not a transition: callers treat it as a
 * repeat of what they already recorded.
 */
enum PaymentStatus: string
{
    case RequiresPaymentMethod = 'requires_payment_method';
    case RequiresAction = 'requires_action';
    case Processing = 'processing';
    case RequiresCapture = 'requires_capture';
    case Succeeded = 'succeeded';
    case Canceled = 'canceled';
    case Failed = 'failed';
    case Unknown = 'unknown';

    /**
     * Every allowed move, by the state it leaves.
     *
     * @var array<string, list<string>>
     */
    private const array TRANSITIONS = [
        'requires_payment_method' => ['requires_action', 'processing', 'requires_capture', 'succeeded', 'canceled', 'failed', 'unknown'],
        'requires_action' => ['processing', 'requires_capture', 'succeeded', 'canceled', 'failed', 'unknown'],
        'processing' => ['requires_action', 'requires_capture', 'succeeded', 'canceled', 'failed', 'unknown'],
        'requires_capture' => ['succeeded', 'canceled', 'failed'],
        'unknown' => ['requires_action', 'processing', 'requires_capture', 'succeeded', 'canceled', 'failed'],
        'succeeded' => [],
        'canceled' => [],
        'failed' => [],
    ];

    /**
     * Whether a payment in this state may move to the other.
     */
    public function canTransitionTo(self $to): bool
    {
        return in_array($to->value, self::TRANSITIONS[$this->value], true);
    }

    /**
     * Every state this one may move to.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return array_map(self::from(...), self::TRANSITIONS[$this->value]);
    }

    /**
     * Whether the authorisation is finished: nothing moves it again.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Succeeded, self::Canceled, self::Failed], true);
    }

    /**
     * Whether the funds are held or taken: the payment is secured, so the
     * payable's order can go ahead.
     */
    public function isSecured(): bool
    {
        return $this === self::RequiresCapture || $this === self::Succeeded;
    }
}
