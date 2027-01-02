# Release Notes

## [Unreleased](https://github.com/refactor-circus/box-office/commits/main/compare/v0.1.1...HEAD)

### Added

- Keen's audit of BoxOffice is behind the `box-office.keen` feature, on by default: with Pennant the flag decides, without it `box-office.audit.enabled` (`BOX_OFFICE_AUDIT_ENABLED`) does, as before.
- Every feature can be turned on and off with a [Laravel Pennant](https://laravel.com/docs/pennant) flag, `box-office.{feature}`, starting at its config switch. Without Pennant the config switches decide, as before. See "Features" in the README.
- Every action fires a failed event, `...FailedActionEvent`, when it throws. The exception still reaches the caller.
- With Spotlight installed, the events in `box-office.spotlight.events` are tracked for signed-in users, behind the `box-office.spotlight` feature (`BOX_OFFICE_SPOTLIGHT_ENABLED`, on by default).

### Changed

- Requires `refactor-circus/keystone` and `refactor-circus/keen` `^4.1`.
- With Pennant installed, routes are always registered and answer 404 while their flag is off. Rebuild the route cache when upgrading. Without Pennant nothing changes.

## [v0.1.1](https://github.com/refactor-circus/box-office/commits/main/compare/v0.1.0...v0.1.1) - 2026-12-30

Released as v0.1.1, a patch release with no change for consumers.

### Changed

- Development tooling: the agent workflow plugin and its shared standards package are no longer dev dependencies (`require-dev`, the Composer repositories and plugins, CI, `.gitignore` and the agent hooks), and `AGENTS.md` points only at the package's own standards in `docs/agent/`.
- The old agent spec records under `docs/agent/specs/` are removed; git history keeps them.

## [v0.1.0](https://github.com/refactor-circus/box-office/commits/main/compare/main...v0.1.0) - 2026-12-21

Released as v0.1.0, the first release: gateway-agnostic payments for the Refactor Circus suite.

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
- Keen 4 history: Keen's history route (`GET /box-office/history`) and `list-box-office-history-tool` are BoxOffice's own opt-in, under `box-office.keen.history.routes` and `box-office.keen.history.mcp` (strict booleans, both on); a guest never reads the history. Redaction is per model (`redactFor()`).
- Operator reads `GET follow-ups` and `GET recoveries` (`FollowUpResource`, `RecoveryResource`), behind the new `box-office.operations.view` ability.
- `@refactor-circus/box-office-client`, a typed TypeScript client generated from `openapi.json` (`composer client:generate`), stamped with the document's hash.
- The Atrium module (`extra.atrium`, built into `dist/atrium/`): payments with captures, refunds, disputes, timeline, follow-ups and recovery runs; capture, void and refund through Guardian's approval flow; payment methods per payer; the webhook inbox with replay; follow-ups and recovery runs; three dashboard widgets.

### Migrations

Publish with `php artisan vendor:publish --tag=box-office-migrations` (table names from `box-office.tables`):

- `2026_01_01_000001_create_box_office_payer_tables.php`: `customers`.
- `2026_01_01_000002_create_box_office_method_tables.php`: `methods`, `method_setups`, `consents`.
- `2026_01_01_000003_create_box_office_payment_tables.php`: `payments`, `payment_lines`, `claims`, `captures`, `refunds`, `disputes`.
- `2026_01_01_000004_create_box_office_idempotency_tables.php`: `idempotency_keys`.
- `2026_01_01_000005_create_box_office_webhook_tables.php`: `gateway_events`.
- `2026_01_01_000006_create_box_office_follow_up_tables.php`: `follow_ups`, `recoveries`.

### Requires

- `refactor-circus/keystone` `^4.0`, `refactor-circus/keen` `^4.0` and `refactor-circus/guardian` `^4.0` (action approvals, whose `Approvals::run()` uses the approval and commits before BoxOffice's work calls the gateway). Develops against `refactor-circus/roster` `^4.0` and `refactor-circus/impex` `^4.0`.
