# BoxOffice v0.1: gateway-agnostic payments with an Adyen driver

## Goal

Ship `refactor-circus/box-office` (BoxOffice) v0.1.0: a generic Laravel payments package for the Refactor Circus suite. It:

- takes payments through gateway drivers for anything the host registers as payable, in any ISO 4217 currency;
- models payments as intents, with authorisation, capture, void, refund and disputes;
- makes every mutating call idempotent, to the package and to the gateway;
- keeps the host out of PCI card-data scope (gateway-hosted fields, drop-in or sessions only);
- stores payment methods as encrypted gateway tokens, with a stored-credential consent ledger and CIT/MIT flags;
- verifies, stores, de-duplicates and asynchronously processes gateway webhooks;
- runs follow-up side effects with leases and evidence-based recovery;
- serves all of it as a JSON API with an OpenAPI document, MCP tools (writes approval-gated by Guardian) and Keen history.

Converted from the approved draft (revision 2); the changes made for v0.1 are in shape.md "Decisions taken during build". Requirements were gathered from the legacy app's `app/Domains/Payment`; the legacy app is not a compatibility target (shape.md "Revision 2"). Host compatibility is in host-glue.md. Industry references are in shape.md "Industry standards".

## Acceptance criteria

### Package shape

1. The package is `refactor-circus/box-office`, namespace `RefactorCircus\BoxOffice`, provider `BoxOfficeServiceProvider`, facade `BoxOffice` (target `RefactorCircus\BoxOffice\BoxOffice`), base exception `BoxOfficeException`, one config `config/box-office.php` (key `box-office`).
2. `src/Domains/` holds exactly `Gateway`, `Payer`, `Payable`, `Payment`, `Method`, `Webhook`, `FollowUp`, `Idempotency` and `Recovery`, each with only the subdirectories it uses (architecture/domain-modules). `Domains\DomainServiceProvider` registers them in a loop.
3. Among suite packages, `composer.json` `require` lists exactly `refactor-circus/keystone` `^3.0`, `refactor-circus/keen` `^3.0` and `refactor-circus/guardian` `^3.2` (the release that ships the Approval domain; shape.md Q-3). `refactor-circus/roster` and `refactor-circus/impex` are `require-dev` only (Guardian's SCIM classes need Roster when the arch presets load them). `tests/ArchTest.php` asserts:
   - Keen is referenced only from `BoxOfficeServiceProvider` and `Support\Audit\*`; Guardian only from `Support\Approvals\*` and the MCP write tools;
   - nothing references Polycart, Roster, Impex, Spotlight, Atrium or Cortex classes;
   - nothing references `Laravel\Pennant`;
   - no `class_exists()` guard on a suite class.
4. Gateway vocabulary is confined to drivers: only `Domains\Gateway\Drivers\{Adyen,Fake}\*` contain gateway field names (`merchantAccount`, `pspReference`, `storedPaymentMethodId`, `shopperInteraction`, `hmacSignature`, ...). An ArchTest scans the other domains and finds none.

### Money and currency

5. `Support\Money` is an immutable value object of `int $minor` and `Currency $currency`. It has no float constructor, no float accessor, and refuses arithmetic across currencies. `Currency` resolves its exponent from a bundled ISO 4217 table (generated, with its source date in a header comment); `Gateway::minorUnits()` may override the exponent for one gateway. A unit test covers exponents 0, 2 and 3 (JPY, USD, KWD) and the cross-currency refusal.
6. Every amount column is `*_minor` unsigned bigint beside a `currency` char(3) on the same row. Every API amount is `{ "value": int, "currency": "XXX" }`; decimal or float input is rejected. Events carry `Money`, never floats.
7. A payment's currency is chosen by its payable. A capture, refund or webhook amount in another currency is refused (`422 currency_mismatch` for API calls; `mismatch` for webhooks). `box-office.currencies` (default: all) may restrict accepted currencies per gateway.

### Data model

8. Migrations follow models/migrations (date `2026_01_01`, sequence numbers, names from `Support\Tables`), one per feature:
   - `000001_create_payments_payer_tables`: `customers`;
   - `000002_create_payments_method_tables`: `methods`, `method_setups`, `consents`;
   - `000003_create_payments_payment_tables`: `payments`, `payment_lines`, `claims`, `captures`, `refunds`, `disputes`;
   - `000004_create_payments_idempotency_tables`: `idempotency_keys`;
   - `000005_create_payments_webhook_tables`: `gateway_events`;
   - `000006_create_payments_follow_up_tables`: `follow_ups`, `recoveries`.

   Default names are `box_office_{key}`. Columns are in "Data model". `captures` and `refunds` carry a nullable `settled_at` reserved for reconciliation (Q-6); v0.1 never writes it.
9. Each table has a model in its domain (`CustomerModel`, `MethodModel`, `MethodSetupModel`, `ConsentModel`, `PaymentModel`, `PaymentLineModel`, `ClaimModel`, `CaptureModel`, `RefundModel`, `DisputeModel`, `IdempotencyKeyModel`, `GatewayEventModel`, `FollowUpModel`, `RecoveryModel`) that resolves table and connection through `Tables`, has a `@property` docblock, a policy from `box-office.policies`, `DispatchesModelEvents` and a factory.
10. `ConsentModel` and `RecoveryModel` are append-only (update or delete throws `ImmutableRecordException`); `consents` has `created_at` only.
11. Public identifiers are ULID-based `public_id`s with a type prefix (`pay_`, `pm_`, `seti_`, `re_`, `cap_`, `dp_`, `evt_`, `cus_`), never internal ids (models/stored-identifiers). A payment's `merchant_reference` (unique, default its `public_id`, at most 64 characters) is what the gateway sees as its reference and what webhooks are matched on; a payable or an import may set it.
12. **Encryption (shape.md D-9).** These columns use encrypted casts: `methods.token`, `methods.network_transaction_reference`, `methods.billing_address`, `payments.next_action`, `payments.encrypted_context`, `method_setups.next_action`, `method_setups.encrypted_context`, `idempotency_keys.response_body`, `gateway_events.payload`. `methods.token_hash` is `HMAC-SHA256(index key, token)`. `box-office.encryption.key` (optional, `base64:` accepted) and `box-office.encryption.previous_keys` override the app key; reads try current then previous keys. `box-office:encryption:rotate {--chunk=500}` re-encrypts every encrypted column and recomputes blind indexes, idempotently and resumably. Tests: a value written under a previous key is read, rotated, and then read only under the new key.
13. **No card or bank data at rest (D-10).** No column stores a PAN, CVC, full account or routing number, or a gateway response body other than the encrypted webhook payload. A test runs a card payment and a raw-entry bank payment through the Fake driver and asserts that no package table, log record or dispatched event contains the submitted secrets.

### Idempotency

14. `Idempotency\Http\Middleware\RequireIdempotency` wraps every mutating API route (all `POST`, and `DELETE methods/{method}`):
    - a missing `Idempotency-Key` header answers `400 idempotency_key_missing` when `box-office.idempotency.required` (default true); keys are 1–255 visible ASCII characters;
    - the key is scoped by `(actor key, route name, key)`; the fingerprint is `HMAC-SHA256(app key, canonical JSON of [method, route, route parameters, body])`;
    - the first request inserts a locked row (`insertOrIgnore` on the unique scope), runs, and stores status, selected headers and the encrypted body;
    - a repeat with the same fingerprint replays the stored response with `Idempotent-Replayed: true`;
    - a different fingerprint answers `422 idempotency_key_reused`; a repeat while the first is locked answers `409 idempotency_in_progress` with `Retry-After`;
    - a request that fails validation or authorisation before the action runs releases the row, so the client can correct and retry;
    - a lock older than `box-office.idempotency.lock_seconds` (60) is considered abandoned and the next request answers `409` until an operator or the prune job clears it; it is never silently re-executed when the action may have reached the gateway (the payment's own `request_key` guards that, AC 16).
15. `box-office:idempotency:prune` deletes keys older than `box-office.idempotency.retention_hours` (24); it is scheduled hourly.
16. Independently of the key store, every payment, setup, capture and refund the package initiates has a `request_key` unique column (`sha256(actor key : route : idempotency key)`), so an expired idempotency key can never create a second payment: the replayed request finds the record and returns it.
17. Every gateway call passes a gateway idempotency key derived from the record (`{public_id}` for authorisation, `{public_id}:confirm:{sha256(payload)}`, `{capture public_id}`, `{refund public_id}`, `{payment public_id}:cancel`), at most 64 characters. A gateway answer marked transient (Adyen `transient-error: true`, codes 703/704) is retried with the same key with exponential backoff up to `box-office.gateway_retries` (2); anything else ambiguous becomes `unknown`.

### Payments

18. **Statuses (D-6).** `requires_payment_method`, `requires_action`, `processing`, `requires_capture`, `succeeded`, `canceled`, `failed`, `unknown`. Allowed transitions are declared once in `PaymentStatus::canTransitionTo()`; `RecordPaymentResultAction` refuses any other and stores the result on the triggering event as `ignored_out_of_order`. `succeeded`, `canceled` and `failed` are terminal for the authorisation (captures, refunds and disputes still attach to them).
19. **Create.** `CreatePaymentAction` (`POST payments`) with `CreatePaymentData`:
    - `payable_type` and `payable` (validated by the payable's `rules()`), `payment_method` (`{ "stored": "pm_..." }` or `{ "gateway_payload": {...} }` from the gateway's client SDK), `capture_method` (`automatic` | `manual`, the payable may force one), `setup_future_usage` (`none` | `on_session` | `off_session`), `return_url`, `browser_info`, `consent` (notice version and text when saving);
    - resolves the payer (`PayerResolver`) and the gateway customer (`customers`), runs `Payable::prepare()` for lines, total and currency;
    - in one transaction: lock the payer's customer row, insert the payment (`processing`), lines and one claim per line (`insertOrIgnore`; a lost race fails under `payable` with `Payable::claimConflictMessage()`), call `Payable::reserve()`;
    - after commit: call `Gateway::authorize()`; `GatewayUnavailableException` fails the payment with `gateway_unavailable` and releases claims (nothing was sent); any throwable after sending gives `unknown`, reported as `PaymentOutcomeUnknownException` carrying only the public id;
    - hands the result to `RecordPaymentResultAction` and answers `201` with the payment, or `402 payment_declined` with the payment when it failed (D-18).
20. **Stored method use.** A stored method must belong to the payer, match the gateway scope (gateway, merchant account, environment), be unexpired (cards, `CardExpiry`), not be deleted or disabled by a token event, and be re-checked under lock. Failures are field-keyed under `payment_method`.
21. **Initiator.** `initiator` is `customer` on every HTTP route; `merchant` only through `BoxOffice::chargeOffSession(ChargeOffSessionData)` (host code, e.g. a scheduler), which requires a stored method with an agreement of a compatible type and sends the stored network transaction reference. The payment records `initiator`, `stored_credential_usage` (`none`, `first`, `subsequent`) and `agreement` (`card_on_file`, `subscription`, `unscheduled`).
22. **Result recording.** `RecordPaymentResultAction` is the only status writer. It locks the payment and:
    - ignores a result whose gateway reference differs from the stored one (records `reference_mismatch` on the event);
    - `authorised` with `capture_method: automatic` and synchronous capture → `succeeded`; with manual capture → `requires_capture` with `amount_capturable_minor`;
    - `pending` (async methods such as ACH, or an accepted-but-unconfirmed answer) → `processing`;
    - `action_required` → `requires_action`, storing `next_action` (encrypted);
    - `refused` → `failed` with `failure_code` and `failure_message`, releasing claims and calling `Payable::fail()`;
    - `unknown` → `unknown`;
    - the first time the payment is **secured** (it reaches `requires_capture`, or `succeeded` directly): save the method when `setup_future_usage` asked and the token is present and not disabled, record consent, call `Payable::secured()`, create follow-ups (AC 51). A manual-capture order is therefore placed when the funds are held, not when they are captured. Reaching `succeeded` later calls `Payable::captured()`.

    Payable hooks run inside the transaction; finished events (`PaymentSucceeded`, `PaymentFailed`, `PaymentRequiresCapture`, `PaymentRequiresAction`) dispatch after commit, and a throwing listener is reported without undoing the transition.
23. **Confirm (SCA).** `ConfirmPaymentAction` (`POST payments/{payment}/confirm`) moves `requires_action → processing` under lock and calls `Gateway::confirm()` with the client SDK's result (`payload`, allow-listed per driver). The same flow serves method setups (`POST method-setups/{setup}/confirm`).
24. **next_action.** `requires_action` payments expose `next_action: { type: redirect | three_ds_fingerprint | three_ds_challenge | await, client_payload: {...} }`. The package sends `browser_info`, `channel` and `return_url`, and requests no SCA exemption itself.
25. **Return URL.** `return_url` must be https, with a host, without credentials or fragment, and on an allowed host (`box-office.return_urls.allowed_hosts`, default the app URL's host); the package appends `box-office.return_urls.reference_key` (default `payment`) = the payment's `public_id`.
26. **Unknown resolution.** `ResolveUnknownPaymentsAction` (scheduled every 5 minutes) calls `RetrievesBoxOffice::retrieve()` for `unknown` payments older than 2 minutes, when the driver supports it, and feeds results through `RecordPaymentResultAction`. Drivers without lookup (Adyen Checkout) leave them to webhooks and `ReportPaymentIssuesAction`.
27. **Sessions.** `CreatePaymentSessionAction` (`POST payments/sessions`) creates a payment in `requires_payment_method` and returns the driver's client session (Adyen `/sessions` `id` + `sessionData`; Stripe client secret). Outcomes arrive by webhook and go through AC 22. Claims are taken when the session is created and released when it expires (`box-office.sessions.ttl_minutes`, 60).

### Capture, void, refund, disputes

28. **Capture.** `CapturePaymentAction` (`POST payments/{payment}/captures`, amount optional = remaining capturable). Allowed from `requires_capture`. It inserts a `captures` row (`pending`) and calls `CapturesBoxOffice::capture()`. A sync success or the webhook marks it `succeeded`, adds to `amount_captured_minor`, and moves the payment to `succeeded` when nothing more will be captured (`final: true`, or `supportsMultipleCaptures` is false). Over-capture is refused under `amount`. A capture confirmed by webhook that the package did not request (made in the gateway's dashboard or by another system, such as an ERP) is recorded as a new row with `origin: external`, and the same totals and transitions apply.
29. **Void.** `CancelPaymentAction` (`POST payments/{payment}/cancel`, `reason`) from `requires_payment_method`, `requires_action`, `requires_capture` (and `processing` where the driver declares `cancelsProcessing`). Calls `CancelsPayments::cancel()`; the payment is `canceled` on confirmation, claims are released and `Payable::cancel()` runs. Who may cancel is the payment policy plus the bindable `CancelAuthorizer` (default: the payer or `box-office.payments.cancel`).
30. **Refund.** `CreateRefundAction` (`POST payments/{payment}/refunds`, `amount` optional = remaining, `reason` from `duplicate | fraudulent | requested_by_customer | other`, `metadata`). Only on a payment with captured funds; the sum of non-failed refunds never exceeds `amount_captured_minor - amount_refunded_minor`, checked under lock. Statuses `pending → succeeded | failed | canceled`, plus `unknown`. `Payable::refunded()` runs on success. Several refunds per payment are allowed. Refunds confirmed by webhook without a package request are recorded with `origin: external`, as captures are.
31. **Disputes.** `RecordDisputeAction` creates or updates a `disputes` row from gateway events: `reason`, `amount`, `status` (`needs_response`, `under_review`, `won`, `lost`, `accepted`), `evidence_due_by`, gateway reference. It updates `amount_disputed_minor` and dispatches `DisputeOpened`, `DisputeUpdated`, `DisputeClosed`. Evidence submission is out of scope.
32. A driver that lacks a capability (AC 39) makes the matching route answer `422 operation_not_supported`; MCP hides the tool.

### Payment methods

33. **Setup.** `SetupMethodAction` (`POST methods`) creates a `method_setups` row and calls `SetsUpMethods::setup()` (Adyen: zero-amount authorisation with `storePaymentMethod`; Stripe: SetupIntent). Statuses `requires_action → processing → succeeded | failed`. On success with a token, `SaveMethodAction` writes the method (or returns the existing one when the gateway's fingerprint or token hash already matches for that customer) and `RecordConsentAction` appends consent. Answers `201` with the method, or `202` with the pending setup.
34. **Card and bank entry (D-10).** Requests accept only gateway client payloads or a stored id. `card_number`, `number`, `cvc`, `cvv`, `expiry*` keys at any depth are `prohibited`. Raw `account_number`/`routing_number` are accepted only when `box-office.methods.bank_account.raw_entry` is true; then digits are normalised, the routing number passes the ABA checksum (`RoutingNumber` rule) for US accounts, and the values go only into the gateway request.
35. **Stored fields.** A method stores: type (`card`, `bank_account`, or a driver type such as `sepa_debit`), brand, last four, expiry month/year, funding, issuer country, bank name, account type, gateway fingerprint, `network_token` flag, encrypted token and network transaction reference, encrypted billing address, gateway scope, agreement type, `disabled_at`, soft-delete.
36. **Removal.** `DeleteMethodAction` checks the policy and the bindable `MethodRemovalGuard` (default allow), calls `DisablesTokens::disableToken()` when the driver supports it and `box-office.methods.disable_on_delete` (default true), and soft-deletes. A gateway failure leaves the method in place and answers `503 gateway_unavailable`. A deleted or disabled token is never reused or re-saved for that customer.
37. **Consent.** `RecordConsentAction` appends: payer, payment or setup, `agreement` type, `granted`, notice version and text, `ip_address`, `user_agent`, `source` (`checkout`, `method_setup`, `api`), token reference hash, gateway reference.
38. **Token events.** Token lifecycle webhooks (Adyen `recurring.token.created|alreadyExisting|updated|disabled`; Stripe `payment_method.*`) update the method (expiry, network-token flag) or disable it. An event for an unknown token is held as `unmatched` and becomes `requires_reconciliation` after `box-office.tokens.reconciliation_hours` (24).

### Gateway contract and drivers

39. `Gateway` plus capability interfaces (see "Driver contract"). `GatewayManager` (`BoxOffice::gateways()->extend($name, fn)`) resolves `box-office.gateways.{name}.driver`; `box-office.default_gateway` names the default. Shipped: `adyen`, `fake`. A conformance test suite (`Testing\GatewayConformance`) runs the same scenarios against every shipped driver, so a third-party driver can reuse it.
40. **Adyen driver** (Checkout API v71):
    - Base URL: `url` when set; live = `https://{live_url_prefix}-checkout-live.adyenpayments.com/checkout/v71` (prefix must match `^[a-zA-Z0-9-]+$`, else `GatewayUnavailableException`); test = `https://checkout-test.adyen.com/v71`. Live only when the app is in production and the configured environment is `live`.
    - Timeouts 5 s connect / 30 s request; redirects off; `Idempotency-Key` header on every POST; the response body is never logged.
    - Maps `PaymentRequest` to `/payments`: gateway payload as `paymentMethod`, or `storedPaymentMethodId` + `shopperReference`; `amount {value, currency}`; `reference` = merchant reference; `shopperInteraction` (`Ecommerce` | `ContAuth`) and `recurringProcessingModel` (`CardOnFile` | `Subscription` | `UnscheduledCardOnFile`) from AC 21; `storePaymentMethod` for `setup_future_usage`; `additionalData.manualCapture` for manual capture; `browserInfo`, `channel: Web`, `returnUrl`, `billingAddress`, `shopperEmail` only when `box-office.gateways.adyen.send_shopper_email` is on; `networkTxReference` on subsequent MITs; level 2/3 `enhancedSchemeData` from `EnhancedData`, dropped as a whole when a line is not a whole number of minor units.
    - Uses `/payments/details`, `/payments/{psp}/captures`, `/cancels`, `/refunds`, `/sessions`, `DELETE /storedPaymentMethods/{id}`.
    - Result mapping: `Authorised` → `authorised`; `Pending`/`Received` → `pending`; `RedirectShopper`/`IdentifyShopper`/`ChallengeShopper` → `action_required`; `Refused`/`Cancelled`/`Error` (4xx) → `refused`; 5xx, 408, connection error after send, non-transient 409/422 704 → `unknown`; connect failure before send → `not_sent`. Token from `additionalData.recurring.recurringDetailReference` or `tokenization.storedPaymentMethodId`; card summary from an allow-list only.
    - `AdyenRefusalMessages` maps refusal reason codes to shopper-safe messages (lang file, replaceable through the `RefusalMessages` binding); fraud and ambiguous codes fall back to a generic message.
    - Webhooks: Standard notifications verified per item (base64 HMAC-SHA256 over `pspReference:originalReference:merchantAccountCode:merchantReference:value:currency:eventCode:success` with `hex2bin(key)`, `hash_equals`), current and previous key; the `live` flag must match the environment (403); items for another merchant account are acknowledged and dropped; 1–100 items. Token webhooks verified by body HMAC. Acknowledged with `200` and body `[accepted]` (valid for every Adyen webhook configuration). `dedupe_key` = sha256 of `eventCode`, `pspReference`, `originalReference`, `success`, `merchantAccountCode`.
41. **Fake driver.** `BoxOffice::fake()` returns a `FakeGateway` that scripts results per call (including `unknown`, `action_required`, transient errors), records requests, implements every capability, and offers `assertAuthorized()`, `assertCaptured()`, `assertRefunded()`, `assertCancelled()`, `assertTokenDisabled()`, `assertNothingSent()`. `BoxOffice::fakeWebhook()` builds signed notifications for each category.
42. The host supplies, through config: `Payable` per type, `PayerResolver`, `BillingAddressResolver` (default: address from input), `MethodRemovalGuard` (default allow), `CancelAuthorizer`, `FollowUp` handlers. Bindings are scoped (Octane).

### Webhooks

43. `POST {webhooks.prefix}/{gateway}` is unauthenticated, outside the API middleware, and reads the raw body before any string-trimming middleware. It answers `503` when the gateway has no webhook secret, `403` on a bad signature or environment, and otherwise the driver's acknowledgement within the request, before any processing.
44. `RecordGatewayEventsAction` stores each verified notification: `public_id`, `gateway`, `category` (`payment`, `capture`, `cancel`, `refund`, `dispute`, `token`, `other`), `type`, `dedupe_key` (unique per gateway), references, amount and currency, `occurred_at`, encrypted raw `payload`, `status` `pending`. Only newly inserted ids are queued (`ProcessGatewayEventJob`, 5 tries, backoff 10/30/120/300 s). A queue failure is reported and left for the schedule.
45. `ProcessGatewayEventAction` routes by category to the record action (AC 22, 28–31, 38) under the target's lock and sets `processed`, `ignored` (duplicate, out of order), `mismatch` (amount, currency, merchant or environment differ), `unmatched`, `failed` or `unsupported`. It is safe to run twice for the same event.
46. `box-office:webhooks:replay {event} {--force}` re-processes a stored event (only `failed`, `unmatched` or `mismatch`, unless `--force`). `box-office:webhooks:prune` clears `payload` after `box-office.webhooks.retention_days` (90), keeping the row.

### HTTP

47. API routes load from each domain's `routes.php` inside one group: `box-office.routes.prefix` (`box-office`), `box-office.routes.middleware` (`['api', 'auth:api']`), names `box-office.*`; nothing loads when `box-office.routes.enabled` is false. Controllers only `return $request->persist();`. `BoxOffice::routes(prefix, middleware, name)` mounts the group again; a test mounts it twice and both answer.
48. Errors are RFC 9457 problem documents (`application/problem+json`) with `type`, `title`, `status`, `detail`, and `errors` for validation (D-17). Status codes follow D-18.
49. `POST methods` and `POST payments` are rate-limited per actor (`box-office.limits.methods_per_minute` 5 / `per_hour` 20; `payments_per_minute` 10), answering `429` with `Retry-After`.
50. The OpenAPI 3.1 document `openapi.json` covers every API and webhook route, the problem types and the `Idempotency-Key` header; a parity test fails when a route is missing. The TypeScript client is deferred to v0.2 (shape.md).

### Follow-ups

51. A follow-up implements `FollowUp` (`appliesTo`, `deliver`, `timeout`) and is registered in `box-office.follow_ups.handlers`. When a payment is secured (AC 22), one `follow_ups` row per applicable handler is created in `pending` inside the same transaction; `DeliverFollowUpJob` dispatches after commit. The package ships no handlers.
52. `DeliverFollowUpJob`: claim under lock (`pending → sending`, `attempts++`, `attempt_id`, lease `now + max(lease_seconds, timeout + 60)`); at `max_attempts` (3) mark `failed`/`attempts_exhausted`; call `deliver()` outside the transaction; apply `FollowUpOutcome` (`delivered(receipt)`, `uncertain(code)` → `unknown`, `retryable(code)` → `pending`, `failed(code)`, `parked()` → `pending` without counting); a thrown connection error → `unknown`; a late write lands only if `attempt_id` still matches.
53. `ChecksStatus` follow-ups are polled by `CheckFollowUpStatusJob` while `box-office.follow_ups.status.enabled`: states `unknown` or `delivered` with a non-final remote state, `status_attempts < 24`, every 5 minutes; `null` → `not_found` (never authorises a resend); a mismatch → `mismatch`; a permanent 4xx → `failed`; else `unavailable`; a match → `delivered`/`matched`.
54. `ExpireFollowUpLeasesAction` turns expired `sending` rows into `unknown`/`lease_expired`; never retries.
55. `ReportPaymentIssuesAction` reports `PaymentRequiresAttentionException` (public id and issue only) at most once a day per issue: `unknown` payments, `processing` older than `box-office.recovery.report_after_minutes` (15), captures or refunds stuck `pending`/`unknown` beyond the same window, open disputes nearing `evidence_due_by`, and follow-ups that are `unknown`, `failed`, `mismatch` or in conflict. The checkpoint does not touch `updated_at`.

### Recovery and console

56. Commands (console only): `box-office:dispatch-pending` (requeue pending events, resolve unknowns, expire leases, report issues, dispatch follow-ups, expire sessions), `box-office:inspect`, `box-office:webhooks`, `box-office:webhooks:replay`, `box-office:webhooks:prune`, `box-office:idempotency:prune`, `box-office:encryption:rotate`, `box-office:recover`, `box-office:release-claims`. Read-only commands say so on their last line.
57. Scheduling (unless `box-office.schedule.enabled` is false): `dispatch-pending` every 5 minutes `withoutOverlapping()`, prunes hourly/daily.
58. `box-office:recover {kind: payment|follow-up|refund|capture} {reference}`: preview by default; `--apply` needs `--actor`, `--evidence`, `--expected-state` (must match), `--workers-stopped`, exactly one of `--confirmed-absent` / `--confirmed-present`, and `box-office.recovery.quiet_minutes` (15) since the last change. It shows the gateway's view when `RetrievesPayments` exists, never calls a mutating gateway method, writes a `recoveries` row on every run, and applies through the normal record actions.
59. `box-office:release-claims {payment} {--key=*} {--reason=} {--actor=} {--apply}` releases named claims of a terminal payment, all or nothing, with a `recoveries` row.

### MCP

60. `BoxOfficeServer` (Keystone `Server`) at `box-office.mcp.web.route` (`mcp/box-office`) and over stdio when local. Read tools (annotated read-only): `list-payments-tool`, `show-payment-tool`, `list-payment-methods-tool`, `list-payables-tool`, `list-refunds-tool`, `list-disputes-tool`, `list-gateway-events-tool`, `show-payment-history-tool`.
61. Write tools: `create-payment-tool` (stored method only; agents never handle card entry), `capture-payment-tool`, `cancel-payment-tool`, `create-refund-tool`, `delete-payment-method-tool`. Each takes `idempotency_key` (AC 14 semantics), authorises through the same policies and abilities as HTTP, and, while `box-office.guardian.enabled`, runs through Guardian's approval tool concern (`approval_id`, `approval_code`, structured `approval_required` result). Write tools are registered only when `box-office.mcp.writes.enabled` (default true) and the gateway supports the capability. Parity tests (Keystone `Testing\Parity`) compare each tool with its route.

### Guardian approvals

62. With `box-office.guardian.enabled`, the package registers Guardian `ApprovalDefinition`s `box-office.payment.create`, `box-office.payment.capture`, `box-office.payment.cancel`, `box-office.refund.create`, `box-office.method.delete`. Each `summary()` gives amount and currency, the payable's display name, the payer and the method brand and last four; `parameters()` gives the exact request. The gated actions call Guardian's `Approvals` entry point; HTTP answers Guardian's `403 approval_required` problem. Which definitions are enforced, and for whom, is Guardian policy; the package's defaults (README) are: all MCP writes, staff acting on another payer, and refunds at or over `box-office.guardian.refund_threshold.{currency}`.

### Integrations

63. **Keen.** Mutating actions are audited while `box-office.audit.enabled`; encrypted columns, tokens, payloads and addresses are excluded from diffs. `Keen::authorizeHistory('box-office', ...)` grants the whole history with `box-office.audit.view` and a record by its `view` policy.
64. **Abilities.** `BoxOfficeAbilities` (Keystone `Abilities`) defines the table in "Abilities" with descriptions and default grants; Guardian syncs them. `box-office.authorization.enabled` (default on): while on, the API and MCP tools act as the signed-in user and every request asks the policies in `box-office.policies` and the abilities in `box-office.abilities`; while off, Keystone's `Authorizer` passes every check, so the route middleware is the only gate and every caller it lets in may do everything to every payment.
65. **Atrium.** v0.1 ships no Atrium module (deferred to v0.2, shape.md): `composer.json` has no `extra.atrium`, and the README's roadmap says so.
66. **Cortex.** No code; the `box-office.cortex.enabled` banner names the tools.
67. **Spotlight.** No code; the README gives a `spotlight.events` block for `PaymentSucceeded`, `PaymentFailed`, `RefundSucceeded`, `DisputeOpened`, `MethodSaved`, `MethodDeleted` and a properties class `Support\Analytics\PaymentProperties` (public id, payable type, method type, brand, amount, currency, gateway).
68. **Roster.** `box-office.payers` maps aliases to payer models (default the auth user model); a payer may be an organization; the README shows both.
69. **Polycart / Impex.** README recipes only: an `order` payable over Polycart's `ConvertCartAction` (Q-2), and forwarding payment events as signed outbound webhooks through an Impex channel (Q-8).
70. **Events.** Every event carries public ids, payable type, method type, `Money`, status before and after, and gateway; never an email, address, token or payload. `PaymentSucceeded` and `RefundSucceeded` carry `ReceiptData` (D-12).

### Docs and tests

71. `README.md` follows Tarmac's sections, plus "PCI DSS scope" (what the host must do to stay SAQ A: embed only gateway-hosted fields, protect the embedding page's scripts; when it becomes SAQ A-EP), "Idempotency", "Money", "Payment lifecycle" (state diagram), "Writing a driver" (the conformance suite) and "What is not verified" (Adyen paths only exercised against faked HTTP; sessions; disputes). Also `CHANGELOG.md`, the Boost skill `resources/boost/skills/box-office-development/SKILL.md`, `docs/agent/product/roadmap.md` (Atrium module, TypeScript client, then reconciliation and payouts), `docs/agent/standards.index.yml`, `CLAUDE.md`. `DocsTest` asserts the README names every route, tool, ability, command and config section.
72. Feature tests through named routes cover: create/replay/fingerprint conflict/in-progress conflict; claim race (a second payment for a claimed key fails under `payable`); stored-method scope; 3DS round trip; manual capture, partial and multiple captures, over-capture; void; refunds (partial, multiple, over-refund, unknown); disputes from events; unknown resolution by lookup and by webhook; out-of-order and duplicate webhooks; signature, environment and merchant checks; replay and prune; method setup, dedupe by fingerprint, removal with token disable; consent rows; follow-up lease, expiry, exhaustion, status mismatch; recovery guards and claim release; approval-required on HTTP and MCP; multi-currency (JPY and KWD payments end to end).
73. Unit tests: `Money`/`Currency`, `RoutingNumber`, `CardExpiry`, Adyen signature vectors (Adyen's published examples), Adyen URL and environment rules, result mapping, refusal messages, `PaymentStatus` transitions, idempotency fingerprint canonicalisation, the blind index.
74. `tests/ArchTest.php` enforces AC 3, AC 4, the suite preset, `Arch::modelsWithoutPolicies()`, `Arch::literalTableNames()`, `actionEventGaps()`, `writesOutsideTransactions()`. `composer test` (PHPStan level 7 with Larastan, the suite's level; Pint; type coverage 100; Pest) passes.

## Design

### Domains

| Domain | Holds |
| --- | --- |
| `Gateway` | `Contracts\{Gateway, CreatesSessions, SetsUpMethods, CapturesPayments, CancelsPayments, RefundsPayments, RetrievesPayments, DisablesTokens, CreatesCustomers, NotificationParser, RefusalMessages}`, `Services\GatewayManager`, `Data\{PaymentRequest, ConfirmRequest, SetupRequest, GatewayResult, OperationResult, GatewayNotification, GatewaySession, GatewayScope, GatewayCapabilities, NextAction, BrowserInfo, BillingAddress, EnhancedData, StoredCredential}`, `Drivers\Adyen\*`, `Drivers\Fake\*`, `Exceptions\GatewayUnavailableException`, `Testing\GatewayConformance` |
| `Payer` | `CustomerModel`; `Contracts\{PayerResolver, BillingAddressResolver}`; `Data\Payer`; `Services\DefaultPayerResolver`; `EnsureCustomerAction` |
| `Payable` | `Contracts\{Payable, ListsPayables}`, `Services\PayableRegistry`, `Data\{PreparedPayable, PayableLine}` |
| `Payment` | `PaymentModel`, `PaymentLineModel`, `ClaimModel`, `CaptureModel`, `RefundModel`, `DisputeModel`; actions in "Actions"; `Enums\{PaymentStatus, CaptureMethod, Initiator, StoredCredentialUsage, Agreement, RefundStatus, CaptureStatus, DisputeStatus}`; `Contracts\CancelAuthorizer`; `Data\ReceiptData`; HTTP; MCP tools |
| `Method` | `MethodModel`, `MethodSetupModel`, `ConsentModel`; actions; `Contracts\MethodRemovalGuard`; `Enums\{MethodType, SetupStatus}`; `Support\{CardExpiry, RoutingNumber}`; HTTP; MCP tools |
| `Webhook` | `GatewayEventModel`; `RecordGatewayEventsAction`, `ProcessGatewayEventAction`, `ReplayGatewayEventAction`, `PruneGatewayEventsAction`; `Jobs\ProcessGatewayEventJob`; `Enums\{EventCategory, EventStatus}`; HTTP |
| `FollowUp` | `FollowUpModel`; `Contracts\{FollowUp, ChecksStatus}`; `Data\{FollowUpOutcome, RemoteStatus}`; `Jobs\{DeliverFollowUpJob, CheckFollowUpStatusJob}`; `ExpireFollowUpLeasesAction`, `ReportPaymentIssuesAction` |
| `Idempotency` | `IdempotencyKeyModel`; `Http\Middleware\RequireIdempotency`; `ReserveIdempotencyKeyAction`, `CompleteIdempotencyKeyAction`, `ReleaseIdempotencyKeyAction`, `PruneIdempotencyKeysAction`; `Support\Fingerprint` |
| `Recovery` | `RecoveryModel`; `RecoverPaymentAction`, `RecoverFollowUpAction`, `RecoverOperationAction`, `ReleaseClaimsAction`, `RotateEncryptionAction`; console commands |

Top-level `Support\{Money, Currency, Tables, Encryption\BlindIndex, Approvals\*, Audit\*, Analytics\PaymentProperties}`.

### Driver contract

```php
interface Gateway
{
    public function name(): string;
    public function scope(): GatewayScope;                       // gateway, merchant account, environment
    public function capabilities(): GatewayCapabilities;         // multipleCaptures, partialRefunds, cancelsProcessing, networkTokens, ...
    public function minorUnits(Currency $currency): ?int;        // null = ISO 4217
    public function authorize(PaymentRequest $request, string $idempotencyKey): GatewayResult;
    public function confirm(ConfirmRequest $request, string $idempotencyKey): GatewayResult;
    public function notifications(): NotificationParser;
}

interface CreatesSessions   { public function createSession(PaymentRequest $request, string $idempotencyKey): GatewaySession; }
interface SetsUpMethods     { public function setup(SetupRequest $request, string $idempotencyKey): GatewayResult; }
interface CapturesPayments  { public function capture(string $reference, Money $amount, bool $final, string $idempotencyKey): OperationResult; }
interface CancelsPayments   { public function cancel(string $reference, string $idempotencyKey): OperationResult; }
interface RefundsPayments   { public function refund(string $reference, Money $amount, ?string $reason, string $idempotencyKey): OperationResult; }
interface RetrievesPayments { public function retrieve(string $reference, string $merchantReference): ?GatewayResult; }
interface DisablesTokens    { public function disableToken(string $token, string $customerReference): void; }
interface CreatesCustomers  { public function createCustomer(Payer $payer, string $idempotencyKey): string; }   // returns the gateway customer id

interface NotificationParser
{
    /** @return list<GatewayNotification> verified and scope-filtered; throws 403/503 HttpException */
    public function parse(Request $request): array;
    public function acknowledge(): Response;
}
```

Host contracts:

```php
interface Payable
{
    /** Validation rules for this type's `payable` input. */
    public static function rules(): array;
    public function prepare(Payer $payer, array $input): PreparedPayable;   // lines, Money total, claim keys, capture method, method types, enhanced data, display name
    public function reserve(PaymentModel $payment, PreparedPayable $prepared): void;   // in the create transaction
    public function secured(PaymentModel $payment): void;     // once, when funds are first held or taken
    public function captured(PaymentModel $payment): void;    // when the payment reaches succeeded after a manual capture
    public function fail(PaymentModel $payment): void;        // claims already released
    public function cancel(PaymentModel $payment): void;      // claims already released
    public function refunded(PaymentModel $payment, RefundModel $refund): void;
    public function claimConflictMessage(): string;
    public function present(PaymentLineModel $line): array;   // line shape in resources and ReceiptData
}

interface ListsPayables          { public function list(Payer $payer, string $status, int $page): LengthAwarePaginator; }
interface PayerResolver          { public function forRequest(Request $request): Payer; public function forActor(Authenticatable $actor): Payer; }
interface BillingAddressResolver { public function onFile(Payer $payer): ?BillingAddress; }
interface MethodRemovalGuard     { public function allows(Payer $payer, MethodModel $method, Collection $remaining): bool; }
interface CancelAuthorizer       { public function allows(Authenticatable $actor, PaymentModel $payment): bool; }
interface FollowUp               { public function appliesTo(PaymentModel $payment): bool; public function deliver(PaymentModel $payment, FollowUpModel $followUp): FollowUpOutcome; public function timeout(): int; }
interface ChecksStatus           { public function lookup(PaymentModel $payment, FollowUpModel $followUp): ?RemoteStatus; public function matches(PaymentModel $payment, FollowUpModel $followUp, RemoteStatus $status): bool; }
```

All hooks run inside the recording transaction; they must not call the gateway or other remote systems (use a follow-up for that).

`GatewayResult`: `outcome` (`authorised`, `pending`, `action_required`, `refused`, `unknown`, `not_sent`), `reference`, `merchantReference`, `token`, `networkTransactionReference`, `method` (brand, last four, expiry, funding, fingerprint, network-token flag), `nextAction`, `failureCode`, `failureMessage`, `httpStatus`, `transient`. `OperationResult`: `status` (`pending`, `succeeded`, `failed`, `unknown`), `reference`, `failureCode`.

### Driver contract and gateway mapping

The contract was checked against three gateways' documented concepts:

| Package | Adyen (Checkout v71) | Stripe | Braintree |
| --- | --- | --- | --- |
| customer | merchant-chosen `shopperReference` (no call) | Customer `cus_` (`CreatesCustomers`) | Customer (`CreatesCustomers`) |
| `authorize` | `POST /payments` | create + confirm PaymentIntent | `transaction.sale` (`submitForSettlement` false for manual) |
| `confirm` | `POST /payments/details` | confirm / retrieve PaymentIntent after `handleNextAction` | 3DS handled client-side; verify nonce |
| `setup` | zero-amount `/payments` with `storePaymentMethod` | SetupIntent | `paymentMethod.create` with verification |
| `createSession` | `POST /sessions` | Checkout Session / PaymentIntent client secret | client token |
| `capture` (partial, multiple) | `/payments/{psp}/captures` (multiple partial) | `capture` with `amount_to_capture` (multicapture where enabled) | `submitForSettlement(amount)`; partial settlement |
| `cancel` | `/payments/{psp}/cancels` | PaymentIntent cancel | `transaction.void` |
| `refund` | `/payments/{psp}/refunds` | Refund create | `transaction.refund(amount)` |
| `retrieve` | not available in Checkout (webhooks only) | PaymentIntent retrieve | `transaction.find` |
| `disableToken` | `DELETE /storedPaymentMethods/{id}` | PaymentMethod detach | `paymentMethod.delete` |
| webhooks | per-item HMAC, `[accepted]`/2xx | `Stripe-Signature` (timestamp + v1 HMAC over raw body, tolerance) | `bt_signature` + `bt_payload` |
| idempotency | `Idempotency-Key` (64 chars, 7+ days) | `Idempotency-Key` (255 chars, 24 h) | none (package de-dupes by `request_key` and `orderId`) |
| CIT/MIT | `shopperInteraction` + `recurringProcessingModel` + `networkTxReference` | `off_session`, `setup_future_usage`, network transaction id managed by Stripe | `transactionSource` (`recurring`, `unscheduled`, ...) |
| status vocabulary | resultCode + webhook eventCode | PaymentIntent status | transaction status |

Findings folded into the contract: `CreatesCustomers` (Stripe/Braintree need a customer object), `RetrievesPayments` (Stripe/Braintree can resolve `unknown`; Adyen cannot), `final` on capture (Adyen and Stripe multicapture), operation results that may be `pending` (Adyen confirms captures, cancels and refunds only by webhook).

### Data model

Default names `box_office_{key}`. Payer morph is `payer_type` + `payer_id` (string) with aliases from `box-office.payers`. All tables have `created_at`/`updated_at` unless noted.

| Key | Columns | Indexes |
| --- | --- | --- |
| `customers` | `id`, `public_id`, `payer_type`, `payer_id`, `gateway`, `merchant_account`, `environment`, `reference` (gateway customer id or shopper reference) | unique (`payer_type`,`payer_id`,`gateway`,`merchant_account`,`environment`); unique (`gateway`,`merchant_account`,`environment`,`reference`) |
| `methods` | `id`, `public_id`, `customer_id` FK, `payer_type`, `payer_id`, `gateway`, `merchant_account`, `environment`, `type`, `brand`, `last4`, `exp_month`, `exp_year`, `funding`, `issuer_country`, `bank_name`, `account_type`, `fingerprint`, `network_token` bool, `agreement`, `token` (enc), `token_hash`, `network_transaction_reference` (enc), `billing_address` (enc), `label`, `disabled_at`, `deleted_at` | unique `public_id`; unique (`customer_id`,`token_hash`); (`payer_type`,`payer_id`,`type`); `fingerprint` |
| `method_setups` | `id`, `public_id`, `request_key` unique, `customer_id`, `payer_type`, `payer_id`, `gateway`, `merchant_account`, `environment`, `type`, `status`, `reference`, `next_action` (enc), `method_id` nullable FK, `failure_code` | `reference`; `status` |
| `consents` | `id`, `payer_type`, `payer_id`, `payment_id` nullable, `method_setup_id` nullable, `agreement`, `granted`, `notice_version`, `notice_text`, `ip_address` (45), `user_agent`, `source`, `token_hash`, `reference`, `created_at` | payer; `payment_id`; `token_hash` |
| `payments` | `id`, `public_id`, `merchant_reference` unique, `request_key` unique, `payer_type`, `payer_id`, `actor_type`, `actor_id`, `customer_id`, `payable_type`, `claim_scope`, `gateway`, `merchant_account`, `environment`, `method_id` nullable, `method_type`, `capture_method`, `setup_future_usage`, `initiator`, `stored_credential_usage`, `agreement`, `currency`, `amount_minor`, `amount_capturable_minor`, `amount_captured_minor`, `amount_refunded_minor`, `amount_disputed_minor`, `status`, `reference`, `failure_code`, `failure_message`, `next_action` (enc), `encrypted_context` (enc: billing address, browser info, consent notice), `succeeded_at`, `canceled_at`, `failed_at`, `cancellation_reason`, `metadata` json | `status`; `reference`; (`payer_type`,`payer_id`,`created_at`); (`gateway`,`merchant_account`,`environment`) |
| `payment_lines` | `id`, `payment_id` FK cascade, `payable_key` (128), `description`, `quantity`, `amount_minor`, `meta` json | `payment_id`; `payable_key` |
| `claims` | `id`, `payment_id` FK restrict, `payable_type` (64), `claim_scope` (64), `payable_key` (128) | unique (`payable_type`,`claim_scope`,`payable_key`) |
| `captures` | `id`, `public_id`, `request_key` unique nullable, `origin` (`package`, `external`), `payment_id` FK, `amount_minor`, `currency`, `final`, `status`, `reference`, `failure_code`, `actor_type`, `actor_id` | (`payment_id`,`status`); unique (`payment_id`,`reference`) |
| `refunds` | `id`, `public_id`, `request_key` unique nullable, `origin` (`package`, `external`), `payment_id` FK, `amount_minor`, `currency`, `reason`, `status`, `reference`, `failure_code`, `actor_type`, `actor_id`, `metadata` json | (`payment_id`,`status`); unique (`payment_id`,`reference`) |
| `disputes` | `id`, `public_id`, `payment_id` FK, `gateway_reference`, `amount_minor`, `currency`, `reason`, `status`, `evidence_due_by`, `opened_at`, `closed_at` | unique (`payment_id`,`gateway_reference`); `status` |
| `idempotency_keys` | `id`, `scope` (64, sha256 of actor + route), `key` (255), `fingerprint` (64), `locked_at`, `response_status`, `response_headers` json, `response_body` (enc), `resource_type`, `resource_id`, `expires_at` | unique (`scope`,`key`); `expires_at` |
| `gateway_events` | `id`, `public_id`, `gateway`, `merchant_account`, `environment`, `category`, `type` (100), `dedupe_key` (64), `reference`, `original_reference`, `merchant_reference`, `success` nullable, `amount_minor`, `currency`, `occurred_at`, `payload` (enc, nullable after prune), `status`, `error_code`, `attempts`, `processed_at` | unique (`gateway`,`dedupe_key`); (`status`,`id`); `merchant_reference`; (`reference`,`gateway`) |
| `follow_ups` | `id`, `payment_id` FK cascade, `name` (64), `state`, `attempts`, `attempt_id`, `attempted_at`, `lease_expires_at`, `error_code`, `receipt`, `received_at`, `status_attempts`, `status_next_at`, `reconciliation`, `remote_delivery_state`, `remote_processor_state`, `checked_at`, `issue_reported_at` json | unique (`payment_id`,`name`); (`state`,`id`) |
| `recoveries` | `id`, `payment_id` FK, `subject_type`, `subject_id`, `operation`, `actor`, `evidence` text, `previous_state` json, `gateway_view` json nullable, `outcome`, `keys` json nullable, `created_at` | `payment_id` |

### Actions

| Action | Event pair |
| --- | --- |
| `EnsureCustomerAction` | `CustomerEnsuring/Ensured` |
| `CreatePaymentAction` | `PaymentCreating/Created` |
| `CreatePaymentSessionAction` | `PaymentSessionCreating/Created` |
| `ConfirmPaymentAction` | `PaymentConfirming/Confirmed` |
| `RecordPaymentResultAction` | `PaymentResultRecording/Recorded`, then one of `PaymentSucceeded`, `PaymentFailed`, `PaymentRequiresCapture`, `PaymentRequiresAction`, `PaymentCanceled` (finished events of `SucceedPaymentAction`, `FailPaymentAction`, ...) |
| `ResolveUnknownPaymentsAction` | `UnknownPaymentsResolving/Resolved` |
| `CapturePaymentAction`, `RecordCaptureResultAction` | `PaymentCapturing/Captured`, `CaptureResultRecording/Recorded` |
| `CancelPaymentAction` | `PaymentCanceling/Canceled` |
| `CreateRefundAction`, `RecordRefundResultAction` | `RefundCreating/Created`, `RefundSucceeded`/`RefundFailed` |
| `RecordDisputeAction` | `DisputeRecording/Recorded` (+ `DisputeOpened/Updated/Closed`) |
| `SetupMethodAction`, `ConfirmMethodSetupAction`, `RecordMethodSetupResultAction` | `MethodSettingUp/SetUp`, `MethodSetupConfirming/Confirmed`, `MethodSetupResultRecording/Recorded` |
| `SaveMethodAction`, `DeleteMethodAction`, `ApplyTokenEventAction` | `MethodSaving/Saved`, `MethodDeleting/Deleted`, `TokenEventApplying/Applied` |
| `RecordConsentAction` | `ConsentRecording/Recorded` |
| `RecordGatewayEventsAction`, `ProcessGatewayEventAction`, `ReplayGatewayEventAction`, `PruneGatewayEventsAction` | matching pairs |
| `ReserveIdempotencyKeyAction`, `CompleteIdempotencyKeyAction`, `ReleaseIdempotencyKeyAction`, `PruneIdempotencyKeysAction` | matching pairs |
| `ExpireFollowUpLeasesAction`, `ReportPaymentIssuesAction` | matching pairs |
| `RecoverPaymentAction`, `RecoverFollowUpAction`, `RecoverOperationAction`, `ReleaseClaimsAction`, `RotateEncryptionAction` | matching pairs |
| Read: `ShowPaymentAction`, `ListPaymentsAction`, `ListPaymentEventsAction`, `ListMethodsAction`, `ListPayablesAction`, `ShowMethodSetupAction`, `ListRefundsAction`, `ListDisputesAction`, `ListGatewayEventsAction` | none |

Lock order everywhere: customer row, then payment, then capture/refund row, then the payable's own rows. `RecordPaymentResultAction` nests as a savepoint inside the webhook job's or recovery's transaction.

### Routes

Under `box-office.routes.prefix`, named `box-office.*`. All `POST`s and the `DELETE` require `Idempotency-Key`.

| Method | Path | Name | Ability / policy |
| --- | --- | --- | --- |
| GET | `payables/{type}` | `payables.index` | `box-office.box-office.create` |
| GET | `payments` | `box-office.index` | `viewAny` |
| POST | `payments` | `box-office.store` | `create` (+ approval when gated) |
| POST | `payments/sessions` | `box-office.sessions.store` | `create` |
| GET | `payments/{payment}` | `box-office.show` | `view` |
| POST | `payments/{payment}/confirm` | `box-office.confirm` | `update` |
| POST | `payments/{payment}/captures` | `box-office.captures.store` | `capture` |
| POST | `payments/{payment}/cancel` | `box-office.cancel` | `cancel` |
| GET | `payments/{payment}/refunds` | `box-office.refunds.index` | `view` |
| POST | `payments/{payment}/refunds` | `box-office.refunds.store` | `refund` |
| GET | `payments/{payment}/events` | `box-office.events.index` | `view` |
| GET | `disputes` | `disputes.index` | `box-office.disputes.view` |
| GET | `methods` | `methods.index` | `viewAny` |
| POST | `methods` | `methods.store` (throttled) | `create` |
| DELETE | `methods/{method}` | `methods.destroy` | `delete` |
| GET | `method-setups/{setup}` | `method-setups.show` | `view` |
| POST | `method-setups/{setup}/confirm` | `method-setups.confirm` | `update` |
| GET | `gateway-events` | `gateway-events.index` | `box-office.events.view` |
| POST | `gateway-events/{event}/replay` | `gateway-events.replay` | `box-office.events.replay` |
| GET | `history` | Keen | `box-office.audit.view` |

Webhooks under `box-office.webhooks.prefix` (`box-office/webhooks`), middleware `box-office.webhooks.middleware` (none beyond `api` throttling), switch `box-office.webhooks.enabled`: `POST {gateway}` (`webhooks.receive`). The driver's parser handles payment and token notifications on one route; the Adyen driver also accepts `POST {gateway}/tokens` because Adyen configures token webhooks separately.

Route model binding is by `public_id`.

### Abilities

| Ability | Lets you | Default grant |
| --- | --- | --- |
| `box-office.box-office.create` | Pay payables, list them | member |
| `box-office.box-office.view` | See your own payments | member |
| `box-office.box-office.view-any` | See everyone's payments | admin |
| `box-office.box-office.capture` | Capture authorised payments | admin |
| `box-office.box-office.cancel` | Void payments (own payer may void own uncaptured payment without it) | admin |
| `box-office.box-office.refund` | Create refunds | admin |
| `box-office.disputes.view` | See disputes | admin |
| `box-office.methods.manage` | List, save, delete your own methods | member |
| `box-office.methods.manage-any` | Manage other payers' methods | admin |
| `box-office.events.view` | Read the webhook inbox | admin |
| `box-office.events.replay` | Replay a webhook event | admin |
| `box-office.audit.view` | Read the whole payments history | admin |

### Config

Sections of `config/box-office.php`, in order, each with a banner:

- `default_gateway`; `gateways.adyen` (`driver`, `api_key`, `merchant_account`, `environment`, `live_url_prefix`, `url`, `client_key`, `webhook_hmac_key`, `webhook_previous_hmac_key`, `token_webhook_hmac_key`, `token_webhook_previous_hmac_key`, `send_shopper_email`, `timeout.connect`, `timeout.request`); `gateways.fake`;
- `gateway_retries`;
- `currencies`;
- `methods` (`card.enabled`, `card.server_side_encrypted_fields` false, `bank_account.enabled`, `bank_account.raw_entry` false, `disable_on_delete` true, `countries`);
- `payables`, `payers`, `resolvers` (`payer`, `billing_address`, `method_removal`, `cancel_authorizer`);
- `customers.reference` (`ulid` | a resolver class; the default reference is an opaque `cus_` ULID, never PII);
- `return_urls` (`allowed_hosts`, `reference_key`);
- `sessions.ttl_minutes`;
- `idempotency` (`required`, `retention_hours`, `lock_seconds`);
- `encryption` (`key`, `previous_keys`, `index_key`);
- `limits` (`per_page`, `selection_max`, `methods_per_minute`, `methods_per_hour`, `payments_per_minute`);
- `tokens.reconciliation_hours`;
- `webhooks` (`enabled`, `prefix`, `middleware`, `retention_days`);
- `follow_ups` (`handlers`, `max_attempts`, `lease_seconds`, `status.*`);
- `recovery` (`quiet_minutes`, `report_after_minutes`);
- `schedule.enabled`; `queue` (`connection`, `queue`);
- `routes`; `mcp.web`; `mcp.local`; `mcp.writes.enabled`;
- `guardian` (`enabled`, `refund_threshold`);
- `authorization`; `abilities`; `policies`; `tables`; `database.connection`; `audit.enabled`; `cortex.enabled`.

Env names are `BOX_OFFICE_*` (`BOX_OFFICE_ADYEN_API_KEY`, `BOX_OFFICE_ADYEN_MERCHANT_ACCOUNT`, ...). Defaults are safe: webhooks refuse with 503 without a secret, raw bank entry and server-posted card fields are off, follow-up status polling is off.

## Out of scope

Settlement reconciliation and payouts (roadmap). Dispute evidence submission. Drivers beyond Adyen and Fake. Subscription scheduling. Payment links, marketplace splits. A Polycart or Impex dependency. Everything in host-glue.md.

## Risks

- **Adyen driver tested against faked HTTP only.** The conformance suite and Adyen's published HMAC test vectors are the baseline; a sandbox smoke test is listed under "What is not verified".
- **Lock order** across customer, payment, operation and the payable's own rows needs a concurrency test on a real MySQL connection; SQLite does not show it. Deferred (shape.md).
- **Guardian dependency** (Q-3): the Approval domain is built but not merged or tagged; `composer.json` requires `^3.2` and resolves only through the local install until Guardian releases it.
- **Async operations.** Captures, cancels and refunds on Adyen confirm only by webhook; a lost webhook leaves an operation `pending` until reported (AC 55) or recovered.
- **SAQ A depends on the host.** The package can keep card data off the server but cannot protect the host's checkout page scripts; the README says so plainly.

## Implementation conventions (binding for every task group)

- **Package key** `box-office`: `Package::make('box-office', __NAMESPACE__)->label('BoxOffice')->server(BoxOfficeServer::class)->authorization()`. Route names `box-office.*`, abilities `box-office.*`, commands `box-office:*`, translations `box-office::`.
- **Tables** through `Support\Tables` (`CONFIG = 'box-office.tables'`); writes in `Tables::db()->transaction()`; never the `DB` facade.
- **Actions** extend `Keystone\Actions\Action`, are `final`, implement `protected handle()` that dispatches the starting event, calls private `perform()`, dispatches the finished event. Starting events implement `ActionStartingEvent`, finished `ActionFinishedEvent`. Read actions have no events.
- **Gateway calls happen outside transactions**; their results are recorded in a new transaction. `Approvals::run()` is never called inside a transaction.
- **Data** extend `Keystone\Data\Data` (`final readonly`, static `rules()`); HTTP requests build with `fromValidated()`.
- **Requests** extend the package's `Http\Requests\Request`; controllers only `return $request->persist();`.
- **Resources** extend `Keystone\Http\Resources\JsonResource`, expose `public_id` as `id`, money as `{value, currency}` (`Support\Money::toArray()`).
- **Errors**: RFC 9457 problem documents (`application/problem+json`, `type` `urn:box-office:problem:{type}`) for `BoxOfficeException` subclasses that carry a problem type, and for `ValidationException` on `box-office.*` routes (`validation_error`, with `errors`).
- **Tests**: Feature tests by route name with `Passport::actingAs()`; the Fake gateway is the default gateway in tests; Adyen only through `Http::fake()` with recorded-shape fixtures in `tests/Fixtures/Adyen/`; `Http::preventStrayRequests()` in `TestCase`, so nothing reaches a real gateway.
