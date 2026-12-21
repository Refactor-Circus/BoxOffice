<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Problems;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * An RFC 9457 problem document: `type`, `title`, `status`, `detail` and any
 * extension members, served as `application/problem+json`.
 *
 * Types are URNs, `urn:box-office:problem:{type}`, so they identify the
 * problem without promising a page to dereference. Titles come from the
 * `box-office::problems` translations, falling back to the type in words.
 *
 *     return Problem::make('payment_declined', 402, 'The card was declined.')
 *         ->with(['payment' => $payment->public_id])
 *         ->toResponse();
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class Problem implements Arrayable, Responsable
{
    public const string CONTENT_TYPE = 'application/problem+json';

    public const string TYPE_PREFIX = 'urn:box-office:problem:';

    /**
     * The standard members, which an extension never overrides.
     *
     * @var list<string>
     */
    private const array MEMBERS = ['type', 'title', 'status', 'detail', 'instance'];

    /**
     * @param  array<string, mixed>  $extensions
     */
    private function __construct(
        public string $type,
        public int $status,
        public string $title,
        public ?string $detail,
        public array $extensions,
    ) {}

    public static function make(string $type, int $status, ?string $detail = null, ?string $title = null): self
    {
        return new self($type, $status, $title ?? self::titleFor($type), $detail, []);
    }

    /**
     * The document a problem exception answers with: its type, status,
     * message as the detail, and extensions.
     */
    public static function fromException(ProblemException&Throwable $exception): self
    {
        return self::make($exception->problemType(), $exception->status(), $exception->getMessage())
            ->with($exception->extensions());
    }

    /**
     * A failed validation as `validation_error`, its messages under `errors`
     * keyed by field.
     */
    public static function fromValidation(ValidationException $exception): self
    {
        return self::make('validation_error', $exception->status, $exception->getMessage())
            ->with(['errors' => $exception->errors()]);
    }

    /**
     * A copy with more extension members. The standard members always win.
     *
     * @param  array<string, mixed>  $extensions
     */
    public function with(array $extensions): self
    {
        return new self($this->type, $this->status, $this->title, $this->detail, [...$this->extensions, ...$extensions]);
    }

    /**
     * The full type URN.
     */
    public function typeUri(): string
    {
        return self::TYPE_PREFIX.$this->type;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->typeUri(),
            'title' => $this->title,
            'status' => $this->status,
            ...($this->detail === null ? [] : ['detail' => $this->detail]),
            ...array_diff_key($this->extensions, array_flip(self::MEMBERS)),
        ];
    }

    /**
     * @param  mixed  $request
     * @param  array<string, string>  $headers
     */
    public function toResponse($request = null, array $headers = []): JsonResponse
    {
        return new JsonResponse($this->toArray(), $this->status, ['Content-Type' => self::CONTENT_TYPE, ...$headers]);
    }

    private static function titleFor(string $type): string
    {
        $key = 'box-office::problems.'.$type;
        $title = __($key);

        return is_string($title) && $title !== $key ? $title : Str::of($type)->replace('_', ' ')->ucfirst()->toString();
    }
}
