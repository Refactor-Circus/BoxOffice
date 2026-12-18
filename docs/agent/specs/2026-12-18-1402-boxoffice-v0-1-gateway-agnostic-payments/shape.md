# BoxOffice v0.1 — Shaping Notes

Converted from the approved draft spec, revision 2 (`<host-app>/docs/agent/product/parity/new-packages/payments/`, working name `refactor-circus/payments`). The draft is the requirements baseline; this spec applies the name BoxOffice (Q-1) and records what was decided during the build. `host-glue.md` is not package work and is not converted.

## Scope

This is a new package, `refactor-circus/box-office` (BoxOffice; Q-1 decided below). It is a generic, reusable Laravel payments package for the Refactor Circus suite. It takes payments through gateway drivers for anything the host registers as payable, and it follows published industry practice for payments: PCI DSS scope minimisation, integer minor-unit money, idempotent APIs, an intent-style state machine, signed and de-duplicated webhooks, SCA/3DS2 and stored-credential flags.

The legacy app's `app/Domains/Payment` (171 files) is a **source of requirements, not a contract**. Where the legacy app's behaviour is weaker than current practice, the package does the better thing and the improvement is noted below. Everything that exists only so the host stays compatible with the legacy app (wire shapes, the `{prefix}{userId}` shopper reference, the Core HMAC bridge, D365 semantics, the legacy app status names, data import) is host glue (host-glue.md).

What the legacy app does today, and what the package makes of it:

| Requirement found in the legacy app | The legacy app home | Package concept | Improvement over the legacy app |
| --- | --- | --- | --- |
| Pay selected items once, with replay of a repeated submission | `SubmitInvoicePaymentAction`, `invoice_payment_claims`, carts type 6 | `CreatePaymentAction` + app-registered payables + `claims` | Generic idempotency layer on every mutating route, not just submit (D-5) |
| Card checkout with pre-auth and later capture, 3DS | `SubmitCardCheckoutAction`, `CompleteCardAuthenticationAction` | `capture_method: manual`, `requires_action` + `next_action`, `ConfirmPaymentAction` | Capture, partial capture and void become package operations instead of "the ERP's job" (D-7) |
| Outcomes that may be unknown and must never be retried blindly | `GatewayPaymentResult::unknown` | `unknown` status + `RetrievesPayments` lookup + operator recovery | Automatic resolution through the gateway where it can be queried (D-6) |
| Stored cards and bank accounts | `StoreCardAction`, `StoreBankAccountAction`, `payment_gateway_customers` | `Method` domain, `SetupMethodAction` | Tokens encrypted at rest with a keyed blind index; network-transaction reference kept for MIT (D-9, D-11) |
| Tokenisation consent | `payment_tokenization_consents` | append-only `consents` with stored-credential agreement | IP and user agent actually recorded; agreement type (`card_on_file`, `subscription`, `unscheduled`) recorded (D-11) |
| Gateway webhooks | `ReceiveAdyenWebhookRequest`, `adyen_webhook_events`, `adyen_token_events` | one `gateway_events` inbox, raw payload stored encrypted | Replay tooling, retention, one inbox for payment, token and dispute events (D-8) |
| Captures, refunds, chargebacks | stored as `requires_reconciliation`, handled outside | `captures`, `refunds`, `disputes` tables and actions | First-class (D-7) |
| Side effects after payment (receipt, ERP push) | `PushInvoicePaymentToHubJob`, `SendInvoicePaymentReceiptJob`, `meta.billing` keys | `FollowUp` domain | Receipt is an event the host renders; the package sends no copy of its own (D-12) |
| Operator recovery with evidence | `box-office:recover`, `RecoverPaymentAction` | `Recovery` domain | Unchanged in spirit; the audit is an append-only table |
| USD only | `currency === 'USD'` checks | ISO 4217 currency on every amount | Multi-currency from day one (D-4) |
| Card data posted to the merchant API as encrypted fields; bank numbers posted raw | `StoreCardAction`, `StoreBankAccountAction` | gateway-hosted fields, drop-in or sessions only; raw bank entry off by default | Smaller PCI and privacy scope (D-10) |

## In scope

- Domains `Gateway`, `Payer`, `Payable`, `Payment`, `Method`, `Webhook`, `FollowUp`, `Idempotency` and `Recovery` (spec.md "Design").
- A driver contract checked against Adyen, Stripe and Braintree concepts (spec.md "Driver contract and gateway mapping"). Shipped drivers: **Adyen** (Checkout API v71) and **Fake**.
- An intent-style payment state machine with authorisation, capture (full and partial), void, refund (full, partial, multiple) and disputes.
- An idempotency layer for every mutating HTTP and MCP call, and gateway idempotency keys on every gateway call.
- Webhook intake: signature verification, raw storage, de-duplication, async processing, replay, retention.
- SCA/3DS2 continuation and stored-credential (CIT/MIT) flags; network tokens where the gateway reports them.
- Encryption at rest for tokens and sensitive columns, with key rotation.
- JSON API with RFC 9457 errors, OpenAPI document, TypeScript client, MCP server (reads, and approval-gated writes), Atrium module, Keen audit, abilities.
- Console commands, the schedule, the follow-up runner, recovery.

## Out of scope (v1)

- Settlement reconciliation and payout reporting (Adyen settlement detail reports, Stripe balance transactions). It is a later phase on the roadmap; the data model leaves room for it (Q-6).
- Dispute defence (submitting evidence). v1 records disputes, updates the payment and tells the host; defending them stays in the gateway's dashboard.
- Drivers other than Adyen and Fake. The contract is validated against Stripe and Braintree on paper only.
- Subscriptions and billing schedules. The package records the stored-credential agreement and can charge a stored method merchant-initiated; scheduling is the host's.
- Payment links, payouts to third parties, marketplace splits.
- Anything host-specific: D365, the ERP hub, `billing/*` wire shapes, the Core bridge, the legacy app data import (host-glue.md).

## Decisions

- **D-1 Requires Keystone, Keen and Guardian.** Per architecture/dependencies, a package that integrates with a sibling `require`s it and switches the integration with `{package}.{integration}.enabled`. There are no `class_exists()` guards and no Keystone null contracts.
  - Keen: audit and `Keen::authorizeHistory('box-office', ...)` (`box-office.audit.enabled`).
  - Guardian: action approvals for sensitive operations (D-14, `box-office.guardian.enabled`). Abilities are still defined in Keystone's `Abilities` and synced by Guardian.
  - No PHP dependency is needed for Atrium (JS module discovered through `extra.atrium`), Cortex (reads Keystone's registry), Spotlight (the host names event classes) or Roster (payer models named in config).
  - No Pennant. Every surface has a config switch.
- **D-2 Payables are app-registered types, not a morph to a package model.** The host may pay things that are not local rows (an ERP invoice, a quote, a cart). A `Payable` contract prices and validates the selection, names its claim keys, and reacts inside the transaction when a payment is reserved, secured (funds held or taken), captured, failed, cancelled or refunded. Claims are stored by `(payable_type, claim_scope, payable_key)`.
- **D-3 Gateways are configured, not stored.** `box-office.gateways.{name}` names a driver and its credentials. Many gateways may be configured at once (for example two Adyen merchant accounts, or Adyen plus Stripe); every row records `gateway`, `merchant_account` and `environment`, and a stored method is usable only in the scope it was created in.
- **D-4 Money is integer minor units plus ISO 4217 currency, everywhere.** Every amount column is `*_minor` unsigned bigint beside a `currency` char(3); every API amount is `{ "value": int, "currency": "EUR" }`. No floats or decimals in storage, in the API or in events. The exponent comes from a bundled ISO 4217 table, which a driver may override for a currency where its gateway differs. Payments are multi-currency from day one; a payable decides its currency, a webhook amount or currency that differs from the payment is a `mismatch`. The legacy app's USD-only rule and decimal `open_balance` inputs become host glue.
- **D-5 Idempotency on every mutating call.** Stripe's semantics and the IETF `Idempotency-Key` draft:
  - every mutating route (`POST`, and `DELETE` of a method) requires an `Idempotency-Key` header (1–255 characters; 400 when missing, configurable);
  - the key is scoped to the authenticated actor and the route; the request fingerprint is an HMAC of the canonical method, route and body;
  - the first request stores the response status and body (encrypted) once execution has begun; a retry with the same key and fingerprint replays it with `Idempotent-Replayed: true`;
  - same key, different fingerprint: 422; same key while the first is still running: 409 with `Retry-After`;
  - validation failures before execution are not stored, so the client may correct and retry;
  - keys are kept for `box-office.idempotency.retention_hours` (24) and pruned; the payment itself keeps its `request_key` for life, so a payment is never created twice even after the key expires.
  - Every gateway call carries a gateway idempotency key derived from the payment or operation id (Adyen: `Idempotency-Key` header, 64 characters, kept by Adyen for at least 7 days).
  - MCP write tools take an `idempotency_key` argument with the same semantics.
- **D-6 An intent-style state machine.** Statuses follow Stripe's PaymentIntent, which most gateways can be mapped onto:
  - `requires_payment_method` → `requires_action` → `processing` → `requires_capture` → `succeeded`, or `canceled`, or `failed`.
  - The package adds **`unknown`**: the gateway's outcome is not known (timeout after sending, 5xx, a transient error). An unknown payment is never re-sent. It is resolved by a webhook, by `RetrievesPayments` where the driver supports a status lookup, or by an operator. This keeps the legacy app's strongest safety rule.
  - A failed payment is terminal and releases its claims; a retry is a new payment with a new key. (Stripe returns a failed intent to `requires_payment_method`; the package does not, so every attempt has its own audit row and claim lifecycle.)
  - Amounts tracked on the payment: `amount_minor`, `amount_capturable_minor`, `amount_captured_minor`, `amount_refunded_minor`, `amount_disputed_minor`.
  - One transition action (`RecordPaymentResultAction`) is shared by the synchronous answer, 3DS continuation, webhooks, status lookups and recovery. It is monotonic: it never moves a terminal payment, and an out-of-order event that would go backwards is stored and ignored.
- **D-7 Capture, void, refund and disputes are first-class.** They are separate records (`captures`, `refunds`, `disputes`), each with its own status, amount, gateway reference and idempotency key, because gateways (Adyen) confirm them asynchronously by webhook.
  - Capture: full or partial; several partial captures when the driver declares `supportsMultipleCaptures`; the remainder is released when the payment is closed.
  - Void (cancel): only before capture; the authorisation is released.
  - Refund: full or partial, several per payment, never more than captured minus refunded.
  - Disputes: created and updated from gateway events (Adyen `NOTIFICATION_OF_CHARGEBACK`, `CHARGEBACK`, `CHARGEBACK_REVERSED`, `SECOND_CHARGEBACK`, `PREARBITRATION_*`); statuses `needs_response`, `under_review`, `won`, `lost`, `accepted`. ACH returns arrive as disputes or failed refunds, as the driver maps them.
  - Captures and refunds made outside the package (gateway dashboard, an ERP) arrive by webhook and are recorded with `origin: external`, so the payment's totals stay true. The legacy app parked these as `requires_reconciliation`.
  - A driver that cannot perform an operation does not implement its capability interface; the action answers 422 `operation_not_supported`.
- **D-8 Webhooks are the package's own, verified, stored raw, de-duplicated and processed asynchronously.**
  - The driver's `NotificationParser` verifies signatures with `hash_equals` (constant time), against the current and previous secret (rotation). Adyen signs each item over eight fields with HMAC-SHA256; Stripe signs the raw body with a timestamp, so the parser receives the raw body before any middleware changes it.
  - After verification, each event is stored with its raw payload (encrypted) and a driver-supplied `dedupe_key`; only its id is queued. The reply is sent before any business logic (Adyen asks for a reply within 10 seconds).
  - Handlers are idempotent; a redelivered event with the same `dedupe_key` is not processed twice. Adyen documents duplicates as sharing `eventCode` and `pspReference` and asks that the latest be used.
  - Payment, token, capture, refund and dispute events share one inbox (`gateway_events`) with a `category`.
  - `box-office:webhooks:replay` re-runs a stored event; raw payloads are pruned after `box-office.webhooks.retention_days` (90).
  - Impex inbound channels are not used: they validate one body-level signature and answer `202`, which does not fit Adyen's per-item signatures. The package's outbound side is Laravel events (D-12); a host that wants signed outbound webhooks forwards them through Impex.
- **D-9 Encryption at rest.** Gateway tokens, the network transaction reference, gateway action payloads, raw webhook payloads, stored idempotent responses and billing addresses are encrypted columns (Laravel `encrypted` casts). Tokens also get a blind index `token_hash = HMAC-SHA256(index key, token)` for lookups. `box-office.encryption.key` may set a dedicated key, with `previous_keys` for rotation; `box-office:encryption:rotate` re-encrypts rows in batches. Card brand, last four digits and expiry are stored in clear, because PCI DSS does not treat a truncated PAN (last four) as cardholder data to be protected, and they are needed for display and expiry checks. The legacy app encrypted last four and left tokens in clear; this reverses both (answers rev. 1 Q-3).
- **D-10 PCI DSS scope minimisation: the package never sees a PAN.**
  - Card details are collected only by gateway-hosted fields, drop-in or hosted sessions (Adyen Drop-in, Components or Sessions; Stripe Elements or Checkout). The server receives only gateway payment-method payloads or tokens. Requests reject `card_number`, `cvv`, `cvc`, `number` and `expiry` keys at any depth (`prohibited`).
  - The host's page then stays eligible for SAQ A (hosted page or iframe) under PCI DSS v4.0.1, provided the host protects the page that embeds the fields against script attacks (SAQ A eligibility criterion). A driver mode that posts client-side-encrypted card fields through the merchant server (Adyen's `encrypted*` fields with the API-only flow) is allowed but documented as SAQ A-EP scope, off by default (`box-office.methods.card.server_side_encrypted_fields`).
  - Bank accounts use the gateway's component (Adyen `encryptedBankAccountNumber`/`encryptedBankLocationId`) by default. Raw account and routing numbers are accepted only when `box-office.methods.bank_account.raw_entry` is on (secret turns it on for parity), and then only passed through to the gateway: never stored, logged or put in events.
  - Sensitive authentication data is never stored. Logs and exceptions carry only ids.
- **D-11 SCA/3DS2 and stored credentials.**
  - A payment that needs authentication answers `requires_action` with a gateway-neutral `next_action` (`redirect`, `three_ds_fingerprint`, `three_ds_challenge`, `await`) carrying the driver's client payload. The client SDK completes it and posts the result to `confirm`.
  - The package sends browser info, channel and return URL; it does not request exemptions itself. Exemption and 3DS rules stay with the gateway's risk engine.
  - Each payment records `initiator` (`customer` = CIT, `merchant` = MIT) and `stored_credential_usage` (`none`, `first`, `subsequent`) and the agreement type (`card_on_file`, `subscription`, `unscheduled`). The Adyen driver maps them to `shopperInteraction` (`Ecommerce`, `ContAuth`) and `recurringProcessingModel` (`CardOnFile`, `Subscription`, `UnscheduledCardOnFile`).
  - The network transaction reference from the first payment is stored (encrypted) on the method and sent on later MITs.
  - When the gateway reports that a stored method is a network token, the method records it; the package never handles network tokens directly.
- **D-12 Events out; the host renders.** Every action dispatches its starting and finished action events; the finished ones (`PaymentSucceeded`, `PaymentFailed`, `PaymentCaptured`, `PaymentRefunded`, `DisputeOpened`, `MethodSaved`, ...) are the host's integration points. Receipts are events: `PaymentSucceededActionEvent` and `RefundSucceededActionEvent` carry a `ReceiptData` (amounts, lines as presented by the payable, method brand and last four, gateway reference). The package ships no receipt copy; the host renders and sends it, or registers a follow-up.
- **D-13 Follow-ups are a generic side-effect runner.** A follow-up is a named side effect, such as an ERP push, a receipt or a fulfilment call, that runs once a payment is secured (funds held or taken). Rows in `follow_ups`, one per (payment, name), with the legacy app's proven state machine: `pending → sending → delivered | unknown | failed`, a lease, `max_attempts`, an uncertain outcome that is never retried blindly, an optional remote status lookup (`ChecksStatus`) and a daily issue report. It is an outbox: rows are written in the payment's transaction and dispatched after commit.
- **D-14 Guardian approvals gate sensitive operations.** Guardian's Approval domain (transaction authorization bound to an RFC 8785 hash of what the holder sees) gates, by default:
  - every MCP write tool (`create-payment-tool` charging a stored method, capture, cancel, refund, `delete-payment-method-tool`);
  - refunds, voids and method removal over HTTP when staff act on another payer;
  - any refund at or over `box-office.guardian.refund_threshold.{currency}` (minor units; unset means every refund).

  The package registers one `ApprovalDefinition` per gated action (`box-office.payment.create`, `box-office.payment.capture`, `box-office.payment.cancel`, `box-office.refund.create`, `box-office.method.delete`); its `summary()` shows amount, currency, payee/payable and method brand and last four (PSD2 dynamic linking). HTTP answers Guardian's `403` `approval_required` problem; MCP tools use Guardian's tool concern (`approval_id`, `approval_code`). Which actions are gated is the host's policy (Guardian approval policies); the package only offers the definitions. Off with `box-office.guardian.enabled`.
- **D-15 Recovery stays operator-only and evidence-gated.** Preview by default; `--apply` needs actor, evidence, `--workers-stopped`, the expected state and a quiet period; the audit is an append-only `recoveries` table; no recovery path calls a gateway that mutates. A recovery may call `RetrievesPayments` to show the gateway's view.
- **D-16 Mount points are configurable.** The API group registers once from `box-office.routes`; `BoxOffice::routes(prefix:, middleware:, name:)` mounts it again behind other middleware. Compatibility mounts (`billing/*`, the Core HMAC bridge) are the host app's.
- **D-17 Errors are RFC 9457 problem details**, consistent with Guardian's approvals: types `validation_error`, `idempotency_key_reused`, `idempotency_in_progress`, `idempotency_key_missing`, `payment_declined`, `operation_not_supported`, `gateway_unavailable`, `approval_required`. Field-keyed `ValidationException`s still back domain guards (actions/domain-guards) and render inside the problem document.
- **D-18 HTTP status codes follow resource semantics, not the legacy app's.** Creating a payment answers `201` with the payment in whatever status it reached (`succeeded`, `requires_action`, `processing`, `unknown`), and `402` with `payment_declined` plus the payment when the gateway refused. A replay answers the stored status. The legacy app's `200/202/422` mapping is host glue.

## Decisions taken during build (pending owner review)

The draft left these open. They were delegated to the build and are recorded here as **decided during build, pending owner review**.

- **Q-1 Name: BoxOffice.** `refactor-circus/box-office`, namespace `RefactorCircus\BoxOffice`, facade `BoxOffice`, provider `BoxOfficeServiceProvider`, base exception `BoxOfficeException`, config `config/box-office.php` (key `box-office`), tables `box_office_*`, routes and abilities `box-office.*`, commands `box-office:*`, env `BOX_OFFICE_*`, MCP `mcp/box-office`. Resource paths stay `payments/...`, `methods/...`.
- **Q-2 No Polycart bridge in v1.** README recipe only (an `order` payable over Polycart's `ConvertCartAction`); no Polycart requirement.
- **Q-3 MCP write tools ship in v0.1, gated by Guardian approvals.** Guardian's action approvals exist on job branch `ring-master/2026-12-18-1224-action-approvals` (not merged). BoxOffice requires `refactor-circus/guardian` `^3.2` (the release expected to ship approvals); the local install links that worktree (`bin/composer-local.php` `$pending`). The committed `composer.json` cannot resolve until Guardian tags the release.
- **Q-4 No Atrium recovery preview.** Recovery stays CLI-only.
- **Q-5 Idempotency keys in a database table** (`idempotency_keys`): durable, auditable, survives cache flushes.
- **Q-6 No settlement or payout reporting in v1.** Schema room only where trivial: `captures.settled_at` and `refunds.settled_at` (nullable, unused in v0.1) so a reconciliation phase need not migrate the busiest tables.
- **Q-7 Bundled ISO 4217 table, no brick/money.** `Support\Currency` reads a generated table (source and date in its header); `Money` is integer minor units only.
- **Q-8 Outbound webhooks through Impex.** README recipe only; no outbound webhook code in the package.
- **PCI scope SAQ A by default.** Only gateway-hosted fields, drop-in or sessions; card-number-like keys are prohibited at any depth. Server-posted client-side-encrypted card fields (Adyen `encrypted*`) are opt-in (`box-office.methods.card.server_side_encrypted_fields`, off) and documented as SAQ A-EP. Raw bank entry is opt-in (off).
- **Adyen driver uses Laravel's HTTP client**, no Adyen SDK (the draft does not ask for one). Tests use `Http::fake()` with recorded-shape fixtures; no real gateway is ever called.

### Scope cut from the draft for v0.1 (decided during build, pending owner review)

- **Atrium module (draft AC 65)**: deferred to v0.2. It is a JS-only build (Vue, pnpm) with no PHP dependency; v0.1 ships the JSON API it would call.
- **TypeScript client (draft AC 50, second half)**: deferred to v0.2. v0.1 ships the OpenAPI 3.1 document and its route-parity test; the generated client follows it.
- **MySQL lock-order concurrency test (draft AC 72, Risks)**: deferred; v0.1 proves the claim race through the unique index on SQLite. Lock order is fixed in code (customer, payment, operation, payable) and documented.
- **PHPStan level**: the suite runs level 7 (every sibling's `phpstan.neon.dist`); the draft's "max" is not adopted.

## Revision 2 (2026-12-18)

Reason: the product owner asked that the new packages be agnostic and follow industry best practice, with the legacy app a source of requirements rather than a contract ("Don't worry about full parity with the legacy app, improve where you can").

What changed and why:

- **The legacy app demoted to requirements.** "Ported from", "byte-identical" and "the legacy app's limits kept" rules are gone from the package. The capability table above records what the legacy app needed and what the package does better.
- **Host compatibility moved to host-glue.md:** the `billing/*` wire shapes and the legacy app status names, the `{prefix}{userId}` shopper reference, the Core HMAC bridge and legacy void, D365 invoice semantics, the legacy app's messages and status codes, the dedicated last-four key, raw bank entry, USD, and the import of the legacy app rows.
- **Multi-currency** money in minor units on every amount (D-4); the legacy app was USD-only.
- **Idempotency everywhere** with Stripe/IETF semantics (D-5); the legacy app had it on submit only.
- **State machine** realigned to PaymentIntent statuses plus `unknown`, with authorisation and capture separated (D-6). The legacy app's `authorised`/`completed`/`accepted` vocabulary is gone.
- **Capture, void, refund and disputes are first-class** (D-7). The legacy app left them to the ERP and the provider.
- **Webhooks**: raw payloads stored, one inbox for all event categories, replay and retention, de-duplication by the gateway's natural key (D-8). The token webhook table is merged into the inbox.
- **Encryption** reversed: tokens encrypted with a blind index, last four in clear; key rotation command (D-9).
- **PCI scope**: hosted fields only by default; raw bank numbers and server-posted encrypted card fields are opt-in (D-10).
- **SCA and stored credentials**: neutral `next_action`, CIT/MIT and agreement types, network transaction reference, network-token flag (D-11).
- **Driver contract** checked against Adyen, Stripe and Braintree; `RetrievesPayments` added so `unknown` can resolve itself where the gateway allows (spec.md).
- **Receipts are events** the host renders; the built-in receipt mail is gone (D-12).
- **Guardian approvals** gate agent and staff writes; MCP gains write tools (D-14). The package now requires Guardian.
- **RFC 9457 errors and resource-style status codes** (D-17, D-18).
- **Dropped decisions:** rev. 1 D-12 (Pennant) is folded into D-1; rev. 1 D-4's merged legacy-app vocabulary and D-10's legacy-app quiet-period wording are replaced.

## Industry standards

- **PCI DSS v4.0.1** (PCI SSC, June 2024): Req. 3.3.1 (no sensitive authentication data after authorisation), 3.4.1 (PAN masked when displayed, at most BIN and last four), 3.5.1 (PAN unreadable wherever stored), 6.4.3 and 11.6.1 (payment page scripts). **SAQ A v4.0.1** and the PCI SSC FAQ on the new SAQ A eligibility criterion: e-commerce merchants that fully outsource card capture to an iframe or hosted page stay in SAQ A if their page is protected against script attacks. https://www.pcisecuritystandards.org/document_library/ ; https://blog.pcisecuritystandards.org/faq-clarifies-new-saq-a-eligibility-criteria-for-e-commerce-merchants ; Adyen's summary: https://docs.adyen.com/development-resources/pci-dss-compliance-guide/saq-a-eligibility
- **ISO 4217** currency codes and minor units (exponent per currency, e.g. JPY 0, USD 2, KWD 3).
- **Idempotency:** Stripe API "Idempotent requests" (saved status and body, 24-hour retention, parameter comparison, validation failures not saved) https://docs.stripe.com/api/idempotent_requests ; IETF draft-ietf-httpapi-idempotency-key-header (422 on reuse with a different payload, 409 while in progress, 400 when missing) https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/ ; Adyen API idempotency (`Idempotency-Key`, 64 characters, 7–14 days, `transient-error` header, codes 703/704) https://docs.adyen.com/development-resources/api-idempotency
- **Payment lifecycle:** Stripe "How Payment Intents and Setup Intents work" (`requires_payment_method`, `requires_confirmation`, `requires_action`, `processing`, `requires_capture`, `succeeded`, `canceled`) https://docs.stripe.com/payments/paymentintents/lifecycle
- **Webhooks:** Adyen "Handle webhook events" (acknowledge with 2xx before business logic, 10-second timeout, duplicates share `eventCode` + `pspReference`, use the latest) https://docs.adyen.com/development-resources/webhooks/handle-webhook-events ; Adyen HMAC verification https://docs.adyen.com/development-resources/webhooks/secure-webhooks/verify-hmac-signatures ; Standard Webhooks spec (signed `id.timestamp.body`, timestamp tolerance, constant-time comparison, multiple signatures for rotation, `webhook-id` as idempotency key) https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
- **SCA:** PSD2 RTS, Commission Delegated Regulation (EU) 2018/389 (SCA, dynamic linking, exemptions); EMVCo EMV 3-D Secure 2 protocol.
- **Stored credentials:** Visa and Mastercard stored-credential frameworks (CIT vs MIT, initial vs subsequent, network transaction id); Adyen "How can I choose the Recurring Processing Model?" https://help.adyen.com/knowledge/ecommerce-integrations/tokenization/how-to-choose-recurring-processing-model
- **Errors:** RFC 9457 Problem Details for HTTP APIs.
- **Transaction authorization:** see Guardian's action-approvals shape (OWASP Transaction Authorization, NIST SP 800-63B-4, PSD2 dynamic linking).

## Context

- **Visuals:** none. Atrium screens follow Tarmac's module layout.
- **References:** references.md.
- **Product alignment:** parity README §3 "Candidates for new generic packages: Payments", and checklist §7. Downstream consumers: the host app, UCP agent checkout, Polycart checkouts.

## Standards applied

From `refactor-circus/standards` (`../Standards/standards`); detail in standards.md.

- architecture/domain-modules, architecture/naming, architecture/service-providers
- architecture/configuration, architecture/container-bindings, architecture/dependencies, architecture/public-api
- actions/actions-events, actions/domain-guards
- data/data-objects, data/value-objects
- errors/exceptions
- http/routes, http/request-persist, http/resources, http/authorization
- models/models, models/migrations, models/lifecycle-events, models/stored-identifiers
- testing/test-layers, testing/arch-tests


