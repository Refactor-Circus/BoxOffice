<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Audit;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListHistoryTool;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * One payment's audit history, as `show-payment-history-tool` serves it:
 * Keen's package history (the same rules, authorization and answer as
 * `list-box-office-history-tool`) narrowed to the payment.
 */
final readonly class PaymentHistory
{
    public function __construct(private History $history) {}

    public static function pagination(): Pagination
    {
        return History::pagination();
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return array_diff_key(History::rules(), array_flip(['subject_type', 'subject_id']));
    }

    /**
     * The history page's shape, as Keen's history tool declares it.
     *
     * @return array<string, Type>
     */
    public static function outputSchema(JsonSchema $schema): array
    {
        return (new ListHistoryTool(app(PackageRegistry::class)->get('box-office')))->outputSchema($schema);
    }

    /**
     * Whether a log is there to read and BoxOffice is audited.
     */
    public function available(Package $package): bool
    {
        return $this->history->available() && Keen::audits($package);
    }

    /**
     * Whether the user may read the payment's history: the history rule
     * BoxOffice gives Keen (`view` on the payment).
     */
    public function allows(Package $package, ?Authenticatable $user, PaymentModel $payment): bool
    {
        return $this->history->allows($package, $user, self::subject($payment));
    }

    /**
     * The payment's entries, newest first: `{data, next_cursor}`.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function page(Package $package, PaymentModel $payment, array $validated): array
    {
        return $this->history->page($package, self::subject($payment) + $validated)->toArray();
    }

    /**
     * @return array{subject_type: string, subject_id: string}
     */
    private static function subject(PaymentModel $payment): array
    {
        return ['subject_type' => $payment->getMorphClass(), 'subject_id' => (string) $payment->getKey()];
    }
}
