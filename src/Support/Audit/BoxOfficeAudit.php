<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Audit;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\PaymentSnapshot;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Support\Authorization\BoxOfficeAbilities;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Packages\Package;

/**
 * How Keen, the suite's audit log, records and serves BoxOffice (AC 63).
 * Keen records every BoxOffice action while `box-office.audit.enabled`;
 * this teaches it:
 *
 * - labels: every record with a public id is named by it (`pay_...`);
 * - subjects: an event that carries a payment snapshot is about that
 *   payment; one that names a method or setup by public id, about it;
 * - redactions: tokens, token hashes, network transaction references,
 *   billing addresses, gateway payloads, next actions, encrypted context,
 *   stored response bodies, gateway fingerprints, request keys, IPs and
 *   user agents never reach the log (a change still shows, as
 *   `[redacted]`), for every BoxOffice model (Keen 4's `redactFor()`: in
 *   its snapshots and in the changes and context of entries about it);
 * - where Keen serves the history (Keen 4: opt-in per package): the
 *   `GET {prefix}/history` route inside BoxOffice's own route group while
 *   `box-office.keen.history.routes` is true (`historyRoutes()`), and
 *   `list-box-office-history-tool` on BoxOffice's MCP server while
 *   `box-office.keen.history.mcp` is true (`historyTools()`);
 * - who reads that history: the whole of it with
 *   `box-office.audit.view`, one record's by its `view` policy (`viewAny`
 *   once it is gone); every signed-in caller while authorization is off;
 *   never a guest.
 *
 * Keen's classes are referenced here and in `PaymentHistory` only (AC 3).
 */
final class BoxOfficeAudit
{
    /**
     * Fields whose values never reach the audit log.
     *
     * @var list<string>
     */
    public const array REDACTED = [
        'token',
        'token_hash',
        'network_transaction_reference',
        'billing_address',
        'payload',
        'next_action',
        'encrypted_context',
        'response_body',
        'response_headers',
        'fingerprint',
        'request_key',
        'ip_address',
        'user_agent',
    ];

    /**
     * Every BoxOffice model, each redacting `REDACTED`.
     *
     * @var list<class-string<Model>>
     */
    public const array MODELS = [
        CustomerModel::class,
        MethodModel::class,
        MethodSetupModel::class,
        ConsentModel::class,
        PaymentModel::class,
        PaymentLineModel::class,
        ClaimModel::class,
        CaptureModel::class,
        RefundModel::class,
        DisputeModel::class,
        GatewayEventModel::class,
        FollowUpModel::class,
        IdempotencyKeyModel::class,
        RecoveryModel::class,
    ];

    /**
     * The records named by their public id.
     *
     * @var list<class-string<Model>>
     */
    public const array LABELLED = [
        CustomerModel::class,
        MethodModel::class,
        MethodSetupModel::class,
        PaymentModel::class,
        CaptureModel::class,
        RefundModel::class,
        DisputeModel::class,
        GatewayEventModel::class,
    ];

    /**
     * Keen's history route for BoxOffice, `GET {prefix}/history`
     * (`box-office.history.index`), declared inside the package's route
     * group while `box-office.keen.history.routes` is true.
     */
    public static function historyRoutes(Package|string $package): void
    {
        Keen::historyRoutes($package);
    }

    /**
     * Keen's `list-box-office-history-tool`, for BoxOffice's MCP server
     * while `box-office.keen.history.mcp` is true and BoxOffice audits.
     *
     * @return list<Tool>
     */
    public static function historyTools(Package|string $package): array
    {
        return Keen::historyTools($package);
    }

    public static function register(Application $app, Package $package): void
    {
        Keen::authorizeHistory($package->key, static function (?Authenticatable $user, Model|string|null $subject) use ($package): bool {
            if ($user === null) {
                return false;
            }

            $authorizer = Authorizer::for($package);

            if (! $authorizer->enabled()) {
                return true;
            }

            if ($subject === null) {
                return $authorizer->allows($user, BoxOfficeAbilities::name('view_audit'));
            }

            return Gate::forUser($user)->allows($subject instanceof Model ? 'view' : 'viewAny', $subject);
        });

        // Only while BoxOffice audits, known once every provider booted.
        $app->booted(static function () use ($app, $package): void {
            if (! Keen::mayAudit($package)) {
                return;
            }

            $hooks = $app->make(AuditHooks::class);

            foreach (self::LABELLED as $class) {
                $hooks->label($class, static function (Model $model): ?string {
                    $id = $model->getAttribute('public_id');

                    return is_string($id) ? $id : null;
                });
            }

            foreach (self::MODELS as $class) {
                $hooks->redactFor($class, ...self::REDACTED);
            }

            $hooks->subject(static fn (object $event, array $models): ?Model => self::subjectOf($event));
        });
    }

    /**
     * The record a BoxOffice event is about when it carries no model of its
     * own first: the payment of a payment snapshot, or the method or setup
     * it names by public id. Other packages' events are left to Keen.
     */
    public static function subjectOf(object $event): ?Model
    {
        if (! str_starts_with($event::class, 'RefactorCircus\\BoxOffice\\')) {
            return null;
        }

        $properties = get_object_vars($event);
        $snapshot = $properties['payment'] ?? null;

        if ($snapshot instanceof PaymentSnapshot) {
            return PaymentModel::query()->where('public_id', $snapshot->id)->first();
        }

        $methodId = $properties['methodId'] ?? null;

        // A token event names the method it touched beside the gateway; a
        // payment's starting event names the method it will charge: neither
        // is about the method itself.
        if (is_string($methodId) && ! array_key_exists('gateway', $properties) && ! array_key_exists('payableType', $properties)) {
            return MethodModel::query()->withTrashed()->where('public_id', $methodId)->first();
        }

        $setupId = $properties['setupId'] ?? null;

        return is_string($setupId) ? MethodSetupModel::query()->where('public_id', $setupId)->first() : null;
    }
}
