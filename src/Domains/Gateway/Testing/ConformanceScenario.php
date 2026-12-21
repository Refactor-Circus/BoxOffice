<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Testing;

/**
 * The situations every driver must answer the same way. A harness arranges
 * its driver (scripts a fake, fakes HTTP responses) for each one.
 */
enum ConformanceScenario: string
{
    case AuthorizeAuthorised = 'authorize_authorised';
    case AuthorizeRefused = 'authorize_refused';
    case AuthorizeActionRequired = 'authorize_action_required';
    case AuthorizeUnknown = 'authorize_unknown';
    case AuthorizeNotSent = 'authorize_not_sent';
    case Confirm = 'confirm';
    case CapturePartial = 'capture_partial';
    case Cancel = 'cancel';
    case Refund = 'refund';
    case Setup = 'setup';
    case Session = 'session';
    case DisableToken = 'disable_token';
    case Notification = 'notification';
}
