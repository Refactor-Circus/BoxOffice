<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support;

use RefactorCircus\Keystone\Database\Tables as KeystoneTables;

/**
 * The table each of BoxOffice's records lives in, from the
 * `box-office.tables` config key, and the connection they share, from
 * `box-office.database.connection`. Models, migrations, validation rules,
 * joins and transactions all ask here, so renaming a table or moving the
 * package to its own database is one config change made before the
 * migrations run.
 *
 * A published config that lists only some tables keeps the defaults for the
 * rest.
 */
final class Tables extends KeystoneTables
{
    protected const string CONFIG = 'box-office.tables';

    /**
     * @var array<string, string>
     */
    public const array DEFAULTS = [
        'customers' => 'box_office_customers',
        'methods' => 'box_office_methods',
        'method_setups' => 'box_office_method_setups',
        'consents' => 'box_office_consents',
        'payments' => 'box_office_payments',
        'payment_lines' => 'box_office_payment_lines',
        'claims' => 'box_office_claims',
        'captures' => 'box_office_captures',
        'refunds' => 'box_office_refunds',
        'disputes' => 'box_office_disputes',
        'idempotency_keys' => 'box_office_idempotency_keys',
        'gateway_events' => 'box_office_gateway_events',
        'follow_ups' => 'box_office_follow_ups',
        'recoveries' => 'box_office_recoveries',
    ];
}
