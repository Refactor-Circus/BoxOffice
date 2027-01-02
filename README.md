<div align="center">
    <h1>BoxOffice</h1>
</div>

Gateway-agnostic payments for the Refactor Circus suite. BoxOffice takes payments for anything your app registers as payable, in any ISO 4217 currency, through gateway drivers (Adyen and a scripted Fake ship with it):

- **Payments as intents**: authorise, capture (whole, partial, several), void, refund, and track disputes, through one state machine.
- **Idempotent everywhere**: every POST and DELETE takes an `Idempotency-Key`; every gateway call carries its own key, so a retry never charges twice.
- **Out of card-data scope**: cards are entered in the gateway's hosted fields, drop-in or session; your server only sees the gateway's payload and an encrypted token.
- **Stored methods with consent**: encrypted gateway tokens, a stored-credential consent ledger and CIT/MIT flags.
- **Webhooks you can trust**: verified, stored, de-duplicated and processed on the queue, with replay.
- **Follow-ups and recovery**: side effects delivered under a lease, and evidence-based operator recovery that never guesses.

It is served as a JSON API (described by [`openapi.json`](openapi.json)), as MCP tools whose writes are approval-gated by [Guardian](https://github.com/Refactor-Circus/Guardian), and with its history in [Keen](https://github.com/Refactor-Circus/Keen). It has an [Atrium](#atrium-module) admin module and a generated [TypeScript client](#typescript-client).

## Installation

```bash
composer require refactor-circus/box-office
php artisan vendor:publish --tag=box-office-config
php artisan vendor:publish --tag=keen-migrations
php artisan vendor:publish --tag=box-office-migrations
php artisan migrate
```

BoxOffice requires [Keystone](https://github.com/Refactor-Circus/Keystone) `^4.1`, Keen `^4.1` and Guardian `^4.0` (the release with action approvals), and installs them with itself. It does not load its migrations itself: publish them (and Keen's, and Guardian's as Guardian's README says) and `migrate` runs them with your own. Set `box-office.tables` and `box-office.database.connection` before migrating if you want other names or another database.

The API signs in with Passport by default (`box-office.routes.middleware` is `['api', 'auth:api']`); run Passport's one-time install if your app has not. BoxOffice's jobs run on your queue (`box-office.queue`) and its sweeps on your scheduler (see [Schedule](#schedule)): run a queue worker and `schedule:run` in production.

Point it at Adyen:

```dotenv
BOX_OFFICE_GATEWAY=adyen
BOX_OFFICE_ADYEN_API_KEY=...
BOX_OFFICE_ADYEN_MERCHANT_ACCOUNT=YourCompanyECOM
BOX_OFFICE_ADYEN_CLIENT_KEY=test_...
BOX_OFFICE_ADYEN_ENVIRONMENT=test
BOX_OFFICE_ADYEN_WEBHOOK_HMAC_KEY=...
BOX_OFFICE_ENCRYPTION_KEY=base64:...
```

## Configuration

Every section of `config/box-office.php` carries a banner explaining it. The sections, in order:

| Section | What it sets |
| --- | --- |
| `box-office.default_gateway` | The gateway new payments and methods use (`BOX_OFFICE_GATEWAY`, `adyen`). |
| `box-office.gateways` | Each gateway by name: `adyen` (`driver`, `api_key`, `merchant_account`, `environment`, `live_url_prefix`, `url`, `client_key`, `webhook_hmac_key`, `webhook_previous_hmac_key`, `token_webhook_hmac_key`, `token_webhook_previous_hmac_key`, `send_shopper_email`, `timeout.connect`, `timeout.request`) and `fake` (`webhook_secret`). |
| `box-office.gateway_retries` | Retries of a call the gateway marks transient, with the same key (2). |
| `box-office.currencies` | Accepted currencies per gateway name; empty accepts every ISO 4217 currency with a minor unit. |
| `box-office.methods` | `card.enabled`, `card.server_side_encrypted_fields` (off), `bank_account.enabled`, `bank_account.raw_entry` (off), `disable_on_delete` (on), `countries`. |
| `box-office.payables` | Your payable types by name, each a `Payable` class. |
| `box-office.payers` | Payer models by alias; empty is the auth user model as `user`. |
| `box-office.resolvers` | Your own `payer`, `billing_address`, `method_removal` and `cancel_authorizer` implementations (null keeps the default). |
| `box-office.customers` | `reference`: `ulid` (an opaque `cus_` id, never personal data) or a `CustomerReferences` class. |
| `box-office.return_urls` | `allowed_hosts` for 3-D Secure and redirect returns (empty: your app's host), `reference_key` (`payment`). |
| `box-office.sessions` | `ttl_minutes` of a gateway session (60). |
| `box-office.idempotency` | `required` (on), `retention_hours` (24), `lock_seconds` (60). |
| `box-office.encryption` | `key`, `previous_keys`, `index_key`. |
| `box-office.limits` | `per_page` (25), `selection_max` (100), `methods_per_minute` (5), `methods_per_hour` (20), `payments_per_minute` (10). |
| `box-office.tokens` | `reconciliation_hours` before an unmatched token event needs reconciliation (24). |
| `box-office.webhooks` | `enabled`, `prefix` (`box-office/webhooks`), `middleware` (`['api']`), `retention_days` (90). |
| `box-office.follow_ups` | `handlers`, `max_attempts` (3), `lease_seconds` (300), `status.enabled` (off), `status.interval_minutes` (5), `status.max_attempts` (24). |
| `box-office.recovery` | `quiet_minutes` (15), `report_after_minutes` (15). |
| `box-office.schedule` | `enabled`: register the scheduled sweeps (on). |
| `box-office.queue` | `connection` and `queue` of BoxOffice's jobs (null: your defaults). |
| `box-office.routes` | The JSON API: `enabled` (on), `prefix` (`box-office`), `middleware` (`['api', 'auth:api']`). |
| `box-office.mcp` | `web.enabled`, `web.route` (`mcp/box-office`), `web.middleware`; `local.enabled`, `local.handle`; `writes.enabled`. |
| `box-office.guardian` | `enabled` (on) and `refund_threshold` (minor units per currency). |
| `box-office.authorization` | `enabled` (on): check policies and abilities. |
| `box-office.abilities` | The ability name behind each key the policies ask. |
| `box-office.policies` | The policy of each BoxOffice model. |
| `box-office.tables` | The table of each record (`box_office_*`). |
| `box-office.database` | `connection` BoxOffice's tables live on (null: your default). |
| `box-office.audit` | `enabled` (on): Keen records BoxOffice's actions. |
| `box-office.keen` | `history.routes` (on): Keen's `GET history` route in BoxOffice's route group; `history.mcp` (on): `list-box-office-history-tool` on BoxOffice's MCP server. Read strictly (only `true` serves). |
| `box-office.cortex` | `enabled` (on), `server`, `tools`, `tags`: what Cortex offers its agents. |

The switches, and the environment variable each reads:

| Switch | Env | Default |
| --- | --- | --- |
| `methods.card.enabled` | `BOX_OFFICE_CARDS_ENABLED` | on |
| `methods.card.server_side_encrypted_fields` | `BOX_OFFICE_CARD_SERVER_SIDE_ENCRYPTED_FIELDS` | off |
| `methods.bank_account.enabled` | `BOX_OFFICE_BANK_ACCOUNTS_ENABLED` | on |
| `methods.bank_account.raw_entry` | `BOX_OFFICE_BANK_ACCOUNT_RAW_ENTRY` | off |
| `gateways.adyen.send_shopper_email` | `BOX_OFFICE_ADYEN_SEND_SHOPPER_EMAIL` | off |
| `idempotency.required` | `BOX_OFFICE_IDEMPOTENCY_REQUIRED` | on |
| `webhooks.enabled` | `BOX_OFFICE_WEBHOOKS_ENABLED` | on |
| `follow_ups.status.enabled` | `BOX_OFFICE_FOLLOW_UP_STATUS_ENABLED` | off |
| `schedule.enabled` | `BOX_OFFICE_SCHEDULE_ENABLED` | on |
| `routes.enabled` | `BOX_OFFICE_ROUTES_ENABLED` | on |
| `mcp.web.enabled` | `BOX_OFFICE_MCP_WEB_ENABLED` | on |
| `mcp.local.enabled` | `BOX_OFFICE_MCP_LOCAL_ENABLED` | on only while `APP_ENV` is `local` |
| `mcp.writes.enabled` | `BOX_OFFICE_MCP_WRITES_ENABLED` | on |
| `guardian.enabled` | `BOX_OFFICE_GUARDIAN_ENABLED` | on |
| `authorization.enabled` | `BOX_OFFICE_AUTHORIZATION_ENABLED` | on |
| `audit.enabled` | `BOX_OFFICE_AUDIT_ENABLED` | on |
| `cortex.enabled` | `BOX_OFFICE_CORTEX_ENABLED` | on |

The defaults are the safe ones: webhooks refuse with 503 until a secret is set, raw bank entry and server-posted card fields are off, a mutating call without an `Idempotency-Key` is refused, and follow-up status polling is off.

## Features

Each of these can be turned on and off. With [Laravel Pennant](https://laravel.com/docs/pennant) installed the flag decides, for everyone or for one user, and the config switch is only its starting value: once Pennant has stored a flag, change the flag and not the config. Without Pennant the config switch decides.

| Flag | Config switch in `config/box-office.php` | Default | What it covers |
|---|---|---|---|
| `box-office.api` | `routes.enabled` | on | The JSON API |
| `box-office.mcp` | `mcp.web.enabled` | on | The web MCP server |
| `box-office.history.api` | `keen.history.routes` | on | The route that lists this package's history, served through Keen |
| `box-office.history.mcp` | `keen.history.mcp` | on | The history tool on the MCP server |
| `box-office.cortex` | `cortex.enabled` | on | Offering the MCP server and its tools to agents, with Cortex installed. One value for everyone |
| `box-office.webhooks` | `webhooks.enabled` | on | The public gateway webhook routes |
| `box-office.cards` | `methods.card.enabled` | on | Saving cards |
| `box-office.bank-accounts` | `methods.bank_account.enabled` | on | Saving bank accounts |
| `box-office.follow-up-status` | `follow_ups.status.enabled` | off | The scheduled checks of a follow-up's remote status |
| `box-office.mcp-writes` | `mcp.writes.enabled` | on | The MCP tools that change something |

`Feature::for(null)->activate('box-office.api')` sets a flag for everyone, and `Feature::for($user)->activate(...)` for one user. Pennant's own `database` store keeps what it has already given each user, so there also call `Feature::activateForEveryone('box-office.api')`. With Pennant every route is registered and answers 404 while its flag is off. A flag says whether a feature exists; permissions still decide who may use it. `webhooks` and `follow-up-status` have one value for everyone, because no one is signed in where they are checked: a value set for one user is ignored.

## Using it

Register what can be paid for (see [Payables](#payables)), then pay from the browser through the gateway's hosted fields and post the gateway's payload:

```http
POST /box-office/payments
Idempotency-Key: 6b1f0c2e-6a0e-4f43-9a1d-0b7a2c1e9f10

{
    "payable_type": "invoice",
    "payable": {"invoices": ["INV-1042"]},
    "payment_method": {"gateway_payload": {"type": "scheme", "...": "from the drop-in"}},
    "return_url": "https://app.test/checkout/return"
}
```

The answer is `201` with the payment in `succeeded`, `requires_capture`, `requires_action` (with `next_action` for 3-D Secure: hand it to the gateway's client SDK, then `POST payments/{payment}/confirm` with what it returns), `processing` or `unknown`; a decline is `402 payment_declined` with the payment under `payment`. A saved method pays with `"payment_method": {"stored": "pm_..."}`.

From code, merchant-initiated charges of a saved method go through the facade:

```php
use RefactorCircus\BoxOffice\Domains\Payment\Data\ChargeOffSessionData;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Facades\BoxOffice;

$payment = BoxOffice::chargeOffSession(new ChargeOffSessionData(
    payableType: 'subscription',
    payable: ['period' => '2027-01'],
    method: 'pm_01JF...',
    agreement: Agreement::Subscription,
    idempotencyKey: 'renewal-2027-01-acct-42',
));
```

Listen for the outcome events (`PaymentSucceededActionEvent`, `PaymentFailedActionEvent`, ...) to react; see [Events](#events).

## PCI DSS scope

BoxOffice is built so that your app can stay in **SAQ A**, the smallest PCI DSS self-assessment, which requires that every element of the payment page that captures card data comes from the gateway:

- **Embed only gateway-hosted fields, drop-in or sessions** (Adyen Drop-in, Components with hosted fields, or `POST payments/sessions` for the session flow). Card numbers and security codes go from the shopper's browser to the gateway; your server receives the gateway's opaque payload and, for saved methods, a token it stores encrypted. BoxOffice refuses `card_number`, `cvc`, `cvv`, `expiry*` and similar keys at any depth of a request.
- **Protect the page that embeds them.** SAQ A still covers the scripts on your checkout page: PCI DSS 4.0 requirement 6.4.3 (an inventory of every script on the payment page, each authorised and checked for integrity) and 11.6.1 (detect unauthorised changes to the page's HTTP headers and content). BoxOffice cannot do this for you; a Content Security Policy that allows only your and the gateway's script origins, plus change detection, is the usual answer.
- **SAQ A-EP when you turn on `box-office.methods.card.server_side_encrypted_fields`.** It lets your server receive the gateway's client-side-encrypted card fields (Adyen `encrypted*`) and pass them on; your server then handles card data in encrypted form, which is SAQ A-EP scope.
- **Raw bank entry is privacy scope, not PCI.** `box-office.methods.bank_account.raw_entry` (off) accepts raw account and routing numbers under `bank_account` on `POST methods`; they go only to the gateway, never stored, logged or put in events, but your server sees them.

BoxOffice keeps card data off your server; it cannot protect your checkout page's scripts. That part is yours.

## Money

Every amount is an integer in the currency's ISO 4217 minor unit beside its code: `{"value": 1250, "currency": "USD"}` is $12.50, `{"value": 500, "currency": "JPY"}` is ¥500, `{"value": 1250, "currency": "KWD"}` is 1.250 KWD. Decimal or float input is refused, and events carry `RefactorCircus\BoxOffice\Support\Money`, never floats.

`Money` is immutable (`Money::of(1250, 'USD')`, `add()`, `subtract()`, `equals()`, `toArray()`) and refuses arithmetic across currencies. `Currency` reads its exponent from a bundled ISO 4217 table; a gateway may use another exponent for a currency (`Gateway::minorUnits()`), and BoxOffice scales amounts to it and back. A payable chooses a payment's currency; a capture, refund or webhook amount in another currency is refused (`422 currency_mismatch`, or `mismatch` for a webhook). Every amount column is `*_minor` beside a `currency` column on the same row.

## Idempotency

Every POST and the DELETE carries an `Idempotency-Key` header (1-255 visible ASCII characters; a UUID is best):

- the same key and body again **replays** the first answer, with `Idempotent-Replayed: true`;
- the same key with another body is `422 idempotency_key_reused`;
- a retry while the first is still running is `409 idempotency_in_progress` with `Retry-After` (and `abandoned: true` once its lock is older than `idempotency.lock_seconds`);
- no key is `400 idempotency_key_missing` while `idempotency.required` is on (the default).

A request refused before it ran (authentication, authorization, validation, a missing record) releases its key, so you can fix it and retry with the same key. Anything after that, a decline included, is stored and replayed. Keys are kept `idempotency.retention_hours` (24) and pruned hourly; a payment is never created twice even after its key is pruned, because each record keeps the request key it was made under.

Every gateway call carries its own idempotency key too (the payment's public id for an authorisation, the capture's or refund's for those), so BoxOffice's own retries never double-charge either. A call whose outcome is unclear makes the payment `unknown`; it is never re-sent blindly.

MCP write tools take the key as an `idempotency_key` argument, with the same rules.

## Payment lifecycle

```mermaid
stateDiagram-v2
    [*] --> requires_payment_method: session created
    [*] --> processing: payment created
    requires_payment_method --> processing
    requires_payment_method --> requires_action
    processing --> requires_action: 3-D Secure / redirect
    requires_action --> processing: confirm
    processing --> requires_capture: authorised, manual capture
    processing --> succeeded: authorised, automatic capture
    processing --> failed: declined
    processing --> unknown: outcome unclear
    unknown --> succeeded: lookup or webhook
    unknown --> failed: lookup or webhook
    requires_capture --> succeeded: captured
    requires_capture --> canceled: voided
    requires_capture --> failed
    requires_payment_method --> canceled: session expired
    succeeded --> [*]
    canceled --> [*]
    failed --> [*]
```

| From | May move to |
| --- | --- |
| `requires_payment_method` | `requires_action`, `processing`, `requires_capture`, `succeeded`, `canceled`, `failed`, `unknown` |
| `requires_action` | `processing`, `requires_capture`, `succeeded`, `canceled`, `failed`, `unknown` |
| `processing` | `requires_action`, `requires_capture`, `succeeded`, `canceled`, `failed`, `unknown` |
| `unknown` | `requires_action`, `processing`, `requires_capture`, `succeeded`, `canceled`, `failed` |
| `requires_capture` | `succeeded`, `canceled`, `failed` |
| `succeeded`, `canceled`, `failed` | nothing (terminal) |

`RecordPaymentResultAction` is the only writer of a payment's status, whether the result comes from the API call, a webhook or a recovery; a result that arrives after a later one is ignored as out of order. A payment is **secured** once funds are held (`requires_capture`) or taken (`succeeded`): its payable's `secured()` runs once, and its follow-ups are created in the same transaction. An unclear capture or void is tracked on the capture, never by moving a held payment to `unknown`. `unknown` payments are resolved by lookup (drivers with `RetrievesPayments`) every few minutes, by the gateway's webhook, or by an operator ([Recovery runbook](#recovery-runbook)).

## Payables

A payable is anything your app takes payment for: invoices, an order, a booking. Implement `RefactorCircus\BoxOffice\Domains\Payable\Contracts\Payable` and register it under the name callers send as `payable_type`:

```php
// config/box-office.php
'payables' => ['invoice' => App\Payments\InvoicePayable::class],
```

| Method | Does |
| --- | --- |
| `static rules()` | Validation rules of this type's `payable` input. |
| `prepare(Payer $payer, array $input): PreparedPayable` | Price the selection: `PayableLine`s (each line's `key` is claimed), the total `Money`, a display name, and optionally the claim scope, a forced capture method, allowed method types, level 2/3 data and a merchant reference. Throw a field-keyed `ValidationException` to refuse. |
| `reserve($payment, $prepared)` | The payment, lines and claims were just inserted. |
| `secured($payment)` | Once, when funds are held or taken: place the order. |
| `captured($payment)` | A manually captured payment reached `succeeded`. |
| `fail($payment)` / `cancel($payment)` | The payment failed or was voided (or its session expired); its claims are already released. |
| `refunded($payment, $refund)` | A refund succeeded. |
| `claimConflictMessage()` | The message under `payable` when another payment holds a claim on a line. |
| `present($line)` | A line as resources and receipts show it. |

**Claims** stop two payments for the same thing: each line key is claimed (unique per claim scope) while its payment is live, so a second payment for a claimed invoice fails with a `payable` validation error. Claims are released when a payment fails or is canceled; `box-office:release-claims` releases them by hand for a terminal payment. A payable that also implements `ListsPayables` serves `GET payables/{type}` (`box-office.payables.index`), the payer's open items.

## Payers

A payer is whoever pays: by default the signed-in user. `box-office.payers` maps aliases to payer models, so a payer may be a user, an organization (for example a [Roster](https://github.com/Refactor-Circus/Roster) organization) or any model of yours:

```php
// config/box-office.php
'payers' => [
    'user' => App\Models\User::class,
    'organization' => RefactorCircus\Roster\Domains\Organization\Models\OrganizationModel::class,
],
'resolvers' => [
    'payer' => App\Payments\OrganizationPayerResolver::class,   // pays as the user's current organization
],
```

Records store the alias and the payer's key (`payer_type`, `payer_id`), with no foreign key to your tables. The payer resolver (`PayerResolver`: `forRequest()`, `forActor()`) decides who pays for a request; the default resolves the signed-in user under `user`. Each payer gets a gateway customer per gateway scope (`CustomerModel`), named by an opaque `cus_` reference (`box-office.customers.reference`), never an email or a name.

## Payment methods

`POST methods` (`box-office.methods.store`) saves a method from the gateway's payload with a zero-amount check, records the stored-credential consent, and answers `201` with the method, `202` with the setup while it needs 3-D Secure (`POST method-setups/{setup}/confirm`) or waits for the gateway, `402 method_declined` or `503 gateway_unavailable`. It is rate-limited per caller (`limits.methods_per_minute`, `methods_per_hour`) against card testing.

- Methods are **gateway tokens, encrypted at rest**, found by a blind index; the API never shows the token, its hash, the network transaction reference, the fingerprint or the billing address. Brand, last four and expiry are kept in clear.
- A method is usable only in the gateway, merchant account and environment it was saved in; an expired card is refused.
- **Deduplicated by fingerprint**: saving the same card again records a second consent on the existing method.
- **Consent ledger** (`ConsentModel`, append-only): who agreed to what notice, for which agreement (`card_on_file`, `subscription`, `unscheduled`), from which IP, for every first use. Payments then carry CIT/MIT flags: a stored customer-initiated payment is `subsequent`, and `BoxOffice::chargeOffSession()` sends merchant-initiated charges only under a matching `subscription` or `unscheduled` agreement with the method's network transaction reference.
- `DELETE methods/{method}` (`box-office.methods.destroy`) asks your `MethodRemovalGuard` (`resolvers.method_removal`), disables the token at the gateway (`methods.disable_on_delete`), then removes the method.
- Token lifecycle webhooks (created, updated, disabled) update expiry and network-token flags and disable methods; a token BoxOffice does not know yet is held `unmatched`, then `requires_reconciliation` after `tokens.reconciliation_hours`.

Raw bank entry (when `methods.bank_account.raw_entry` is on) posts `bank_account: {account_number, routing_number, holder_name, account_type, country}` instead of `gateway_payload`; US routing numbers are checksum-checked.

## Captures, voids, refunds and disputes

- **Capture** `POST payments/{payment}/captures` (`box-office.payments.captures.store`) with an optional `amount` and `final`: partial and multiple captures where the gateway supports them; over-capture is refused. Answers `201` with the capture as it stands: Adyen confirms captures by webhook, so it is `pending` until then.
- **Void** `POST payments/{payment}/cancel` (`box-office.payments.cancel`) with an optional `reason`: `200` when canceled, `202` while the gateway confirms. A payment with captured funds is refused (close it with a `final` capture). The payer may void their own uncaptured payment; others need `box-office.payments.cancel` and your `CancelAuthorizer`.
- **Refund** `POST payments/{payment}/refunds` (`box-office.payments.refunds.store`) with an optional `amount`, `reason` and `metadata`: partial and multiple refunds up to what was captured, counting refunds still in flight. Over-refunds are refused. `GET payments/{payment}/refunds` lists them.
- **Disputes** arrive only by webhook (chargebacks, requests for information, outcomes) and are listed by `GET disputes` (`box-office.disputes.index`). Each holds its status (`needs_response`, `under_review`, `won`, `lost`, `accepted`), amount, reason and `evidence_due_by`; disputes nearing their due date are reported. BoxOffice does not submit evidence: do that in the gateway.

Captures and refunds that the gateway reverses later (Adyen `CAPTURE_FAILED`, `REFUNDED_REVERSED`) take their amount back off the payment. Captures and refunds keep a `settled_at` for reconciliation (roadmap).

## Webhooks

Gateways post to `POST {webhooks.prefix}/{gateway}` (`box-office.webhooks.receive`, by default `https://your-app/box-office/webhooks/adyen`); the Adyen driver also takes token webhooks at `POST {webhooks.prefix}/{gateway}/tokens` (`box-office.webhooks.tokens`). The routes sit outside the API middleware and are not signed in: every notification is verified by its signature, a gateway without a webhook secret answers 503, a bad signature or another environment 403. Verified notifications are stored once (payload encrypted, de-duplicated per gateway), acknowledged before any processing, and processed on the queue (`ProcessGatewayEventJob`, 5 tries).

**Adyen setup.** In the Customer Area, add a Standard webhook pointing at `/box-office/webhooks/adyen`, JSON, with HMAC: put its key in `BOX_OFFICE_ADYEN_WEBHOOK_HMAC_KEY` (the previous key in `..._WEBHOOK_PREVIOUS_HMAC_KEY` while you rotate). Enable at least AUTHORISATION, CAPTURE, CAPTURE_FAILED, CANCELLATION, REFUND, REFUND_FAILED, REFUNDED_REVERSED and the dispute events (NOTIFICATION_OF_CHARGEBACK, CHARGEBACK, CHARGEBACK_REVERSED, REQUEST_FOR_INFORMATION, SECOND_CHARGEBACK, PREARBITRATION_WON, PREARBITRATION_LOST). For stored methods, add the recurring token lifecycle webhook at `/box-office/webhooks/adyen/tokens` with its own HMAC key (`BOX_OFFICE_ADYEN_TOKEN_WEBHOOK_HMAC_KEY`).

Each stored event (`GatewayEventModel`) ends `processed`, `ignored` (duplicate, out of order, no change), `mismatch` (amount, currency, merchant account or environment differ), `unmatched`, `failed`, `unsupported` or `requires_reconciliation`. `GET gateway-events` (`box-office.gateway-events.index`) is the inbox, and `POST gateway-events/{event}/replay` (`box-office.gateway-events.replay`) or `box-office:webhooks:replay` re-processes one. Payloads are cleared after `webhooks.retention_days` (90); the rows stay.

> **Sync queues.** On the `sync` queue connection an event is processed inside the webhook request, before the acknowledgement is sent. That is fine for tests; in production use a real queue so the gateway is answered at once.

## Follow-ups

A follow-up is a side effect of a secured payment that must happen exactly once and may fail: an ERP push, a fulfilment call, a receipt. Implement `RefactorCircus\BoxOffice\Domains\FollowUp\Contracts\FollowUp` and register it in `box-office.follow_ups.handlers` (the package ships none):

```php
final class PushToErp implements FollowUp
{
    public function appliesTo(PaymentModel $payment): bool { return $payment->payable_type === 'invoice'; } // read-only, in the payment's transaction
    public function timeout(): int { return 30; }

    public function deliver(PaymentModel $payment, FollowUpModel $followUp): FollowUpOutcome
    {
        $response = $this->erp->post($payment);   // outside any transaction

        return $response->ok() ? FollowUpOutcome::delivered($response->json('id')) : FollowUpOutcome::retryable('erp_'.$response->status());
    }
}
```

When a payment is secured, one `pending` follow-up per applicable handler is created in the same transaction and `DeliverFollowUpJob` runs after commit. The job claims it under lock (`pending` to `sending`, a new `attempt_id`, a lease until **now + max(`lease_seconds`, `timeout()` + 60) seconds**), calls `deliver()` outside the transaction and records the outcome:

| Outcome | Result |
| --- | --- |
| `FollowUpOutcome::delivered($receipt)` | `delivered`, with the receipt. |
| `FollowUpOutcome::uncertain($code)` | `unknown`: it may have reached the other side, so it is never resent blindly. A thrown exception counts as uncertain (`connection_error`, `delivery_error`). |
| `FollowUpOutcome::retryable($code)` | Back to `pending`; the next sweep delivers it again. |
| `FollowUpOutcome::failed($code)` | `failed`. |
| `FollowUpOutcome::parked()` | Back to `pending` without counting the attempt. |

After `max_attempts` (3) it fails with `attempts_exhausted`. A lease that runs out turns `sending` into `unknown`/`lease_expired`, never a retry. A late answer lands only while its `attempt_id` still matches.

**Status checks.** A handler that also implements `ChecksStatus` (`lookup()` returning a `RemoteStatus` or null, `matches()`) is polled while `follow_ups.status.enabled` is on, every `status.interval_minutes` up to `status.max_attempts`, for follow-ups `unknown` or `delivered` without a final answer. `reconciliation` becomes `matched` (an `unknown` one turns `delivered`), `pending`, `not_found` (never authorises a resend), `mismatch`, `failed` (a permanent 4xx) or `unavailable`.

**Issues.** `ReportPaymentIssuesAction` (part of `box-office:dispatch-pending`) reports `PaymentRequiresAttentionException` (public id and issue code only) at most once a day per issue, through your exception handler: hook it into your alerting. The issue codes: `payment_unknown`, `payment_processing`, `capture_pending`, `capture_unknown`, `refund_pending`, `refund_unknown` (older than `recovery.report_after_minutes`), `dispute_evidence_due`, and `follow_up_unknown:{name}`, `follow_up_failed:{name}`, `follow_up_mismatch:{name}`, `follow_up_conflict:{name}`.

## Recovery runbook

When a payment, capture, refund or follow-up is stuck, recover it from evidence, never by guessing:

1. **Inspect**: `php artisan box-office:inspect pay_...` prints the payment, its gateway events, follow-ups and past recoveries. It changes nothing and calls no gateway.
2. **Check the gateway** (its dashboard, or the gateway view `box-office:recover` prints for drivers with `RetrievesPayments`) and decide whether the operation happened.
3. **Preview**: `php artisan box-office:recover payment pay_...` lists what an apply would do and every guard it still needs. A preview writes a `recoveries` row too.
4. **Stop the workers** that could touch it (queue workers, the scheduler), so nothing races you.
5. **Apply**: `php artisan box-office:recover payment pay_... --apply --actor="ops:jo" --evidence="Adyen CA: authorised, psp 8815..." --expected-state=unknown --workers-stopped --confirmed-present`.

`--apply` needs `--actor`, `--evidence`, `--expected-state` (it must match), `--workers-stopped`, exactly one of `--confirmed-absent` / `--confirmed-present`, and `recovery.quiet_minutes` (15) since the record last changed; for payments, an apply the gateway's view contradicts is refused. It never calls a mutating gateway method, and applies through the same record actions as webhooks. Kinds: `payment` (from `unknown`, `processing`, `requires_action`), `capture` and `refund` (from `pending`, `unknown`), `follow-up` (`pay_...:{name}`, from `unknown`, `failed`; absent re-queues it, the only path that resends an uncertain follow-up). `--remote-reference` records the gateway reference or follow-up receipt.

`box-office:release-claims pay_... --key=INV-1042 --reason="..." --actor="ops:jo" --apply` releases named claims of a terminal payment, all or nothing. Every run of either command leaves a `RecoveryModel` row.

## Console commands

| Command | Does |
| --- | --- |
| `box-office:dispatch-pending` | The sweep: requeue pending webhook events, resolve unknown payments, expire follow-up leases, report issues, deliver pending follow-ups, expire sessions, age unmatched token events. |
| `box-office:inspect {payment}` | Show a payment (public id or merchant reference) with its events, follow-ups and recoveries. Read-only. |
| `box-office:webhooks {--status=} {--category=} {--gateway=} {--per-page=25} {--page=1}` | List stored gateway events. Read-only. |
| `box-office:webhooks:replay {event} {--force}` | Re-process a `failed`, `unmatched`, `requires_reconciliation` or `mismatch` event (any with `--force`). |
| `box-office:webhooks:prune` | Clear payloads older than `webhooks.retention_days`. |
| `box-office:idempotency:prune` | Delete expired idempotency keys. |
| `box-office:encryption:rotate {--chunk=500}` | Re-encrypt every encrypted column with the current key and rebuild blind indexes. |
| `box-office:recover {kind} {reference} {--apply} ...` | Evidence-based recovery ([runbook](#recovery-runbook)). |
| `box-office:release-claims {payment} {--key=*} {--reason=} {--actor=} {--apply}` | Release claims of a terminal payment. |

Exit codes: 0 done, 1 refused or failed, 2 invalid input. Read-only commands say so on their last line.

## Schedule

Unless `box-office.schedule.enabled` is false, BoxOffice registers:

| Entry | When |
| --- | --- |
| `box-office:dispatch-pending` | Every five minutes, without overlapping. |
| `box-office:idempotency:prune` | Hourly. |
| `box-office:webhooks:prune` | Daily. |
| `box-office:follow-ups:check-status` (`CheckFollowUpStatusJob`) | Every five minutes, only while `follow_ups.status.enabled` is on. |

With the schedule off, run `box-office:dispatch-pending` yourself every few minutes, and the prunes.

## Encryption and key rotation

Gateway tokens, network transaction references, billing addresses, 3-D Secure and session payloads, setup contexts, raw webhook payloads and stored idempotent responses are encrypted at rest with `box-office.encryption.key` (else `APP_KEY`). Tokens are found by a blind index (HMAC-SHA256 under `encryption.index_key`, else a key derived from the encryption key).

To rotate the key:

1. Generate a new 32-byte key. Set it as `BOX_OFFICE_ENCRYPTION_KEY` and move the old one into `BOX_OFFICE_ENCRYPTION_PREVIOUS_KEYS` (comma-separated). Deploy: reads try the current key, then the previous ones.
2. Run `php artisan box-office:encryption:rotate`. It re-encrypts every encrypted column in chunks, each in its own transaction, skips values already under the current key (so it is safe to resume), and recomputes token blind indexes.
3. Once it finishes, drop the old key from `previous_keys`.

Without a dedicated `index_key`, rotating the encryption key also changes every token's blind index, which step 2 rebuilds; set `BOX_OFFICE_ENCRYPTION_INDEX_KEY` to keep indexes stable across rotations. A value no key can read stops the command with exit 1: add the missing key to `previous_keys` and run it again.

## HTTP API

Behind `box-office.routes.middleware`, under `box-office.routes.prefix` (`/box-office`). Records are addressed by public id (`pay_...`, `pm_...`). Every POST and the DELETE need an `Idempotency-Key`. Errors are RFC 9457 problem documents (`application/problem+json`, `type` `urn:box-office:problem:{type}`); validation errors carry `errors` by field.

| Route | Name | Needs |
| --- | --- | --- |
| `GET payables/{type}` | `box-office.payables.index` | `box-office.payments.create` |
| `GET payments` | `box-office.payments.index` | your own, or `box-office.payments.view-any` |
| `POST payments` | `box-office.payments.store` | `box-office.payments.create` (+ approval when gated) |
| `POST payments/sessions` | `box-office.payments.sessions.store` | `box-office.payments.create` |
| `GET payments/{payment}` | `box-office.payments.show` | `view` |
| `POST payments/{payment}/confirm` | `box-office.payments.confirm` | `update` |
| `GET payments/{payment}/events` | `box-office.payments.events.index` | `view` |
| `POST payments/{payment}/captures` | `box-office.payments.captures.store` | `box-office.payments.capture` (+ approval) |
| `POST payments/{payment}/cancel` | `box-office.payments.cancel` | payer or `box-office.payments.cancel` (+ approval) |
| `GET payments/{payment}/refunds` | `box-office.payments.refunds.index` | `view` |
| `POST payments/{payment}/refunds` | `box-office.payments.refunds.store` | `box-office.payments.refund` (+ approval) |
| `GET disputes` | `box-office.disputes.index` | `box-office.disputes.view` |
| `GET methods` | `box-office.methods.index` | `box-office.methods.manage` (another payer's: `box-office.methods.manage-any`) |
| `POST methods` | `box-office.methods.store` | `box-office.methods.manage` |
| `DELETE methods/{method}` | `box-office.methods.destroy` | `delete` (+ approval) |
| `GET method-setups/{setup}` | `box-office.method-setups.show` | `view` |
| `POST method-setups/{setup}/confirm` | `box-office.method-setups.confirm` | `update` |
| `GET gateway-events` | `box-office.gateway-events.index` | `box-office.events.view` |
| `POST gateway-events/{event}/replay` | `box-office.gateway-events.replay` | `box-office.events.replay` |
| `GET follow-ups` | `box-office.follow-ups.index` | `box-office.operations.view` |
| `GET recoveries` | `box-office.recoveries.index` | `box-office.operations.view` |
| `GET history` | `box-office.history.index` (Keen) | `box-office.audit.view`, or `view` on the record |
| `POST webhooks/{gateway}` | `box-office.webhooks.receive` | the gateway's signature |
| `POST webhooks/{gateway}/tokens` | `box-office.webhooks.tokens` | the gateway's signature |

Status codes: `201` created (a payment in any status but failed), `202` accepted but not final, `400` idempotency key missing or invalid, `402` declined (`payment_declined`, `method_declined`), `403` forbidden or `approval_required`, `409` idempotency in progress, `410` approval expired, `422` validation, `currency_mismatch`, `operation_not_supported` or `idempotency_key_reused`, `429` `rate_limited` with `Retry-After`, `503` `gateway_unavailable`. Lists are paginated (`per_page`, `page`). `BoxOffice::routes('billing', ['api', 'auth:api'], 'billing.')` mounts the API group again under another prefix.

**OpenAPI.** [`openapi.json`](openapi.json) (OpenAPI 3.1) describes every route above under its route name as `operationId`, the `Idempotency-Key` header, every problem type and the approval answers. Never edit it by hand: after changing a route, request or resource, run `composer openapi:generate` (it exports with `php vendor/bin/testbench workbench:openapi openapi.json` against an in-memory database, so the output is the same everywhere) and commit it. `tests/Feature/OpenApiTest.php` fails while it differs from a fresh export or misses a route. A TypeScript client is on the [roadmap](docs/agent/product/roadmap.md).

## TypeScript client

`client/` is `@refactor-circus/box-office-client`, a typed [openapi-fetch](https://openapi-ts.dev/openapi-fetch/) client generated from `openapi.json`:

```ts
import { createBoxOfficeClient } from '@refactor-circus/box-office-client';

const boxOffice = createBoxOfficeClient({ baseUrl: 'https://app.test/box-office', credentials: 'include' });

const { data } = await boxOffice.GET('/payments', { params: { query: { status: 'requires_capture' } } });
await boxOffice.POST('/payments/{payment}/captures', {
    params: { path: { payment: 'pay_01j…' }, header: { 'Idempotency-Key': crypto.randomUUID() } },
    body: {},
});
```

It exports `createBoxOfficeClient`, `BoxOfficeClient`, `BoxOfficeClientOptions`, `BoxOfficeSchemas` and the generated `paths`, `components` and `operations` types. A gated write may answer `403 approval_required`: send the same body and `Idempotency-Key` again with `approval_id` and `approval_code` (see [Approvals](#approvals)). Contributors regenerate the document and the client with `composer client:generate` (Node required); `client/openapi.sha256` stamps the document the client came from, and `composer test` fails, without Node, when either is stale.

## Atrium module

BoxOffice ships its [Atrium](https://github.com/Refactor-Circus/Atrium) admin front end as a JavaScript module, built into `dist/atrium/` (committed, so hosts never run Node) and declared in `composer.json` `extra.atrium` (key `box-office`, `dist/atrium/atrium.js`, `dist/atrium/atrium.css`, `dist/atrium/integration.json`). Atrium finds it on its own; the `box-office.atrium` feature switches it.

- **Screens** (nav group *Payments*): Payments (`/box-office/payments`, filtered by status and payable type); a payment (`/box-office/payments/{id}`: amounts, method, lines, captures, refunds, disputes, the event timeline, its follow-ups and recovery runs, and Capture, Void and Refund); Payment methods (`/box-office/methods`: yours, or another payer's with `box-office.methods.manage-any`, and Remove); Webhook inbox (`/box-office/gateway-events`, with Replay); Follow-ups (`/box-office/follow-ups`) and Recovery runs (`/box-office/recoveries`), with `box-office.operations.view`.
- **Widgets:** *Awaiting capture*, *Webhook failures* and *Follow-ups needing attention*.
- **Approvals:** Capture, Void, Refund and Remove send an `Idempotency-Key`; when Guardian asks for an approval, a dialog shows what is being approved and where the code went, and sends the code with the same request.
- Built to WCAG 2.2 AA. Contributors rebuild it in `atrium/` with `pnpm install`, `pnpm test` and `pnpm build`; `composer test` fails when `dist/atrium` is older than its sources.

## MCP

`BoxOfficeServer` offers the same operations as tools, over HTTP at `box-office.mcp.web.route` (`mcp/box-office`, behind `mcp.web.middleware`) and, while `APP_ENV` is `local`, over stdio as `php artisan mcp:start box-office`:

- Reads (annotated read-only): `list-payments-tool`, `show-payment-tool`, `list-payment-methods-tool`, `list-payables-tool`, `list-refunds-tool`, `list-disputes-tool`, `list-gateway-events-tool`, `show-payment-history-tool` (one payment's Keen history).
- Writes: `create-payment-tool` (a **saved method only**: agents never handle card entry), `capture-payment-tool`, `cancel-payment-tool`, `create-refund-tool`, `delete-payment-method-tool`. Each takes `idempotency_key` and, while approvals are on, the approval answer fields (`approval_id`, `approval_code`, `approval_assertion`, `approval_method`, `resend`). They are registered only while `box-office.mcp.writes.enabled` is on and the default gateway supports the capability (captures, voids, refunds).
- `list-box-office-history-tool`: BoxOffice's whole audit history, from Keen, while `box-office.keen.history.mcp` and `box-office.audit.enabled` are on.

Tools check the same policies and abilities as the API, call the same actions, and answer structured content shaped like the API's responses; errors are the API's problem documents. Amounts are `{value, currency}` in minor units.

## Approvals

With `box-office.guardian.enabled` on, BoxOffice registers five Guardian approval definitions:

| Approval key | Operation | Gated by default when |
| --- | --- | --- |
| `box-office.payment.create` | Make a payment | every MCP call; staff paying for another payer |
| `box-office.payment.capture` | Capture a payment | every MCP call; staff capturing another payer's payment |
| `box-office.payment.cancel` | Void a payment | every MCP call; staff voiding another payer's payment |
| `box-office.refund.create` | Refund a payment | every MCP call; staff refunding another payer's payment; any refund at or over `box-office.guardian.refund_threshold.{CURRENCY}` |
| `box-office.method.delete` | Delete a payment method | every MCP call; staff removing another payer's method |

The threshold is in minor units per currency (`'refund_threshold' => ['USD' => 50000]`); a currency left out gates every refund. The person who approves is always the caller (a one-time code bound to the amount, currency, payable, payer and method brand and last four they are shown), with no staff bypass. Which approvals Guardian enforces, and how, is Guardian policy.

Over HTTP a gated call first answers **`403 approval_required`** as a problem document (`application/problem+json`, `type` `urn:guardian:problem:approval_required`) with the approval: its `id`, method, where the code went and its expiry. **Call again with the same `Idempotency-Key` and the same body**, plus `approval_id` and `approval_code` (or `approval_assertion` for a passkey); the answer fields are left out of the idempotency fingerprint, so the key still matches. Other answers: `approval_invalid` (422), `approval_expired` (410), `approval_rate_limited` (429) and `approval_unavailable` (503). An MCP write answers the same fields as structured content.

## Permissions

People see and act on their own payments and methods. While `box-office.authorization.enabled` is on (leave it on in production), the policies ask these abilities of your role store (Guardian), or of the Gate without one:

| Ability | Lets you | Built-in roles |
| --- | --- | --- |
| `box-office.payments.create` | Pay for payables, and list what can be paid for. | admin, member |
| `box-office.payments.view` | See your own payments. | admin, member |
| `box-office.payments.view-any` | See everyone's payments. | admin |
| `box-office.payments.capture` | Capture authorised payments. | admin |
| `box-office.payments.cancel` | Void other people's payments (a payer may void their own uncaptured payment without it). | admin |
| `box-office.payments.refund` | Refund payments. | admin |
| `box-office.disputes.view` | See disputes (chargebacks). | admin |
| `box-office.methods.manage` | List, save and delete your own payment methods. | admin, member |
| `box-office.methods.manage-any` | Manage other payers' payment methods. | admin |
| `box-office.events.view` | Read the gateway webhook inbox. | admin |
| `box-office.events.replay` | Replay a stored gateway webhook event. | admin |
| `box-office.audit.view` | Read BoxOffice's whole history in the audit log. | admin |
| `box-office.operations.view` | See follow-ups and recovery runs across payments. | admin |
| `box-office.spotlight` | `spotlight.enabled` | on |

Rename an ability by pointing its key in `box-office.abilities` at another name; replace a policy in `box-office.policies`.

## Audit history

[Keen](https://github.com/Refactor-Circus/Keen), the suite's audit log, is installed with BoxOffice and records every BoxOffice action with who made it and what changed, while `box-office.audit.enabled` is on. Tokens, token hashes, network transaction references, billing addresses, payloads, next actions, encrypted contexts, stored responses, fingerprints, request keys, IP addresses and user agents never reach it. Read it from `GET /box-office/history` (`box-office.history.index`, filter with `subject_type` and `subject_id`; while `box-office.keen.history.routes` is on) or the `list-box-office-history-tool` (while `box-office.keen.history.mcp` is on) and `show-payment-history-tool` MCP tools: the whole history needs `box-office.audit.view`, one record's needs `view` on it, and a guest never reads it. BoxOffice requires Keen 4, which serves a package's history only where the package opts in: BoxOffice does so with `Keen::historyRoutes()` in its route group and `Keen::historyTools()` in its server's `createContext()`, and redacts per model with `redactFor()`.

## Events

Every action dispatches a starting and a finished event (`PaymentCapturingActionEvent` / `PaymentCapturedActionEvent`, ...), and every model fires one event per lifecycle hook. The outcome events are the ones to listen for; they are dispatched after the transaction commits, and a throwing listener is reported without undoing the change:

- `PaymentSucceededActionEvent` (with `ReceiptData`), `PaymentFailedActionEvent`, `PaymentRequiresCaptureActionEvent`, `PaymentRequiresActionActionEvent`, `PaymentCanceledActionEvent`;
- `RefundSucceededActionEvent` (with `ReceiptData`), `RefundFailedActionEvent`;
- `DisputeOpenedActionEvent`, `DisputeUpdatedActionEvent`, `DisputeClosedActionEvent`;
- `MethodSavedActionEvent`, `MethodDeletedActionEvent`.

Events carry public ids, the payable type, the method type, `Money`, the status before and after, and the gateway (a `PaymentSnapshot`); never an email, an address, a token or a payload.

## Cortex

When [Cortex](https://github.com/Refactor-Circus/Cortex) is installed, it offers BoxOffice's MCP tools to its agents (writes still approval-gated); BoxOffice calls nothing of Cortex's, and Cortex reads `box-office.cortex` (`enabled`, `server`, `tools`, `tags`). Set `BOX_OFFICE_CORTEX_ENABLED=false` to keep BoxOffice away from Cortex's agents.

## Spotlight

BoxOffice has no analytics code. To track its outcomes with [Spotlight](https://github.com/Refactor-Circus/Spotlight), map its events in your `config/spotlight.php`, with `RefactorCircus\BoxOffice\Support\Analytics\PaymentProperties` as the properties resolver (public id, payable type, method type, brand, amount in minor units, currency and gateway; never personal data or tokens):

```php
// config/spotlight.php
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodDeletedActionEvent;
use RefactorCircus\BoxOffice\Domains\Method\Events\MethodSavedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\DisputeOpenedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSucceededActionEvent;
use RefactorCircus\BoxOffice\Domains\Payment\Events\RefundSucceededActionEvent;
use RefactorCircus\BoxOffice\Support\Analytics\PaymentProperties;

'events' => [
    PaymentSucceededActionEvent::class => ['as' => 'Payment Succeeded', 'properties' => PaymentProperties::class],
    PaymentFailedActionEvent::class => ['as' => 'Payment Failed', 'properties' => PaymentProperties::class],
    RefundSucceededActionEvent::class => ['as' => 'Refund Succeeded', 'properties' => [PaymentProperties::class, 'refund']],
    DisputeOpenedActionEvent::class => ['as' => 'Dispute Opened', 'properties' => [PaymentProperties::class, 'dispute']],
    MethodSavedActionEvent::class => ['as' => 'Payment Method Saved', 'properties' => [PaymentProperties::class, 'method']],
    MethodDeletedActionEvent::class => ['as' => 'Payment Method Deleted', 'properties' => [PaymentProperties::class, 'method']],
],
```

Outcome events are dispatched from queued webhook processing too, where nobody is signed in: Spotlight tracks an event only when it can name the user.

## Recipes

### A Polycart `order` payable

BoxOffice does not depend on [Polycart](https://github.com/Refactor-Circus/Polycart); a host composes them. Pay for a cart, and turn it into an order once the funds are secured:

```php
namespace App\Payments;

use RefactorCircus\BoxOffice\Domains\Payable\Contracts\Payable;
use RefactorCircus\BoxOffice\Domains\Payable\Data\PayableLine;
use RefactorCircus\BoxOffice\Domains\Payable\Data\PreparedPayable;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentLineModel;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\BoxOffice\Support\Money;
use RefactorCircus\Polycart\Domains\Cart\Actions\ConvertCartAction;
use RefactorCircus\Polycart\Domains\Cart\Data\ConvertCartData;
use RefactorCircus\Polycart\Domains\Cart\Models\CartModel;

final class OrderPayable implements Payable
{
    public static function rules(): array
    {
        return ['cart' => ['required', 'string']];
    }

    public function prepare(Payer $payer, array $input): PreparedPayable
    {
        $cart = CartModel::query()->whereKey($input['cart'])->where('type', 'cart')->firstOrFail();
        abort_unless($payer->model !== null && $cart->owner()->is($payer->model), 404);

        $lines = $cart->lines->map(fn ($line): PayableLine => new PayableLine(
            key: 'cart-line:'.$line->id,
            amount: Money::of($line->unit_price * $line->quantity, 'USD'),
            description: $line->purchasable?->name,
            quantity: $line->quantity,
            meta: ['cart' => $cart->id],
        ))->all();

        $total = array_reduce($lines, fn (Money $sum, PayableLine $line): Money => $sum->add($line->amount), Money::zero('USD'));

        return new PreparedPayable(lines: $lines, total: $total, displayName: 'Order '.$cart->id, claimScope: 'cart');
    }

    public function secured(PaymentModel $payment): void
    {
        $cart = CartModel::query()->findOrFail($payment->lines()->first()?->meta['cart'] ?? null);

        // Retype the paid cart into an order, in place.
        app(ConvertCartAction::class)->execute($cart, new ConvertCartData(to: 'order', copy: false));
    }

    public function reserve(PaymentModel $payment, PreparedPayable $prepared): void {}
    public function captured(PaymentModel $payment): void {}
    public function fail(PaymentModel $payment): void {}
    public function cancel(PaymentModel $payment): void {}
    public function refunded(PaymentModel $payment, RefundModel $refund): void {}
    public function claimConflictMessage(): string { return 'This cart is already being paid for.'; }
    public function present(PaymentLineModel $line): array { return []; }
}
```

Register it as `'payables' => ['order' => App\Payments\OrderPayable::class]`. The cart type `cart` must list `order` in its `convertsTo()`. Claiming each cart line stops a second payment for the same cart while the first is live.

### Signed outbound webhooks through Impex

BoxOffice's outbound side is Laravel events. To notify another system with signed webhooks, forward them through an [Impex](https://github.com/Refactor-Circus/Impex) outbound channel, which signs each request (Standard Webhooks) and records it in Impex's ledger:

```php
// config/impex.php
'channels' => [
    'payments-out' => [
        'direction' => 'outbound',
        'transport' => 'http',
        'options' => ['url' => 'https://partner.example.com/hooks/payments', 'timeout' => 5],
        'credentials' => ['signing_secret' => env('PAYMENTS_WEBHOOK_SECRET')],
    ],
],
```

```php
use Illuminate\Support\Facades\Event;
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentSucceededActionEvent;
use RefactorCircus\Impex\Facades\Impex;

Event::listen(function (PaymentSucceededActionEvent $event): void {
    Impex::send('payments-out', [
        'type' => 'payment.succeeded',
        'payment' => $event->payment->id,
        'merchant_reference' => $event->payment->merchantReference,
        'amount' => $event->payment->amount->toArray(),
    ]);
});
```

Put the listener on the queue (`ShouldQueue`) so a slow partner never holds up BoxOffice's transaction. `Impex::send()` returns a receipt; a failed delivery is a failed receipt, not an exception.

## Failed actions and analytics

Every action that fires an event when it starts and when it finishes also fires one when it fails: `...FailedActionEvent`, named after the starting event. It carries the exception first, then what the starting event carried, and the exception still reaches the caller. Failed events fire at once, not after a commit, since the action's own work was rolled back.

```php
use RefactorCircus\BoxOffice\Domains\Payment\Events\PaymentCreatingFailedActionEvent;

Event::listen(function (PaymentCreatingFailedActionEvent $event): void {
    report_to_ops($event->exception);
});
```

An exception often cannot be serialized, so in a queued listener copy what you need from it first. Listen for every failure in the suite with `RefactorCircus\Keystone\Contracts\ActionFailedEvent`.

With `keen.failures` on, [Keen](https://github.com/Refactor-Circus/Keen) records failed actions in the audit log too, without the message or the input.

With [Spotlight](https://github.com/Refactor-Circus/Spotlight) installed, the events named in `box-office.spotlight.events` are tracked for signed-in users. Set `BOX_OFFICE_SPOTLIGHT_ENABLED=false`, or turn off the `box-office.spotlight` flag, to stop. BoxOffice does not require Spotlight.

## Testing your app

```php
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayResult;
use RefactorCircus\BoxOffice\Facades\BoxOffice;

$fake = BoxOffice::fake();                                   // every gateway name resolves to the fake
$fake->authorizeReturns(GatewayResult::refused('05', 'Do not honour'));

$this->postJson(route('box-office.payments.store'), $body, ['Idempotency-Key' => 'k-1'])->assertStatus(402);

$fake->assertAuthorized(fn ($request, string $key): bool => $request->amount->minor === 1250);

$webhook = BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money());
$this->call('POST', route('box-office.webhooks.receive', 'fake'), server: $webhook->server(), content: $webhook->body());
```

The Fake never leaves the process: authorisations, setups, captures, voids and refunds succeed by default, and `captureReturns()`, `refundReturns()`, `withoutCapability()`, `withMinorUnits()` and friends script it. `BoxOffice::fakeWebhook()` signs notifications the fake verifies.

## Writing a driver

A driver implements `RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway` (`name()`, `scope()`, `capabilities()`, `minorUnits()`, `authorize()`, `confirm()`, `notifications()`) and the capabilities it has: `CreatesSessions`, `SetsUpMethods`, `CapturesPayments`, `CancelsPayments`, `RefundsPayments`, `RetrievesPayments`, `DisablesTokens`, `CreatesCustomers`. Its `NotificationParser` verifies and parses webhooks into neutral `GatewayNotification`s and returns the gateway's acknowledgement. Every call takes an idempotency key to send on; a call that sent nothing returns `GatewayResult::notSent()` (or throws `GatewayUnavailableException`), and a call whose outcome is unclear returns `unknown`, never a guess. Gateway field names stay inside the driver: the rest of BoxOffice speaks the neutral vocabulary.

```php
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;

app(GatewayManager::class)->extend('stripe', fn (array $config, string $name, $app) => new StripeGateway($config, $name));
```

```php
// config/box-office.php
'gateways' => ['stripe' => ['driver' => 'stripe', 'secret' => env('STRIPE_SECRET')]],
```

Then prove it with the **conformance suite**: implement `RefactorCircus\BoxOffice\Domains\Gateway\Testing\ConformanceHarness` (`gateway()`, `arrange()` a scenario with your faked HTTP, a signed `notification()` and a `forgedNotification()`), and run every scenario:

```php
it('conforms', function (string $scenario): void {
    GatewayConformance::run(new StripeHarness, $scenario);
})->with(GatewayConformance::names());
```

Scenarios whose capability the driver lacks are skipped. The Fake and Adyen drivers pass the same suite.

## Not built yet

- Settlement reconciliation and payouts (captures and refunds already keep `settled_at`).
- Dispute evidence submission; drivers beyond Adyen and Fake; subscription scheduling; payment links; marketplace splits.
- In the Atrium module: taking a payment or saving a method (card entry belongs to the gateway's drop-in on your checkout), running a recovery (CLI only) and a standalone disputes screen.

See the [roadmap](docs/agent/product/roadmap.md).

## What is not verified

The suite never calls a real gateway: every Adyen path is exercised only against faked HTTP (`Http::fake()`) with recorded-shape fixtures, and Adyen's published HMAC test vectors. Before relying on it, run a sandbox smoke test of:

- **Sessions** (`/sessions` and the session result webhooks).
- **Disputes**: the dispute webhooks, including `defensePeriodEndsAt` as the evidence due date.
- **Token webhooks**: the recurring token lifecycle body's optional fields (`expiryDate`), and `networkToken.available` in card summaries.
- **Error handling**: the exact behaviour of HTTP 429 and 408 answers.
- **Raw ACH**: the mapping of raw bank entry to Adyen's `bankAccountNumber`, `bankLocationId`, `bankAccountType` and `ownerName`.
- **Concurrency**: the lock order across customer, payment, operation and your payable's rows under real MySQL contention (the suite runs on SQLite, which does not show it).

## Testing

```bash
composer test
```

Runs static analysis, the format check, type coverage and the Pest suite. `composer openapi:generate` regenerates `openapi.json`.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Thank you for considering contributing to BoxOffice! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## License

BoxOffice is open-sourced software licensed under the [MIT license](LICENSE.md).
