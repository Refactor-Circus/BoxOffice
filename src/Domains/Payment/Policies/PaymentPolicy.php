<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Policies\Policy;

/**
 * Answers `$user->can(...)` for payments.
 *
 * Payers see, confirm and void their own payments; `view_any_payment` opens
 * everyone's. Paying needs `create_payment`; capturing and refunding are
 * staff operations (`capture_payment`, `refund_payment`), and voiding someone
 * else's payment needs `cancel_payment`. Ability names are read from
 * `box-office.abilities`. The policies of a payment's lines, claims,
 * captures, refunds, disputes, follow-ups and recoveries defer to this one.
 */
class PaymentPolicy extends Policy
{
    /**
     * Listing payments: a payer's own with `view_payment`, everyone's with
     * `view_any_payment` (the listing narrows to what the caller may see).
     */
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'view_payment') || $this->holds($user, 'view_any_payment');
    }

    public function view(Model $user, PaymentModel $payment): bool
    {
        return $this->isPayer($user, $payment) || $this->holds($user, 'view_any_payment');
    }

    public function create(Model $user): bool
    {
        return $this->holds($user, 'create_payment');
    }

    /**
     * Confirming a payment after 3-D Secure.
     */
    public function update(Model $user, PaymentModel $payment): bool
    {
        return $this->isPayer($user, $payment) || $this->holds($user, 'view_any_payment');
    }

    public function capture(Model $user, PaymentModel $payment): bool
    {
        return $this->holds($user, 'capture_payment');
    }

    /**
     * The payer may void their own payment; anyone else needs
     * `cancel_payment`. The bindable CancelAuthorizer narrows this further.
     */
    public function cancel(Model $user, PaymentModel $payment): bool
    {
        return $this->isPayer($user, $payment) || $this->holds($user, 'cancel_payment');
    }

    public function refund(Model $user, PaymentModel $payment): bool
    {
        return $this->holds($user, 'refund_payment');
    }
}
