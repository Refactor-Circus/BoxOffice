# Release Notes

## [Unreleased](https://github.com/refactor-circus/box-office/compare/v0.1.0...main)

### Changed

- Requires Keen 4. Keen's history route (`GET /box-office/history`) and `list-box-office-history-tool` are now BoxOffice's own opt-in, under `box-office.keen.history.routes` and `box-office.keen.history.mcp` (strict booleans, both on); a guest never reads the history. Redaction is per model (`redactFor()`).

### Added

- Operator reads `GET follow-ups` and `GET recoveries` (`FollowUpResource`, `RecoveryResource`), behind the new `box-office.operations.view` ability.
- `@refactor-circus/box-office-client`, a typed TypeScript client generated from `openapi.json` (`composer client:generate`), stamped with the document's hash.
- The Atrium module (`extra.atrium`, built into `dist/atrium/`): payments with captures, refunds, disputes, timeline, follow-ups and recovery runs; capture, void and refund through Guardian's approval flow; payment methods per payer; the webhook inbox with replay; follow-ups and recovery runs; three dashboard widgets.

### Fixed

- `openapi.json` types JSON object bodies (`gateway_payload`, 3-D Secure `payload`, `payable`) as objects, and lists the approval problem's `approval` fields.


## [v0.1.0](https://github.com/refactor-circus/box-office/releases/tag/v0.1.0) - Unreleased

Initial pre-release: gateway-agnostic payments for the Refactor Circus suite.

### Added

- Payments as intents for any registered payable, in any ISO 4217 currency (amounts as `{value, currency}` in minor units, `Money` and `Currency` with a bundled ISO 4217 table), through one state machine: authorise, 3-D Secure confirm, payment sessions, capture (partial and multiple), void, refund (partial and multiple) and disputes from webhooks.
- Gateway drivers behind `GatewayManager` (`BoxOffice::gateways()->extend()`): Adyen Checkout (v71) and a scripted Fake (`BoxOffice::fake()`, `BoxOffice::fakeWebhook()`), and the driver conformance suite (`GatewayConformance`).
- `Idempotency-Key` on every POST and DELETE (replay, `idempotency_key_reused`, `idempotency_in_progress`), and an idempotency key on every gateway call.
- Stored payment methods as encrypted gateway tokens with a blind index, method setups with 3-D Secure, fingerprint dedupe, removal with token disable, token lifecycle webhooks, the stored-credential consent ledger and CIT/MIT flags (`BoxOffice::chargeOffSession()`).
- Card data refused at any depth (SAQ A by default); opt-in server-side encrypted card fields (`methods.card.server_side_encrypted_fields`) and raw bank entry (`methods.bank_account.raw_entry`).
- Verified, de-duplicated, queued gateway webhooks (`box-office.webhooks.receive`, `box-office.webhooks.tokens`), the gateway event inbox and replay.
- Follow-ups delivered under a lease with `ChecksStatus` polling, payment issue reports (`PaymentRequiresAttentionException`), evidence-based recovery and claim release.
- Console commands `box-office:dispatch-pending`, `box-office:inspect`, `box-office:webhooks`, `box-office:webhooks:replay`, `box-office:webhooks:prune`, `box-office:idempotency:prune`, `box-office:encryption:rotate`, `box-office:recover`, `box-office:release-claims`, and their schedule.
- The JSON API (`box-office.*` routes, RFC 9457 problem documents) described by `openapi.json` (`composer openapi:generate`), the MCP server `BoxOfficeServer` with eight read and five write tools, Guardian action approvals (`box-office.payment.create`, `box-office.payment.capture`, `box-office.payment.cancel`, `box-office.refund.create`, `box-office.method.delete`), Keen audit history and twelve `box-office.*` abilities.
- `Support\Analytics\PaymentProperties` for hosts that track BoxOffice's events with Spotlight.

### Migrations

Publish with `php artisan vendor:publish --tag=box-office-migrations` (table names from `box-office.tables`):

- `2026_01_01_000001_create_box_office_payer_tables.php`: `customers`.
- `2026_01_01_000002_create_box_office_method_tables.php`: `methods`, `method_setups`, `consents`.
- `2026_01_01_000003_create_box_office_payment_tables.php`: `payments`, `payment_lines`, `claims`, `captures`, `refunds`, `disputes`.
- `2026_01_01_000004_create_box_office_idempotency_tables.php`: `idempotency_keys`.
- `2026_01_01_000005_create_box_office_webhook_tables.php`: `gateway_events`.
- `2026_01_01_000006_create_box_office_follow_up_tables.php`: `follow_ups`, `recoveries`.

### Requires

- `refactor-circus/keystone` `^3.0.1`, `refactor-circus/keen` `^3.0` and `refactor-circus/guardian` `^3.2` (the action approvals release, not tagged yet).
