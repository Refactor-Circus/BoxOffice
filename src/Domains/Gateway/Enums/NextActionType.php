<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Enums;

/**
 * What the client must do before a payment or setup can continue: follow a
 * redirect, run a 3DS2 device fingerprint, show a 3DS2 challenge, or wait
 * (a voucher, a bank app, a QR code).
 */
enum NextActionType: string
{
    case Redirect = 'redirect';
    case ThreeDsFingerprint = 'three_ds_fingerprint';
    case ThreeDsChallenge = 'three_ds_challenge';
    case Await = 'await';
}
