<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Contracts;

use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayNotification;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Verifies and reads a gateway's webhook requests.
 *
 * `parse()` reads the raw body, verifies every signature in constant time
 * against the current and previous secret, checks the environment, and
 * drops items for another account. It throws a 503 `HttpException` when
 * no secret is configured (an unsigned notification is never trusted), a
 * 403 on a bad signature or the wrong environment, and a 400 on a body it
 * cannot read. `acknowledge()` is the reply the gateway expects, sent
 * before any processing.
 */
interface NotificationParser
{
    /**
     * @return list<GatewayNotification>
     *
     * @throws HttpException
     */
    public function parse(Request $request): array;

    public function acknowledge(): Response;
}
