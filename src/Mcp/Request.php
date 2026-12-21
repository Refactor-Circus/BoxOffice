<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Mcp;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\PayerResolver;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Authorization\BoxOfficeAbilities;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;
use RefactorCircus\Keystone\Mcp\Requests\Request as KeystoneRequest;

/**
 * Base MCP request for BoxOffice's tools.
 *
 * Keystone's request authorizes, validates and marks the call as coming
 * from the `mcp` surface (or keeps `cortex` for an agent). This adds what
 * payments need: the caller's payer, a payment named by its public id, the
 * `box-office.*` abilities, and BoxOffice's RFC 9457 problems answered as
 * the tool's structured error, so an agent can branch on `type`.
 */
abstract class Request extends KeystoneRequest
{
    /**
     * Handle the validated tool call.
     *
     * @param  array<string, mixed>  $validated
     */
    abstract protected function respond(array $validated): Response|ResponseFactory;

    /**
     * @param  array<string, mixed>  $validated
     */
    final protected function handle(array $validated): Response|ResponseFactory
    {
        try {
            return $this->respond($validated);
        } catch (AuthenticationException|AuthorizationException) {
            return Response::error('Unauthorized.');
        } catch (ProblemException $exception) {
            return self::problem(Problem::fromException($exception)->toArray());
        }
    }

    /**
     * A problem document as the tool's error: its detail (else title) as
     * the text, the document as structured content.
     *
     * @param  array<string, mixed>  $problem
     */
    public static function problem(array $problem): ResponseFactory
    {
        $text = $problem['detail'] ?? $problem['title'] ?? 'The call failed.';

        return Response::make(Response::error(is_string($text) ? $text : 'The call failed.'))->withStructuredContent($problem);
    }

    /**
     * The signed-in caller.
     *
     * @throws AuthenticationException
     */
    protected function caller(): Authenticatable
    {
        $user = $this->user();

        return $user instanceof Authenticatable ? $user : throw new AuthenticationException;
    }

    /**
     * The payer the caller acts as (the bound `PayerResolver`).
     *
     * @throws AuthenticationException
     */
    protected function payer(): Payer
    {
        return app(PayerResolver::class)->forActor($this->caller());
    }

    /**
     * The payment the call names by its public id (`payment`).
     */
    protected function payment(): PaymentModel
    {
        $id = $this->get('payment');

        return PaymentModel::query()->where('public_id', is_string($id) ? $id : '')->firstOrFail();
    }

    /**
     * Whether the caller holds the ability configured under
     * `box-office.abilities.{key}`; everyone does while authorization is
     * off.
     */
    protected function holds(string $key): bool
    {
        return $this->authorizer()->allows($this->user(), BoxOfficeAbilities::name($key));
    }

    /**
     * The rule for a payment's public id.
     *
     * @return array<string, array<int, string>>
     */
    protected static function paymentRules(): array
    {
        return ['payment' => ['required', 'string', 'max:64']];
    }
}
