<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Webhook\Http\Requests;

use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Webhook\Actions\RecordGatewayEventsAction;
use RefactorCircus\BoxOffice\Http\Requests\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * `POST {webhooks.prefix}/{gateway}` (and `/{gateway}/tokens`, for
 * gateways that send token notifications to their own URL): a gateway's
 * notification (AC 43).
 *
 * Nobody signs in: the gateway's `NotificationParser` verifies every
 * signature over the raw body (`getContent()`, which string-trimming
 * middleware never changes), answering `503` while the gateway has no
 * webhook secret, `403` on a bad signature or environment and `400` on a
 * body it cannot read. Verified notifications are stored and queued, and
 * the gateway's acknowledgement is answered before any of them is
 * processed. An unknown gateway is `404`.
 */
final class ReceiveWebhookRequest extends Request
{
    public function authorize(): bool
    {
        return true;
    }

    public function persist(): Response
    {
        $gateway = $this->gateway();
        $parser = $gateway->notifications();

        app(RecordGatewayEventsAction::class)->execute($gateway, $parser->parse($this));

        return $parser->acknowledge();
    }

    private function gateway(): Gateway
    {
        $gateways = app(GatewayManager::class);
        $name = $this->route('gateway');

        if (! is_string($name) || (! $gateways->isFaked() && ! in_array($name, $gateways->names(), true))) {
            throw new NotFoundHttpException;
        }

        return $gateways->gateway($name);
    }
}
