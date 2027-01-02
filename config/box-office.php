<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Domains\FollowUp\Models\FollowUpModel;
use RefactorCircus\BoxOffice\Domains\FollowUp\Policies\FollowUpPolicy;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;
use RefactorCircus\BoxOffice\Domains\Idempotency\Policies\IdempotencyKeyPolicy;
use RefactorCircus\BoxOffice\Domains\Method\Events\ConsentRecordedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodDeletedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSavedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSetUpActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Models\ConsentModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Method\Policies\ConsentPolicy;
use RefactorCircus\BoxOffice\Domains\Method\Policies\MethodPolicy;
use RefactorCircus\BoxOffice\Domains\Method\Policies\MethodSetupPolicy;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Domains\Payer\Policies\CustomerPolicy;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCanceledActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCancelRequestedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCapturedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentConfirmedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCreatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSessionCreatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundCreatedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Models\CaptureModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\ClaimModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\DisputeModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Domains\Payment\Policies\CapturePolicy;
use RefactorCircus\BoxOffice\Domains\Payment\Policies\ClaimPolicy;
use RefactorCircus\BoxOffice\Domains\Payment\Policies\DisputePolicy;
use RefactorCircus\BoxOffice\Domains\Payment\Policies\PaymentLinePolicy;
use RefactorCircus\BoxOffice\Domains\Payment\Policies\PaymentPolicy;
use RefactorCircus\BoxOffice\Domains\Payment\Policies\RefundPolicy;
use RefactorCircus\BoxOffice\Domains\Recovery\Models\RecoveryModel;
use RefactorCircus\BoxOffice\Domains\Recovery\Policies\RecoveryPolicy;
use RefactorCircus\BoxOffice\Domains\Webhook\Models\GatewayEventModel;
use RefactorCircus\BoxOffice\Domains\Webhook\Policies\GatewayEventPolicy;

return [

    /*
    |--------------------------------------------------------------------------
    | Gateways
    |--------------------------------------------------------------------------
    |
    | The payment gateways BoxOffice talks to, by a name of your choosing.
    | Each entry names a driver and its credentials; several entries may use
    | one driver (two Adyen merchant accounts, say). Every payment, method
    | and customer records the gateway, merchant account and environment it
    | was made in, and a stored method is only ever used in that scope.
    |
    | default_gateway: The gateway new payments and methods use
    |                  (BOX_OFFICE_GATEWAY, `adyen`).
    |
    | adyen: Adyen's Checkout API (v71), called with Laravel's HTTP client.
    |   api_key / merchant_account / client_key: from the Customer Area.
    |       The API key is a secret: keep it in the environment, never in
    |       a committed file.
    |   environment:     `test` (the default) or `live`. Live is used only
    |                    when the app itself runs in production; anywhere
    |                    else the test endpoints are called.
    |   live_url_prefix: The prefix of your live endpoint
    |                    ({prefix}-checkout-live.adyenpayments.com); letters,
    |                    digits and dashes only.
    |   url:             An explicit base URL, which wins over both.
    |   webhook_hmac_key / webhook_previous_hmac_key: the hex HMAC keys of
    |       your Standard webhook; the previous key is accepted during a
    |       rotation. Webhooks answer 503 until a key is set, so an
    |       unsigned notification is never trusted.
    |   token_webhook_hmac_key / token_webhook_previous_hmac_key: the same
    |       for the recurring token lifecycle webhook.
    |   send_shopper_email: Off by default; on sends the payer's email to
    |       Adyen with each payment (risk checks), which shares personal
    |       data with the gateway.
    |   timeout.connect / timeout.request: seconds (5 and 30).
    |
    | fake: A scripted in-memory gateway for tests and local development
    |       (BoxOffice::fake()). It never leaves the process.
    |   webhook_secret: signs and verifies its notifications
    |       (BoxOffice::fakeWebhook()); like any gateway, its webhook
    |       answers 503 until one is set.
    |
    */

    'default_gateway' => env('BOX_OFFICE_GATEWAY', 'adyen'),

    'gateways' => [
        'adyen' => [
            'driver' => 'adyen',
            'api_key' => env('BOX_OFFICE_ADYEN_API_KEY'),
            'merchant_account' => env('BOX_OFFICE_ADYEN_MERCHANT_ACCOUNT'),
            'environment' => env('BOX_OFFICE_ADYEN_ENVIRONMENT', 'test'),
            'live_url_prefix' => env('BOX_OFFICE_ADYEN_LIVE_URL_PREFIX'),
            'url' => env('BOX_OFFICE_ADYEN_URL'),
            'client_key' => env('BOX_OFFICE_ADYEN_CLIENT_KEY'),
            'webhook_hmac_key' => env('BOX_OFFICE_ADYEN_WEBHOOK_HMAC_KEY'),
            'webhook_previous_hmac_key' => env('BOX_OFFICE_ADYEN_WEBHOOK_PREVIOUS_HMAC_KEY'),
            'token_webhook_hmac_key' => env('BOX_OFFICE_ADYEN_TOKEN_WEBHOOK_HMAC_KEY'),
            'token_webhook_previous_hmac_key' => env('BOX_OFFICE_ADYEN_TOKEN_WEBHOOK_PREVIOUS_HMAC_KEY'),
            'send_shopper_email' => filter_var(env('BOX_OFFICE_ADYEN_SEND_SHOPPER_EMAIL', false), FILTER_VALIDATE_BOOLEAN),
            'timeout' => [
                'connect' => 5,
                'request' => 30,
            ],
        ],

        'fake' => [
            'driver' => 'fake',
            'webhook_secret' => env('BOX_OFFICE_FAKE_WEBHOOK_SECRET'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Gateway Retries
    |--------------------------------------------------------------------------
    |
    | How many times a call the gateway marks as transient (Adyen's
    | `transient-error`) is retried, with the same idempotency key and an
    | exponential backoff. Any other unclear answer makes the payment
    | `unknown`; it is never sent again blindly.
    |
    */

    'gateway_retries' => 2,

    /*
    |--------------------------------------------------------------------------
    | Currencies
    |--------------------------------------------------------------------------
    |
    | Every amount is an integer in the currency's minor unit, with its
    | ISO 4217 code. A payable chooses a payment's currency; this list may
    | restrict which ones each gateway accepts, keyed by gateway name, such
    | as ['adyen' => ['USD', 'EUR']]. A gateway left out accepts every
    | ISO 4217 currency that has a minor unit.
    |
    */

    'currencies' => [],

    /*
    |--------------------------------------------------------------------------
    | Payment Methods
    |--------------------------------------------------------------------------
    |
    | BoxOffice never sees a card number: cards are entered in the gateway's
    | hosted fields, drop-in or session, and the server receives only the
    | gateway's payload or token. Request keys such as `card_number` and
    | `cvc` are refused at any depth.
    |
    | card.enabled:                    Accept cards.
    | card.server_side_encrypted_fields: Off by default. On accepts the
    |                                  gateway's client-side-encrypted card
    |                                  fields posted through your server
    |                                  (Adyen `encrypted*`), which moves you
    |                                  from PCI DSS SAQ A to SAQ A-EP.
    | bank_account.enabled:            Accept bank accounts.
    | bank_account.raw_entry:          Off by default. On accepts raw account
    |                                  and routing numbers, passed only to
    |                                  the gateway (never stored, logged or
    |                                  put in events); it widens your
    |                                  privacy scope.
    | disable_on_delete:               Disable the token at the gateway when
    |                                  a method is deleted (on).
    | countries:                       Billing countries a method may be
    |                                  saved for (ISO 3166 alpha-2); empty
    |                                  allows every country.
    |
    */

    'methods' => [
        'card' => [
            'enabled' => filter_var(env('BOX_OFFICE_CARDS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'server_side_encrypted_fields' => filter_var(env('BOX_OFFICE_CARD_SERVER_SIDE_ENCRYPTED_FIELDS', false), FILTER_VALIDATE_BOOLEAN),
        ],
        'bank_account' => [
            'enabled' => filter_var(env('BOX_OFFICE_BANK_ACCOUNTS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'raw_entry' => filter_var(env('BOX_OFFICE_BANK_ACCOUNT_RAW_ENTRY', false), FILTER_VALIDATE_BOOLEAN),
        ],
        'disable_on_delete' => true,
        'countries' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payables, Payers and Resolvers
    |--------------------------------------------------------------------------
    |
    | payables: What can be paid for, by the type name callers send
    |           (`payable_type`), each a class implementing BoxOffice's
    |           Payable contract: it prices and validates the selection,
    |           names its claim keys and reacts when the payment is secured,
    |           captured, failed, cancelled or refunded. Only listed types
    |           can be paid for.
    | payers:   The models that may pay, by alias, such as
    |           ['user' => App\Models\User::class,
    |            'organization' => App\Models\Organization::class].
    |           Empty means the auth user model under the alias `user`.
    | resolvers: Your own implementations of BoxOffice's contracts; null
    |           keeps the package's default.
    |   payer:             Who pays for a request (default: the signed-in
    |                      user).
    |   billing_address:   The address on file for a payer (default: the
    |                      address sent with the request).
    |   method_removal:    Whether a payer may delete a method (default:
    |                      always).
    |   cancel_authorizer: Who may void a payment beyond its policy
    |                      (default: the payer, or box-office.payments.cancel).
    |
    */

    'payables' => [],

    'payers' => [],

    'resolvers' => [
        'payer' => null,
        'billing_address' => null,
        'method_removal' => null,
        'cancel_authorizer' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Gateway Customers
    |--------------------------------------------------------------------------
    |
    | reference: How a payer is named at the gateway (Adyen's
    |            shopperReference). `ulid`, the default, gives an opaque
    |            `cus_` identifier that carries no personal data; a class
    |            name resolves it yourself. Never use an email or a name.
    |
    */

    'customers' => [
        'reference' => 'ulid',
    ],

    /*
    |--------------------------------------------------------------------------
    | Return URLs
    |--------------------------------------------------------------------------
    |
    | Where the shopper comes back to after a redirect (3-D Secure, a bank
    | page). A return URL must be https, without credentials or a fragment,
    | and on an allowed host, so BoxOffice can never be used to redirect a
    | shopper to someone else's site.
    |
    | allowed_hosts: Hosts a return URL may point at; empty allows only the
    |                host of your app URL.
    | reference_key: The query parameter BoxOffice adds, holding the
    |                payment's id (`payment`).
    |
    */

    'return_urls' => [
        'allowed_hosts' => [],
        'reference_key' => 'payment',
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Sessions
    |--------------------------------------------------------------------------
    |
    | ttl_minutes: How long a gateway session (Adyen /sessions) stays open.
    |              Its claims are released once it expires (60).
    |
    */

    'sessions' => [
        'ttl_minutes' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Idempotency
    |--------------------------------------------------------------------------
    |
    | Every mutating request (each POST, and deleting a method) carries an
    | `Idempotency-Key` header. A retry with the same key and body replays
    | the first response; the same key with another body is refused (422);
    | a retry while the first is still running answers 409.
    |
    | required:        Refuse a mutating request without a key (400). On by
    |                  default; turning it off lets a client double-charge
    |                  on a network retry.
    | retention_hours: How long keys and their stored responses are kept
    |                  (24). A payment itself is never created twice, even
    |                  after its key is pruned.
    | lock_seconds:    After this long a request still holding its key is
    |                  considered abandoned (60); it keeps answering 409
    |                  until an operator or the prune clears it.
    |
    */

    'idempotency' => [
        'required' => filter_var(env('BOX_OFFICE_IDEMPOTENCY_REQUIRED', true), FILTER_VALIDATE_BOOLEAN),
        'retention_hours' => 24,
        'lock_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Encryption
    |--------------------------------------------------------------------------
    |
    | Gateway tokens, network transaction references, billing addresses,
    | 3-D Secure payloads, raw webhook payloads and stored idempotent
    | responses are encrypted at rest. Card brand, last four and expiry are
    | stored in clear, as PCI DSS allows.
    |
    | key:           A dedicated 32-byte key (`base64:...` accepted,
    |                BOX_OFFICE_ENCRYPTION_KEY). Unset uses APP_KEY and its
    |                previous keys.
    | previous_keys: Keys being rotated out, comma-separated in
    |                BOX_OFFICE_ENCRYPTION_PREVIOUS_KEYS. Reads try the
    |                current key, then these; run
    |                `box-office:encryption:rotate` to re-encrypt, then drop
    |                them.
    | index_key:     The key of the blind index that finds a token without
    |                decrypting it (BOX_OFFICE_ENCRYPTION_INDEX_KEY). Unset
    |                derives one from the encryption key, so rotating that
    |                key also needs the rotate command to rebuild indexes.
    |
    | Keep every key secret and out of version control.
    |
    */

    'encryption' => [
        'key' => env('BOX_OFFICE_ENCRYPTION_KEY'),
        'previous_keys' => array_values(array_filter(explode(',', (string) env('BOX_OFFICE_ENCRYPTION_PREVIOUS_KEYS', '')))),
        'index_key' => env('BOX_OFFICE_ENCRYPTION_INDEX_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | per_page:            Default page size of the listings (25).
    | selection_max:       Most payable items one payment may select (100).
    | methods_per_minute / methods_per_hour: How often one caller may try to
    |                      save a payment method (5 / 20); card-testing
    |                      attacks rely on many quick attempts.
    | payments_per_minute: How often one caller may start a payment (10).
    |
    */

    'limits' => [
        'per_page' => 25,
        'selection_max' => 100,
        'methods_per_minute' => 5,
        'methods_per_hour' => 20,
        'payments_per_minute' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Token Events
    |--------------------------------------------------------------------------
    |
    | reconciliation_hours: A token webhook for a token BoxOffice does not
    |                       know yet is held as `unmatched`, then marked
    |                       `requires_reconciliation` after this many hours
    |                       (24).
    |
    */

    'tokens' => [
        'reconciliation_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | Gateways notify BoxOffice at POST {prefix}/{gateway}. The route is not
    | signed in: every notification is verified by the gateway's signature
    | instead, and a gateway with no webhook secret answers 503. Verified
    | notifications are stored (payload encrypted), de-duplicated and
    | processed on the queue.
    |
    | enabled:        Register the webhook route (on).
    | prefix:         Its URL prefix (`box-office/webhooks`).
    | middleware:     ['api'] for throttling; do not add authentication.
    | retention_days: Raw payloads are cleared after this many days (90);
    |                 the event row stays.
    |
    */

    'webhooks' => [
        'enabled' => filter_var(env('BOX_OFFICE_WEBHOOKS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => 'box-office/webhooks',
        'middleware' => ['api'],
        'retention_days' => 90,
    ],

    /*
    |--------------------------------------------------------------------------
    | Follow-ups
    |--------------------------------------------------------------------------
    |
    | Side effects you register to run once a payment is secured, such as a
    | receipt or an ERP push. Each is delivered by a queued job under a
    | lease; an uncertain outcome is never retried blindly.
    |
    | handlers:       Your FollowUp classes, by name.
    | max_attempts:   Deliveries tried before a follow-up fails (3).
    | lease_seconds:  How long one delivery may hold its follow-up (300).
    | status.enabled: Off by default. On polls handlers that can look up
    |                 the remote state (ChecksStatus) every
    |                 status.interval_minutes, up to status.max_attempts.
    |
    */

    'follow_ups' => [
        'handlers' => [],
        'max_attempts' => 3,
        'lease_seconds' => 300,
        'status' => [
            'enabled' => filter_var(env('BOX_OFFICE_FOLLOW_UP_STATUS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'interval_minutes' => 5,
            'max_attempts' => 24,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Recovery
    |--------------------------------------------------------------------------
    |
    | quiet_minutes:        `box-office:recover --apply` refuses a record
    |                       changed in the last this many minutes (15).
    | report_after_minutes: Payments, captures and refunds still processing
    |                       after this long are reported (15).
    |
    */

    'recovery' => [
        'quiet_minutes' => 15,
        'report_after_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Schedule and Queue
    |--------------------------------------------------------------------------
    |
    | schedule.enabled: Register BoxOffice's scheduled commands (on):
    |                   dispatch-pending every five minutes, the prunes
    |                   hourly and daily. Off, run them yourself.
    | queue:            The connection and queue of BoxOffice's jobs; null
    |                   uses your defaults.
    |
    */

    'schedule' => [
        'enabled' => filter_var(env('BOX_OFFICE_SCHEDULE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'queue' => [
        'connection' => env('BOX_OFFICE_QUEUE_CONNECTION'),
        'queue' => env('BOX_OFFICE_QUEUE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | JSON API
    |--------------------------------------------------------------------------
    |
    | Every payment, method and webhook-inbox operation over HTTP, described
    | by the package's openapi.json. Errors are RFC 9457 problem documents.
    |
    | enabled:    On by default (BOX_OFFICE_ROUTES_ENABLED). False registers
    |             no API route.
    | prefix:     The URL prefix every route sits under (`box-office`).
    | middleware: ['api', 'auth:api'] by default: callers sign in through
    |             Laravel Passport. Replace the guard to keep another, e.g.
    |             ['api', 'auth:sanctum'], but always keep an authentication
    |             middleware: what a signed-in caller may then do is decided
    |             by the policies and the box-office.* abilities below.
    |
    */

    'routes' => [
        'enabled' => filter_var(env('BOX_OFFICE_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => 'box-office',
        'middleware' => ['api', 'auth:api'],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP Server
    |--------------------------------------------------------------------------
    |
    | The payments API as MCP tools for agents. Agents never enter card
    | details: the payment tool charges stored methods only.
    |
    | web.enabled:    On by default (BOX_OFFICE_MCP_WEB_ENABLED): served at
    |                 web.route.
    | web.middleware: ['api', 'auth:api'] by default, as for the JSON API.
    |                 Always keep an authentication middleware.
    | local.enabled:  On only while APP_ENV is `local`
    |                 (BOX_OFFICE_MCP_LOCAL_ENABLED): `php artisan mcp:start
    |                 box-office`. It runs as no user; keep it to local
    |                 development.
    | writes.enabled: Offer the write tools (create payment, capture,
    |                 cancel, refund, delete method); on by default
    |                 (BOX_OFFICE_MCP_WRITES_ENABLED). Each needs an approval
    |                 while Guardian approvals are on (below).
    |
    */

    'mcp' => [
        'web' => [
            'enabled' => filter_var(env('BOX_OFFICE_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/box-office',
            'middleware' => ['api', 'auth:api'],
        ],
        'local' => [
            'enabled' => filter_var(env('BOX_OFFICE_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
            'handle' => 'box-office',
        ],
        'writes' => [
            'enabled' => filter_var(env('BOX_OFFICE_MCP_WRITES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Guardian Approvals
    |--------------------------------------------------------------------------
    |
    | refactor-circus/guardian asks a person to approve sensitive operations
    | (a one-time code bound to exactly what they see: amount, currency,
    | payee and method). BoxOffice registers an approval definition for
    | creating, capturing and cancelling payments, refunds and deleting
    | methods; which are enforced, and for whom, is Guardian policy. The
    | defaults are every MCP write, staff acting on another payer, and
    | refunds at or over the threshold below.
    |
    | enabled:          On by default (BOX_OFFICE_GUARDIAN_ENABLED). Off,
    |                   nothing asks for an approval.
    | refund_threshold: Minor units per currency, such as ['USD' => 50000];
    |                   a refund at or over it needs an approval. A currency
    |                   left out gates every refund.
    |
    */

    'guardian' => [
        'enabled' => filter_var(env('BOX_OFFICE_GUARDIAN_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'refund_threshold' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | enabled: On (the default, BOX_OFFICE_AUTHORIZATION_ENABLED), the JSON
    |          API and the MCP tools act as the signed-in user and check the
    |          policies below. Off, every signed-in caller may do everything
    |          to every payment. This is a security setting: leave it on in
    |          production.
    |
    | Payers see and act on their own payments and methods. The bundled
    | policies ask the abilities in `abilities` of the role store
    | (Guardian), or of the Gate without one, which denies an ability nobody
    | defined. Rename one by pointing its key at another name.
    |
    | `policies` is the policy the Gate uses for each BoxOffice model; point
    | a model at your own class to replace it.
    |
    */

    'authorization' => [
        'enabled' => filter_var(env('BOX_OFFICE_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'abilities' => [
        'create_payment' => 'box-office.payments.create',
        'view_payment' => 'box-office.payments.view',
        'view_any_payment' => 'box-office.payments.view-any',
        'capture_payment' => 'box-office.payments.capture',
        'cancel_payment' => 'box-office.payments.cancel',
        'refund_payment' => 'box-office.payments.refund',
        'view_disputes' => 'box-office.disputes.view',
        'manage_methods' => 'box-office.methods.manage',
        'manage_any_method' => 'box-office.methods.manage-any',
        'view_events' => 'box-office.events.view',
        'replay_events' => 'box-office.events.replay',
        'view_audit' => 'box-office.audit.view',
        'view_operations' => 'box-office.operations.view',
    ],

    'policies' => [
        CustomerModel::class => CustomerPolicy::class,
        MethodModel::class => MethodPolicy::class,
        MethodSetupModel::class => MethodSetupPolicy::class,
        ConsentModel::class => ConsentPolicy::class,
        PaymentModel::class => PaymentPolicy::class,
        PaymentLineModel::class => PaymentLinePolicy::class,
        ClaimModel::class => ClaimPolicy::class,
        CaptureModel::class => CapturePolicy::class,
        RefundModel::class => RefundPolicy::class,
        DisputeModel::class => DisputePolicy::class,
        IdempotencyKeyModel::class => IdempotencyKeyPolicy::class,
        GatewayEventModel::class => GatewayEventPolicy::class,
        FollowUpModel::class => FollowUpPolicy::class,
        RecoveryModel::class => RecoveryPolicy::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | The table each of BoxOffice's records is stored in. Set these before
    | running the migrations: the migrations, models and queries all read
    | them. A published config that lists only some tables keeps the
    | defaults for the rest.
    |
    */

    'tables' => [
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
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Connection
    |--------------------------------------------------------------------------
    |
    | connection: The connection BoxOffice's tables live on
    |             (BOX_OFFICE_DB_CONNECTION); null is your default
    |             connection. Set it before running the migrations. Payers
    |             are stored by type and id, with no foreign key to your
    |             tables, so BoxOffice may live on its own database; joins
    |             to your tables then stop working.
    |
    */

    'database' => [
        'connection' => env('BOX_OFFICE_DB_CONNECTION'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit
    |--------------------------------------------------------------------------
    |
    | refactor-circus/keen, the suite's audit log, records what BoxOffice's
    | actions change. Tokens, payloads, addresses and every encrypted column
    | are left out of the diffs. The whole history needs
    | box-office.audit.view; one record's history needs `view` on it; a
    | guest never reads it.
    |
    | enabled: On by default (BOX_OFFICE_AUDIT_ENABLED). Off, Keen records
    |          nothing of BoxOffice's and the history route answers 404.
    |
    | With Laravel Pennant, `audit.enabled` is only the starting value of the
    | `box-office.keen` flag, which then decides, for everyone.
    |
    */

    'audit' => [
        'enabled' => filter_var(env('BOX_OFFICE_AUDIT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Spotlight
    |--------------------------------------------------------------------------
    |
    | refactor-circus/spotlight, the suite's analytics, tracks these events
    | for signed-in users when it is installed. Without it, nothing reads
    | this section.
    |
    | enabled: On by default (BOX_OFFICE_SPOTLIGHT_ENABLED). With Laravel Pennant
    |          this is only the starting value of `box-office.spotlight`.
    | events:  The events to track, by class, and the name of each in your
    |          analytics. Each stores the keys of its models and its enums,
    |          numbers and booleans, never text. Remove a line to stop
    |          tracking it, or add any other event of BoxOffice's, such as a
    |          failed one (`...FailedActionEvent`). `spotlight.events` in
    |          Spotlight's own config wins over this list.
    |
    */

    'spotlight' => [
        'enabled' => filter_var(env('BOX_OFFICE_SPOTLIGHT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'events' => [
            MethodSavedActionEvent::class => 'Payment Method Saved',
            MethodDeletedActionEvent::class => 'Payment Method Deleted',
            MethodSetUpActionEvent::class => 'Payment Method Set Up',
            PaymentSessionCreatedActionEvent::class => 'Payment Session Created',
            PaymentCreatedActionEvent::class => 'Payment Created',
            PaymentConfirmedActionEvent::class => 'Payment Confirmed',
            PaymentCapturedActionEvent::class => 'Payment Captured',
            PaymentCancelRequestedActionEvent::class => 'Payment Cancel Requested',
            PaymentCanceledActionEvent::class => 'Payment Canceled',
            RefundCreatedActionEvent::class => 'Refund Created',
            ConsentRecordedActionEvent::class => 'Consent Recorded',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Keen history
    |--------------------------------------------------------------------------
    |
    | Where Keen 4 serves BoxOffice's audit history. Read strictly: only the
    | boolean true serves. Keen's own `keen.history.enabled` switches every
    | package's history off at once. Re-run `php artisan route:cache` after
    | changing them.
    |
    | history.routes: `GET /box-office/history` (`box-office.history.index`),
    |                 inside the JSON API's group and middleware. On by
    |                 default (BOX_OFFICE_KEEN_HISTORY_ROUTES).
    | history.mcp:    `list-box-office-history-tool` on BoxOffice's MCP
    |                 server, while BoxOffice audits. On by default
    |                 (BOX_OFFICE_KEEN_HISTORY_MCP).
    |
    */

    'keen' => [
        'history' => [
            'routes' => filter_var(env('BOX_OFFICE_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN),
            'mcp' => filter_var(env('BOX_OFFICE_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cortex
    |--------------------------------------------------------------------------
    |
    | When refactor-circus/cortex is installed, it offers BoxOffice's MCP
    | tools to its agents: list-payments-tool, show-payment-tool,
    | list-payment-methods-tool, list-payables-tool, list-refunds-tool,
    | list-disputes-tool, list-gateway-events-tool,
    | show-payment-history-tool, and the approval-gated writes
    | create-payment-tool, capture-payment-tool, cancel-payment-tool,
    | create-refund-tool and delete-payment-method-tool. BoxOffice calls
    | nothing of Cortex's; Cortex reads this section.
    |
    | enabled: On by default (BOX_OFFICE_CORTEX_ENABLED); false keeps
    |          BoxOffice away from Cortex's agents.
    | server:  The server's name in Cortex.
    | tools:   null offers every tool; a list of tool names offers only
    |          those.
    | tags:    The tags the tools are grouped under in Cortex.
    |
    */

    'cortex' => [
        'enabled' => filter_var(env('BOX_OFFICE_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'server' => 'box-office',
        'tools' => null,
        'tags' => ['box-office', 'payments'],
    ],

];
