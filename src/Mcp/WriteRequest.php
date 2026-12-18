<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Mcp;

use Illuminate\Validation\ValidationException;
use JsonException;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyGuard;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\ActorKey;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\Fingerprint;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\IdempotentResponse;
use RefactorCircus\BoxOffice\Support\Approvals\ActionApprovals;
use RefactorCircus\BoxOffice\Support\Problems\Problem;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;

/**
 * Base of BoxOffice's MCP write tools (AC 61).
 *
 * - `idempotency_key` (required) gives the JSON API's `Idempotency-Key`
 *   semantics (AC 14) through `IdempotencyGuard`: scoped to the caller and
 *   the tool's name, fingerprinted over the arguments without the key and
 *   the approval answer. A repeat replays the stored answer; other
 *   arguments under the same key answer `idempotency_key_reused`; a repeat
 *   while the first runs, `idempotency_in_progress`.
 * - While `box-office.guardian.enabled`, the work runs through Guardian's
 *   `RequiresApproval` concern (`ActionApprovals::tool()`): the first call
 *   answers the structured `approval_required` error; the same call again
 *   with `approval_id` and `approval_code` runs it. Until the work starts,
 *   a refusal releases the key, so answering the approval reuses it.
 * - Authorization is the request's own `authorize()`, the same policies
 *   and abilities as the JSON API.
 */
abstract class WriteRequest extends Request
{
    /**
     * The tool's name, which its idempotency keys are scoped to.
     */
    abstract protected function tool(): string;

    /**
     * The rules of the operation's own arguments.
     *
     * @return array<string, mixed>
     */
    abstract protected function inputRules(): array;

    /**
     * Build the operation from the validated arguments. A refusal here
     * (validation, a selection the payable refuses) answers before anything
     * runs and releases the key.
     *
     * @param  array<string, mixed>  $validated
     */
    abstract protected function operation(array $validated): WriteOperation;

    /**
     * @return array<string, mixed>
     */
    final protected function rules(): array
    {
        return $this->inputRules() + [
            'idempotency_key' => ['required', 'string', 'regex:/^[\x21-\x7E]{1,255}$/'],
        ] + ActionApprovals::rules();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    final protected function respond(array $validated): ResponseFactory
    {
        $caller = $this->caller();
        $key = is_string($validated['idempotency_key'] ?? null) ? $validated['idempotency_key'] : '';
        $arguments = $this->all();
        $body = array_diff_key($arguments, array_flip(['idempotency_key', ...ActionApprovals::ANSWER_FIELDS]));

        $stored = app(IdempotencyGuard::class)->run(ActorKey::of($caller), $this->tool(), $key, Fingerprint::of('POST', $this->tool(), [], $body),
            function () use ($validated, $caller, $arguments): IdempotentResponse {
                try {
                    $operation = $this->operation($validated);

                    return self::store(app(ActionApprovals::class)->tool($operation->action, $caller, $operation->parameters, $operation->work, $operation->respond, $arguments));
                } catch (ValidationException $exception) {
                    return self::store(Request::problem(Problem::fromValidation($exception)->toArray()));
                } catch (ProblemException $exception) {
                    return self::store(Request::problem(Problem::fromException($exception)->toArray()));
                }
            });

        return self::answer($stored);
    }

    /**
     * The tool's answer as the idempotency store keeps it: success as `200`
     * with its structured content, an error with its problem's status.
     *
     * @throws JsonException
     */
    private static function store(Response|ResponseFactory $response): IdempotentResponse
    {
        $factory = $response instanceof ResponseFactory ? $response : Response::make($response);
        $failed = $factory->responses()->contains(static fn (Response $item): bool => $item->isError());
        $content = $factory->getStructuredContent() ?? [];
        $status = $content['status'] ?? null;

        if ($failed && $content === []) {
            $content = ['title' => 'The call failed.', 'status' => 422];
        }

        return new IdempotentResponse(
            status: $failed ? (is_int($status) && $status >= 400 ? $status : 422) : 200,
            headers: [],
            body: json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    /**
     * A stored (or fresh) answer back as the tool's response.
     *
     * @throws JsonException
     */
    private static function answer(IdempotentResponse $stored): ResponseFactory
    {
        $content = json_decode($stored->body, true, 512, JSON_THROW_ON_ERROR);
        $content = is_array($content) ? $content : [];

        /** @var array<string, mixed> $content */
        if ($stored->status >= 400) {
            return Request::problem($content);
        }

        return Response::structured($content);
    }
}
