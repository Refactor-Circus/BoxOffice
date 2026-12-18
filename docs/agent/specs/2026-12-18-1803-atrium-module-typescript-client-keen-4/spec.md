# Atrium module, TypeScript client, Keen 4

## Goal

Give BoxOffice's operators an admin surface in Atrium (payments, methods, webhook inbox, follow-ups, recovery runs, dashboard widgets) built on a generated TypeScript client, and move BoxOffice onto Keen 4's opt-in history. Decisions are in shape.md (B-1 … B-11), decided during the build and pending owner review.

## Acceptance criteria

### Keen 4

1. `composer.json` requires `refactor-circus/keen` `^4.0`. `config/box-office.php` has a `keen` section with a banner: `history.routes` and `history.mcp`, each `filter_var(env('BOX_OFFICE_KEEN_HISTORY_ROUTES'|'BOX_OFFICE_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN)`.
2. `GET /box-office/history` (`box-office.history.index`) is declared by `Keen::historyRoutes('box-office')` inside BoxOffice's route group (also when `BoxOffice::routes()` re-mounts the API), only while `box-office.keen.history.routes` is the boolean `true`; a guest gets 401.
3. `BoxOfficeServer::createContext()` offers `list-box-office-history-tool` (`Keen::historyTools()`), once however often the context is built, only while `box-office.keen.history.mcp` is the boolean `true` and BoxOffice audits.
4. No `redact()` call remains: every BoxOffice model (`BoxOfficeAudit::MODELS`, all 14) redacts `BoxOfficeAudit::REDACTED` through `redactFor()`; a token, payload or address still never reaches the log. Keen is still referenced only from the provider and `Support\Audit`.

### Operator read API

5. `GET follow-ups` (`box-office.follow-ups.index`) lists follow-ups newest first, paged, filtered by `payment` (public id), `state`, `name` and `needs_attention` (`unknown` or `failed`), as `FollowUpResource` (`payment`, `name`, `state`, `attempts`, `attempted_at`, `lease_expires_at`, `error_code`, `receipt`, `received_at`, `reconciliation`, `remote_delivery_state`, `remote_processor_state`, `checked_at`, `status_next_at`, `created_at`, `updated_at`).
6. `GET recoveries` (`box-office.recoveries.index`) lists recovery runs newest first, paged, filtered by `payment` and `outcome`, as `RecoveryResource` (`payment`, `subject_type`, `subject_id`, `operation`, `actor`, `evidence`, `outcome`, `previous_state`, `gateway_view`, `keys`, `created_at`).
7. Both need the new ability `box-office.operations.view` (`view_operations`, "See follow-ups and recovery runs across payments.", default admin) while authorization is on; a caller without it gets 403. Both are MCP parity exceptions. README's permissions table and HTTP table name them.

### OpenAPI document and v0.1 gaps

8. `openapi.json` gains the two operations and the `FollowUpResource` and `RecoveryResource` components (from their `schema()`), and still matches a fresh `workbench:openapi` export.
9. Request bodies type JSON objects as objects: `payment_method.gateway_payload`, `methods` `gateway_payload`, both 3-D Secure `payload`s and `payable` are `type: object` (no `array` of strings); `ApprovalProblem.approval` lists its properties. `OpenApiTest` asserts each.
10. The v0.1 spec's AC 12, 29 and 64 no longer carry pre-rename wording (`box-office.next_action`, `CancelsBoxOffice`, `box-office.box-office.cancel`, "Tarmac's") and name what the code has.

### TypeScript client

11. `client/` is `@refactor-circus/box-office-client` 0.1.0: ESM, `openapi-fetch` its only dependency, `openapi-typescript` 7.13.0 and `typescript` 5.9.3 pinned exactly, `generate` and `typecheck` scripts; it commits `src/schema.d.ts`, `src/index.ts`, `dist/index.js`, `dist/index.d.ts`, `package-lock.json` and `openapi.sha256`.
12. `src/index.ts` exports `createBoxOfficeClient(options: BoxOfficeClientOptions)` (openapi-fetch's `createClient<paths>`, `baseUrl` required), the `BoxOfficeClient`, `BoxOfficeClientOptions` and `BoxOfficeSchemas` types, and re-exports `paths`, `components`, `operations`.
13. `client/openapi.sha256` is the SHA-256 of `openapi.json` (LF), written by `bin/client-stamp.php` last in `composer client:generate` (export, `npm --prefix client ci`, `npm --prefix client run generate`, stamp); `OpenApiTest` fails when the stamp is stale or `src/schema.d.ts` misses a documented path. `/client` ships; `client/node_modules` is ignored.

### Atrium module

14. `composer.json` `extra.atrium` declares key `box-office`, script `dist/atrium/atrium.js`, style `dist/atrium/atrium.css`, integration `dist/atrium/integration.json`; all committed and non-empty; `dist/atrium/integration.json` equals `atrium/src/integration.json`.
15. The manifest passes the SDK's checks and declares key `box-office`, version 1, feature `box-office.atrium`, a *Payments* nav group (*Payments*, *Payment methods*, *Webhook inbox*, *Follow-ups*, *Recovery runs*), the six screens of B-7 and widgets `box-office.awaiting-capture`, `box-office.webhook-failures`, `box-office.follow-ups-attention`.
16. `atrium/src/atrium.ts` maps each screen key to its route, registers the three widgets and nothing else, and opens with the "Not ported" list (B-8).
17. **Payments** (`box-office.payments`): `GET payments` with reference, status (badge text), amount, payable type and created date, each linking to its payment; status and payable-type filters sent as `status`, `payable_type`; paging; empty state; 403 shows the no-access notice, other failures an error with retry.
18. **Payment** (`box-office.payment`): `GET payments/{payment}` with amounts (captured, refunded, disputed, capturable), method (brand, last four), lines, captures, refunds and disputes; a timeline from `GET payments/{payment}/events`; follow-ups and recovery runs for the payment (`GET follow-ups?payment=`, `GET recoveries?payment=`), each hidden on 403.
19. Capture (amount, default the capturable amount) while `requires_capture`, void (reason, after confirmation) while voidable, and refund (amount, reason) while something is captured: each posts with an `Idempotency-Key`, shows 422 errors on their fields and reloads on success.
20. **Approvals:** a write answered `403 urn:guardian:problem:approval_required` opens a dialog showing the approval's title, summary, where the code went and expiry, with a labelled code field; submitting resends the same body and key with `approval_id` and `approval_code`; "Send a new code" sends `approval_id` and `resend: true`; `approval_invalid`, `approval_expired`, `approval_rate_limited` and `approval_unavailable` show their detail in an alert.
21. **Payment methods** (`box-office.methods`): the caller's methods from `GET methods` (brand, last four, expiry, type, status); a labelled payer type and id form lists another payer's (`payer_type`, `payer_id`; 403 shows no-access); Remove (after confirmation) sends `DELETE methods/{method}` with an `Idempotency-Key` through the approval flow.
22. **Webhook inbox** (`box-office.gateway-events`): `GET gateway-events` with status, category, gateway, event and received time, filtered by `status`, `category`, `gateway`, paged; Replay posts `gateway-events/{event}/replay` with an `Idempotency-Key` and shows the resulting status.
23. **Follow-ups** (`box-office.follow-ups`) and **Recovery runs** (`box-office.recoveries`): read-only lists with their filters (state, name, needs attention; outcome), each row linking to its payment.
24. **Widgets:** *Awaiting capture* (`GET payments?status=requires_capture&per_page=5`), *Webhook failures* (`GET gateway-events?status=failed&per_page=5`), *Follow-ups needing attention* (`GET follow-ups?needs_attention=1&per_page=5`) each show `meta.total` and up to five links; 403 shows the no-access card, other failures the error card.
25. **Accessibility (WCAG 2.2 AA):** every form control has a visible label; required fields are marked in text; icon-only buttons have accessible names; statuses are badge text, never colour alone; results and errors use `role="status"`/`role="alert"`; no page or component renders a raw `<button>`, `<input>`, `<select>`, `<textarea>`, `<table>`, `<details>` or `<a href>`. Tests assert these.
26. Every `t()` key exists in `atrium/src/locales/box-office.en.json`.
27. `pnpm typecheck`, `pnpm test` and `pnpm build` pass in `atrium/`; `dist/atrium/build.json` records key `box-office`, shared API `2.0` and its input hash; `AtriumModuleTest` recomputes the hash and checks `extra.atrium`, the SDK pin, `/atrium` export-ignored and `/dist` shipped.

### Transactions, CI, docs, gate

28. With the approval gate off, every gateway call BoxOffice makes for capture, void, refund, payment creation and method removal runs at transaction level 0 (a test pins it). The gated path's dependency on Guardian running approved work outside its transaction is recorded in Risks.
29. `.github/workflows/tests.yml` has a `client` job (`composer client:generate`, `npm --prefix client run typecheck`, `git diff --exit-code -- openapi.json client`) and a `ui` job in `atrium/` (`pnpm install --frozen-lockfile`, `pnpm typecheck`, `pnpm test`, `pnpm build`, `git diff --exit-code -- ../dist/atrium`); a test asserts both.
30. README has "TypeScript client" and "Atrium module" sections and documents the Keen 4 flags; CHANGELOG Unreleased names Keen 4, the operator reads, the client and the module; `ComposerTest` expects `extra.atrium`.
31. `composer test` (Pint, PHPStan, type coverage 100%, Pest) and `vendor/bin/ringside check` pass.

## Design

### PHP

- Keen 4: `config/box-office.php` `keen`; `BoxOfficeServiceProvider::KEY`; `BoxOfficeAudit::historyRoutes()`/`historyTools()`/`MODELS`; provider `loadApiRoutesFrom()`; `BoxOffice::routes()`; `BoxOfficeServer::createContext()`.
- FollowUp domain: `Actions/ListFollowUpsAction`, `Data/ListFollowUpsData`, `Http/Controllers/FollowUpController`, `Http/Requests/IndexFollowUpsRequest`, `Resources/FollowUpResource`, `routes.php` (the domain gets one; its provider loads it).
- Recovery domain: same set for `recoveries`; Recovery gets a `RecoveryServiceProvider` for its routes (registered in `DomainServiceProvider`).
- `BoxOfficeAbilities::VIEW_OPERATIONS`; `config/box-office.php` `abilities.view_operations`.
- `workbench/app/OpenApi/BoxOfficeOpenApi.php`: new resources and success bodies; object typing fixes; `ApprovalProblem.approval` properties.
- `bin/client-stamp.php`, `composer.json` `client:generate`, `extra.atrium`.

### Client — `client/` as Callsheet's, renamed.

### Atrium module — `atrium/` as Callsheet's: `src/integration.json`, `src/atrium.ts`, `src/routes.ts`, `src/env.d.ts`, `src/atrium.css`, `src/locales/box-office.en.json`, `src/components/` (`boxOffice.ts` helpers: money formatting, status badges, idempotency keys, the approval flow; `BoxOfficeApprovalDialog.vue`; panels; widgets), `src/pages/` (one per screen), `test/`.

### Departures from the standards

- None expected. The two list actions are reads (no event pair, like `ListGatewayEventsAction`).

## Out of scope

- Changes in Guardian, Keen, Keystone, Roster or Atrium (local patched copies only link them).
- Card entry, recovery runs, a disputes screen and a search source in the module (B-8).
- Publishing the client.

## Risks and open questions

- **Guardian dependency (B-10):** gated writes run inside Guardian 3.2's approval transaction until Guardian's `ConsumeApprovalAction` fix (and its Keen 4 adoption) merges; BoxOffice then needs only a lock bump and dropping the local override. If a gated gateway call throws after the gateway was reached, BoxOffice rows roll back while the gateway side stands.
- **CI resolution:** `keen ^4.0` and `guardian ^3.2` are not tagged yet, and Guardian/Roster/Impex still require `keen ^3`; CI resolves only once those release.
- The Atrium SDK is pinned to a git commit; installs need GitHub or the pnpm store.
