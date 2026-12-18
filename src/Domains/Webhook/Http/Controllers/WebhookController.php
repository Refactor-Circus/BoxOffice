<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Http\Controllers;

use RefactorCircus\BoxOffice\Domains\Webhook\Http\Requests\ReceiveWebhookRequest;
use Symfony\Component\HttpFoundation\Response;

final class WebhookController
{
    public function receive(ReceiveWebhookRequest $request): Response
    {
        return $request->persist();
    }
}
