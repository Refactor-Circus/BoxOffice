<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Feature\Idempotency\Fixtures;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Idempotency\Services\IdempotencyContext;
use RefactorCircus\BoxOffice\Http\Requests\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A throwaway BoxOffice request for the idempotency tests: it counts how
 * often it runs, refuses `forbid` (403), fails validation without `amount`
 * (422 before running) and raises a domain refusal for `domain_error` (422
 * after running).
 */
final class IdempotencyProbeRequest extends Request
{
    public static int $executions = 0;

    public function authorize(): bool
    {
        return parent::authorize() && ! $this->boolean('forbid');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'forbid' => ['sometimes', 'boolean'],
            'domain_error' => ['sometimes', 'boolean'],
        ];
    }

    public function persist(): Response
    {
        self::$executions++;

        if ($this->boolean('domain_error')) {
            throw ValidationException::withMessages(['amount' => 'The amount is over the limit.']);
        }

        $context = $this->container->make(IdempotencyContext::class);
        $id = 'pay_'.self::$executions;

        $context->recordResource('payment', $id);

        return new JsonResponse(
            ['id' => $id, 'amount' => $this->integer('amount'), 'request_key' => $context->requestKey()],
            201,
            ['Location' => '/payments/'.$id],
        );
    }
}
