<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Feature\Operations;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\BoxOffice\Domains\Payment\Contracts\CancelAuthorizer;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * A host's cancel authorizer that lets nobody void a payment.
 */
final class RefusingCancelAuthorizer implements CancelAuthorizer
{
    public function allows(Authenticatable $actor, PaymentModel $payment): bool
    {
        return false;
    }
}
