<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Idempotency\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Idempotency\Exceptions\IdempotencyKeyInvalidException;
use RefactorCircus\BoxOffice\Domains\Idempotency\Exceptions\IdempotencyKeyMissingException;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyGuard;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\ActorKey;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\Fingerprint;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\IdempotentResponse;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\RequestKey;
use RefactorCircus\BoxOffice\Support\Approvals\ActionApprovals;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes a `POST` or `DELETE` route idempotent with the `Idempotency-Key`
 * header (IETF draft-ietf-httpapi-idempotency-key-header, Stripe's
 * semantics). Alias `box-office.idempotent`; list it after the
 * authentication middleware, because keys are scoped to the signed-in
 * actor. Other methods pass through untouched.
 *
 * - No header: 400 `idempotency_key_missing` while
 *   `box-office.idempotency.required` is on; otherwise the request runs
 *   without idempotency (its request key is random).
 * - A header that is not 1 to 255 visible ASCII characters: 400
 *   `idempotency_key_invalid`.
 * - Otherwise `IdempotencyGuard` runs the request once per (actor, route
 *   name, key) and fingerprint: a repeat replays the stored status,
 *   `Content-Type`, `Location` and body with `Idempotent-Replayed: true`;
 *   another fingerprint answers 422 `idempotency_key_reused`; a repeat
 *   while the first runs answers 409 `idempotency_in_progress`.
 */
final readonly class RequireIdempotency
{
    public const string ALIAS = 'box-office.idempotent';

    public const string HEADER = 'Idempotency-Key';

    public const string REPLAYED_HEADER = 'Idempotent-Replayed';

    /**
     * @var list<string>
     */
    private const array METHODS = ['POST', 'DELETE'];

    /**
     * The response headers stored for replay.
     *
     * @var list<string>
     */
    private const array STORED_HEADERS = ['Content-Type', 'Location'];

    public function __construct(
        private IdempotencyGuard $guard,
        private IdempotencyContext $context,
        private Repository $config,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), self::METHODS, true)) {
            return $next($request);
        }

        $this->context->reset();

        $key = $request->headers->get(self::HEADER);

        if ($key === null) {
            if ($this->config->get('box-office.idempotency.required', true) !== false) {
                throw IdempotencyKeyMissingException::make();
            }

            return $next($request);
        }

        if (! RequestKey::isValidIdempotencyKey($key)) {
            throw IdempotencyKeyInvalidException::make();
        }

        $route = $request->route();
        $routeName = $route?->getName() ?? $request->getMethod().' '.($route?->uri() ?? $request->path());
        $parameters = $route?->originalParameters() ?? [];

        $response = null;

        $outcome = $this->guard->run(
            ActorKey::of($request->user()),
            $routeName,
            $key,
            Fingerprint::of($request->getMethod(), $routeName, $parameters, $this->body($request)),
            function () use ($next, $request, &$response): IdempotentResponse {
                $response = $next($request);

                return $this->capture($response);
            },
        );

        if (! $outcome->replayed && $response instanceof Response) {
            return $response;
        }

        return new Response($outcome->body, $outcome->status, [...$outcome->headers, self::REPLAYED_HEADER => 'true']);
    }

    /**
     * The request body, JSON or form, without query string or files, and
     * without the fields that answer an approval (`approval_id`,
     * `approval_code`, ...): answering one is retrying the same request, so
     * a retry that carries the answer, or a replay without it, keeps the
     * same fingerprint.
     *
     * @return array<array-key, mixed>
     */
    private function body(Request $request): array
    {
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();

        return array_diff_key($body, array_flip(ActionApprovals::ANSWER_FIELDS));
    }

    private function capture(Response $response): IdempotentResponse
    {
        $headers = [];

        foreach (self::STORED_HEADERS as $name) {
            $value = $response->headers->get($name);

            if ($value !== null) {
                $headers[$name] = $value;
            }
        }

        $body = $response->getContent();

        return new IdempotentResponse($response->getStatusCode(), $headers, $body === false ? '' : $body);
    }
}
