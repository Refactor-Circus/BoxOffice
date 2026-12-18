<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payment\Contracts\CancelAuthorizer;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Authorization\BoxOfficeAbilities;
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * The payer may void their own payment; anyone else needs the
 * `cancel_payment` ability (`box-office.payments.cancel`). With
 * `box-office.authorization.enabled` off every caller holds it.
 */
final class DefaultCancelAuthorizer implements CancelAuthorizer
{
    public function __construct(
        private readonly PayerResolver $payers,
        private readonly PackageRegistry $packages,
    ) {}

    public function allows(Authenticatable $actor, PaymentModel $payment): bool
    {
        if ($this->payers->forActor($actor)->owns($payment)) {
            return true;
        }

        $package = $this->packages->for(self::class);

        return $package !== null && Authorizer::for($package)->allows($actor, BoxOfficeAbilities::name('cancel_payment'));
    }
}
