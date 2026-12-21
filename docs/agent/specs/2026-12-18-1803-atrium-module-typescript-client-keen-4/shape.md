# Atrium module, TypeScript client, Keen 4 — Shaping Notes

Shaped on 2026-12-18 as the follow-up to BoxOffice v0.1 (`2026-12-18-1402-boxoffice-v0-1-gateway-agnostic-payments`, merged into this job branch), which deferred the Atrium module (draft AC 65) and the generated TypeScript client (draft AC 50, second half) to v0.2. The owner asked for no backwards compatibility: Keen 4 is adopted outright.

## Scope

1. **Operator read API.** v0.1 has no HTTP read of follow-ups or recovery runs. Add `GET follow-ups` and `GET recoveries` (staff, new ability `box-office.operations.view`) so the module can show them; both filter by payment.
2. **Atrium module** (key `box-office`, `atrium/`, committed `dist/atrium/`): payments list and detail (lines, captures, refunds, disputes, timeline, follow-ups, recovery runs; capture, void and refund), payment methods per payer (removal), the webhook inbox with replay, follow-ups and recovery runs read views, and three dashboard widgets. Writes go through Guardian's approval flow. WCAG 2.2 AA.
3. **TypeScript client** `@refactor-circus/box-office-client` in `client/`, generated from `openapi.json`, stamped, with staleness checks in `OpenApiTest`; CI `client` and `ui` jobs.
4. **Keen 4.** `box-office.keen.history.routes` / `.mcp` (strict booleans, default true); `Keen::historyRoutes()` inside BoxOffice's route group; `Keen::historyTools()` in `BoxOfficeServer::createContext()`; `redact()` replaced by `redactFor()` per BoxOffice model.
5. **v0.1 gaps.** Type `gateway_payload`, the 3-D Secure `payload`, `payable` and the approval problem's `approval` in `openapi.json`; fix the stale pre-rename wording in v0.1 spec AC 12, 29 and 64.

## Decisions taken during the build (pending owner review)

The owner was not available; each choice follows the suite's existing packages (Callsheet surfaces, Guardian) and is recorded for review.

| # | Question | Decision |
|---|---|---|
| B-1 | Keen 4 config key | `box-office.keen.history.routes` and `box-office.keen.history.mcp` (Keen reads `{key}.keen.history.*` from the package's config, key `box-office`), `filter_var(env(...), FILTER_VALIDATE_BOOLEAN)`, both true: the API and MCP server are signed-in surfaces. |
| B-2 | Where the history route is declared | Through `BoxOfficeAudit::historyRoutes()` (Keen stays confined to the provider and `Support\Audit`), loaded with Keystone's `loadApiRoutesFrom()` so it sits in BoxOffice's group, prefix, middleware and `box-office.` names; `BoxOffice::routes()` re-mounts it too. |
| B-3 | Redaction under Keen 4 | `redactFor()` for each of BoxOffice's 14 models with the same field list v0.1 redacted globally; no `redactEverywhere()` (BoxOffice owns no name that is secret in other packages' records). |
| B-4 | Follow-ups and recoveries over HTTP | Staff-only operator reads: `GET follow-ups` (`payment`, `state`, `name`, `needs_attention`) and `GET recoveries` (`payment`, `outcome`), behind a new ability `box-office.operations.view` (default: admin). Not offered over MCP (parity exceptions): recovery stays an operator tool (v0.1 Q-4) and follow-ups are its input. |
| B-5 | Widgets' data | No stats action: each widget reads one existing list with `per_page=5` and shows `meta.total` — payments awaiting capture (`status=requires_capture`), failed webhook events (`status=failed`), follow-ups needing an operator (`needs_attention=1`: `unknown` or `failed`). |
| B-6 | Approvals in the UI | Capture, void, refund and method removal send an `Idempotency-Key`. A `403 urn:guardian:problem:approval_required` opens an approval dialog (title, summary, where the code went, expiry) with a labelled code field; submitting resends the same body and key plus `approval_id` and `approval_code`; "Send a new code" sends `approval_id` and `resend`; `approval_invalid`, `approval_expired`, `approval_rate_limited` and `approval_unavailable` show as alerts. Webhook replay is not gated (v0.1 D-14) but is idempotent. |
| B-7 | Screens | `box-office.payments` `/box-office/payments`, `box-office.payment` `/box-office/payments/:payment`, `box-office.methods` `/box-office/methods`, `box-office.gateway-events` `/box-office/gateway-events`, `box-office.follow-ups` `/box-office/follow-ups`, `box-office.recoveries` `/box-office/recoveries`. Route names follow Nuxt's file rule (`box-office-payments-payment`). Nav group *Payments*. Feature flag `box-office.atrium`. No search source, settings panel or extension. |
| B-8 | Not ported | Taking a payment or saving a method in the admin (card entry belongs to the gateway's drop-in on the host's checkout, SAQ A), running a recovery (CLI only, v0.1 Q-4), a standalone disputes screen (disputes show on the payment). Listed at the top of `atrium/src/atrium.ts`. |
| B-9 | Client and module tooling | Callsheet's: `openapi-typescript` 7.13.0, `typescript` 5.9.3 exact, `openapi-fetch` ^0.17.0 only runtime dependency, ESM, `tsc` into committed `dist/`; `bin/client-stamp.php`; Atrium SDK pinned to `github:refactor-circus/atrium#71c347dd…&path:ui/sdk` (shared API 2.0), pnpm 10.18.0, Nuxt UI 4.1.0, Vitest 5 on happy-dom. `/client` ships (no longer export-ignored), `/atrium` stays export-ignored, `/dist` ships. |
| B-10 | Gateway calls and transactions | BoxOffice never opens a transaction around a gateway call; a test pins it with the approval gate off. With the gate on, Guardian 3.2's `ConsumeApprovalAction` still runs the work inside its own transaction; the fix is Guardian's (in progress), recorded as a dependency, not worked around here. |
| B-11 | Local links | `bin/composer-local.php` `$pending` links Keen 4.0 (aliased `3.99.0` for siblings that still require `^3`) and Keystone (MCP schemas accept JSON objects); a gitignored `composer.local.pending.json` overrides an entry per checkout. Guardian 3.2 and Roster still call Keen 3's `redact()`, so this checkout links patched copies through that file until their Keen 4 adoptions merge. |

## Context

- **v0.1 spec:** `docs/agent/specs/2026-12-18-1402-boxoffice-v0-1-gateway-agnostic-payments/` (shape.md "Deferred", build.md Guardian transaction risk).
- **Templates (read-only):** Callsheet surfaces worktree `../Callsheet--2026-12-18-1407-callsheet-surfaces-atrium-openapi-typesc` (`atrium/`, `client/`, `bin/client-stamp.php`, `extra.atrium`, `tests/Feature/AtriumModuleTest.php`, `OpenApiTest`, CI jobs); Guardian `../Guardian--2026-12-18-1224-action-approvals/atrium/` (approvals UI, security pages).
- **Keen 4:** `../Keen--2026-12-18-1750-history-is-opt-in-per-package` README/UPGRADE "Upgrading to 4.0".
- **Visuals:** none. Screens follow Callsheet's layouts (UDashboardPanel, UDashboardNavbar, AtriumIntegrationScreen, UTable, UForm).
- **Product:** no `docs/agent/product/` mission/roadmap constraints beyond v0.1's.

## Standards

| Standard | Why it applies |
|---|---|
| http/routes | Two new named, filtered index routes in the configured group. |
| http/request-persist | Their controllers only `return $request->persist();`. |
| http/resources | `FollowUpResource`, `RecoveryResource` with `schema()`, also the OpenAPI components. |
| http/authorization | The new ability, through the request and policies. |
| actions/actions-events | Two read actions (no event pair, as `ListGatewayEventsAction`); gateway calls stay outside transactions. |
| data/data-objects | `ListFollowUpsData`, `ListRecoveriesData` with `rules()`/`fromValidated()`. |
| architecture/dependencies | Keen 4 required; Keen still reached only from the provider and `Support\Audit`; Atrium is a JS module found through `extra.atrium`. |
| architecture/configuration | The `keen` config section with a banner, strict booleans. |
| testing/test-layers | Feature tests through routes and MCP; packaging checks for the document, client and module. |
| testing/arch-tests | Keen confinement, no Atrium class in `src/`. |

## Further decisions taken during the build (pending owner review)

| # | Decision |
|---|---|
| B-12 | `FollowUpPolicy::viewAny()` / `RecoveryPolicy::viewAny()` take an optional payment: with one they defer to the payment's `view` (unchanged callers); without, the cross-payment list needs `view_operations`. `FollowUpResource` leaves out `attempt_id`; `RecoveryResource.outcome` is the stored string. An unknown `payment` filter answers an empty page. |
| B-13 | JSON-object request fields are typed `type: object, additionalProperties: true`; the 3-D Secure payload's `required` shows as `minProperties: 1`. `ApprovalProblem.approval` lists Guardian's `ApprovalPayload::of()` fields. |
| B-14 | Module: the approval dialog is a `UModal`; `needs_attention` is sent as `1`; webhook-failure widget items link to the inbox filtered by status, category and gateway (events have no page); capture/refund amounts are typed in major units and converted by the currency's exponent; no `final` capture option or refund metadata; Void shows for `requires_payment_method`, `requires_action` and an uncaptured `requires_capture` (not `processing`, which is gateway-dependent); Replay only for `failed`, `unmatched`, `mismatch`, without `force`; the timeline reads one page of 100; void and remove confirm through `window.confirm` (Callsheet's); a `canceled` payment reads "Voided". |

Standards retrospective: no changes (no departures reported; the two list actions follow `ListGatewayEventsAction`).
