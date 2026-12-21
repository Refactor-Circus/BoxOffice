<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CancelPaymentApproval;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CapturePaymentApproval;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CreatePaymentApproval;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\CreateRefundApproval;
use RefactorCircus\BoxOffice\Support\Approvals\Definitions\DeleteMethodApproval;
use RefactorCircus\Guardian\Domains\Approval\Data\ApprovalAnswer;
use RefactorCircus\Guardian\Domains\Approval\Exceptions\ApprovalException;
use RefactorCircus\Guardian\Domains\Approval\Mcp\Concerns\RequiresApproval;
use RefactorCircus\Guardian\Facades\Approvals;

/**
 * BoxOffice's one door to Guardian's action approvals (D-14). It registers
 * the definitions, and runs a gated operation's work through
 * `Approvals::run()` while `box-office.guardian.enabled` is on (the work
 * runs at once while it is off):
 *
 * - over HTTP, `http()` reads the answer (`approval_id`, `approval_code`,
 *   ...) from the request; an `ApprovalException` escapes and renders as
 *   Guardian's RFC 9457 problem (`403 approval_required`, ...);
 * - over MCP, `tool()` goes through Guardian's `RequiresApproval` concern,
 *   which answers the problem as the tool's structured error.
 *
 * Never call either inside a database transaction: a `403` asking for an
 * approval would roll back the approval it asked for.
 */
final class ActionApprovals
{
    use RequiresApproval;

    /**
     * Every approval BoxOffice defines.
     *
     * @var list<class-string<Definitions\ApprovalDefinition>>
     */
    public const array DEFINITIONS = [
        CreatePaymentApproval::class,
        CapturePaymentApproval::class,
        CancelPaymentApproval::class,
        CreateRefundApproval::class,
        DeleteMethodApproval::class,
    ];

    /**
     * The approval fields a request or tool call may carry, which are never
     * part of what is being done (nor of its idempotency fingerprint).
     *
     * @var list<string>
     */
    public const array ANSWER_FIELDS = ['approval_id', 'approval_code', 'approval_assertion', 'approval_method', 'resend'];

    public function __construct(
        private readonly ApprovalTriggers $triggers,
        private readonly IdempotencyContext $idempotency,
    ) {}

    public function enabled(): bool
    {
        return $this->triggers->enabled();
    }

    /**
     * Register every definition with Guardian, while approvals are on.
     */
    public function register(): void
    {
        if (! $this->enabled()) {
            return;
        }

        foreach (self::DEFINITIONS as $definition) {
            Approvals::define($definition);
        }
    }

    /**
     * Run a JSON API operation's work once its holder approved it.
     *
     * @template TResult
     *
     * @param  array<string, mixed>  $parameters
     * @param  Closure(): TResult  $work
     * @return TResult
     *
     * @throws ApprovalException
     */
    public function http(Request $request, string $action, Authenticatable $holder, array $parameters, Closure $work): mixed
    {
        if (! $this->enabled()) {
            return $work();
        }

        $actor = $request->user();

        return Approvals::run($action, $holder, $parameters, $this->executing($work), ApprovalAnswer::fromRequest($request), $actor instanceof Authenticatable ? $actor : $holder);
    }

    /**
     * Run an MCP tool's work once its holder approved it; an approval still
     * to give (or refused) answers the tool's structured error.
     *
     * @param  array<string, mixed>  $parameters
     * @param  Closure(): mixed  $work
     * @param  Closure(mixed): (Response|ResponseFactory)  $respond
     * @param  array<string, mixed>  $arguments  the tool call's arguments
     */
    public function tool(string $action, Authenticatable $holder, array $parameters, Closure $work, Closure $respond, array $arguments): Response|ResponseFactory
    {
        if (! $this->enabled()) {
            return $respond($this->executing($work)());
        }

        return $this->withApproval($action, $holder, $parameters, $this->executing($work), $respond, $arguments, $holder);
    }

    /**
     * The work, marking the idempotent call as executing only once it
     * starts: until then (asking for, or checking, the approval) a refusal
     * releases the `Idempotency-Key` for the caller to retry with it.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return Closure(): TResult
     */
    private function executing(Closure $work): Closure
    {
        $this->idempotency->awaitApproval();

        return function () use ($work): mixed {
            $this->idempotency->markExecuting();

            return $work();
        };
    }

    /**
     * The arguments a gated tool takes to answer its approval.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return $this->approvalSchema($schema);
    }

    /**
     * The rules a gated request or tool validates its approval fields with.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return ApprovalAnswer::rules();
    }
}
