# Verification: Atrium module, TypeScript client, Keen 4

Date: 2026-12-18 · Result: PASS

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: Keen ^4.0, `keen` config section | pass | tests/Feature/ComposerTest.php "requires exactly Guardian 3.2, Keen 4 and Keystone 3 among the suite packages (AC 3)"; tests/Feature/HistoryTest.php "ships both history flags on, coerced to booleans"; DocsTest "names every top-level config section in the README" |
| Criterion 2: history route in the package group, strict flag, guest 401 | pass | HistoryTest "serves Keen's history route inside BoxOffice's own group only while box-office.keen.history.routes is strictly true" (true/false/"true"), "refuses the history to a guest" |
| Criterion 3: history tool via createContext, once, strict flag, audits | pass | HistoryTest "offers list-box-office-history-tool only while box-office.keen.history.mcp is strictly true and BoxOffice audits, once however often the context is built" |
| Criterion 4: redactFor per model, no redact(), Keen confined | pass | HistoryTest "redacts the secret fields for every BoxOffice model, and lists every model", "never writes a token, payload or address to the log"; ArchTest "Keen is reached only from the provider and Support\Audit" |
| Criterion 5: GET follow-ups | pass | tests/Feature/FollowUp/ListFollowUpsTest.php "lists follow-ups across payments, newest first, as FollowUpResource", "filters by payment, state, name and needing attention" |
| Criterion 6: GET recoveries | pass | tests/Feature/Recovery/ListRecoveriesTest.php "lists recovery runs across payments, newest first, as RecoveryResource", "filters by payment and outcome" |
| Criterion 7: box-office.operations.view, parity exceptions, README | pass | both "needs box-office.operations.view while authorization is on"; tests/Pest.php PARITY_EXCEPTIONS + ReadToolsTest "reaches every action from the JSON API and from MCP, but for the exceptions named"; DocsTest route/ability checks |
| Criterion 8: operations and components in openapi.json | pass | OpenApiTest "lists follow-ups and recoveries as pages of their resources", "describes FollowUpResource and RecoveryResource from their schema()", "matches a fresh workbench:openapi export" |
| Criterion 9: JSON objects typed, approval properties | pass | OpenApiTest "types the request fields that take a JSON object as objects" (6 fields), "lists the properties of the approval in an approval problem" |
| Criterion 10: v0.1 AC 12/29/64 wording | pass | Code reference: v0.1 spec.md AC 12 (`payments.next_action`, `payments.encrypted_context`, `method_setups.encrypted_context`), AC 29 (`CancelsPayments::cancel()`, `box-office.payments.cancel`), AC 64 (states the on/off behaviour) |
| Criterion 11: client package | pass | tests/Feature/ClientTest.php "commits the generated schema and the built client", "publishes @refactor-circus/box-office-client 0.1.0 as an esm package built into dist", "depends on openapi-fetch only and pins its generators exactly" |
| Criterion 12: createBoxOfficeClient and types | pass | ClientTest "exports createBoxOfficeClient, BoxOfficeClient and the schema types", "builds createBoxOfficeClient on openapi-fetch" |
| Criterion 13: stamp, staleness, client:generate, /client ships | pass | ClientTest "stamps the client with the committed openapi.json", "generates the schema from every documented path", "regenerates through composer client:generate…", "ships openapi.json and the client…"; `composer client:generate` re-run leaves no diff |
| Criterion 14: extra.atrium and committed dist | pass | tests/Feature/AtriumModuleTest.php "declares the built script and stylesheet in extra.atrium, and both are committed", "declares its Atrium integration in the committed manifest the build writes"; ComposerTest |
| Criterion 15: manifest | pass | atrium/test/integration.test.ts "the box-office manifest" |
| Criterion 16: atrium.ts registrations, Not ported | pass | integration.test.ts "the box-office registrations"; code reference atrium/src/atrium.ts header |
| Criterion 17: Payments list | pass | atrium/test/payments.test.ts "the payments list" |
| Criterion 18: Payment detail | pass | atrium/test/payment.test.ts "the payment" |
| Criterion 19: capture, void, refund | pass | payment.test.ts "capture", "void", "refund" |
| Criterion 20: approvals | pass | atrium/test/approvals.test.ts "an approval_required answer", "the approval dialog" (same body and key, resend, invalid/expired/rate-limited/unavailable) |
| Criterion 21: payment methods | pass | atrium/test/methods.test.ts "the payment methods", "removing a method" |
| Criterion 22: webhook inbox | pass | atrium/test/gateway-events.test.ts "the webhook inbox", "replay" |
| Criterion 23: follow-ups, recovery runs | pass | atrium/test/operations.test.ts "the follow-ups", "the recovery runs" |
| Criterion 24: widgets | pass | atrium/test/widgets.test.ts "box-office.awaiting-capture", "box-office.webhook-failures", "box-office.follow-ups-attention", "failures" |
| Criterion 25: WCAG 2.2 AA | pass | atrium/test/accessibility.test.ts ("required fields", "the approval dialog", "announcements"), nuxt-ui-guard.test.ts |
| Criterion 26: locale keys | pass | integration.test.ts "the box-office strings" |
| Criterion 27: pnpm gates, build.json, AtriumModuleTest | pass | `pnpm typecheck` 0, `pnpm test` 103/103, `pnpm build` (no diff in dist/atrium); AtriumModuleTest "was built for the box-office key and Atrium's shared API", "was built from the module's current sources", "ships dist/atrium and leaves the module's sources out", "pins the Atrium SDK…" |
| Criterion 28: gateway calls at transaction level 0 | pass | tests/Feature/Operations/GatewayTransactionsTest.php (3 tests: create, capture/void/refund, method removal); Guardian dependency in spec.md Risks |
| Criterion 29: CI jobs | pass | tests/Feature/CiTest.php (2 tests) |
| Criterion 30: README, CHANGELOG, ComposerTest | pass | DocsTest "has the sections the spec asks the README for" (TypeScript client, Atrium module); CHANGELOG Unreleased; ComposerTest |
| Criterion 31: gate | pass | see below |
| Tasks | pass | every box ticked |
| Full gate `composer test` | pass | PHPStan 0 errors, Pint passed, type coverage 100%, Pest 922 passed |
| Standards drift `ringside check` | pass | check passed |
| JS | pass | client typecheck 0; atrium typecheck/test (103)/build green |

## Notes

- Local install links Keen 4.0 (aliased 3.99.0), Keystone (JSON-object schemas) and, through the gitignored `composer.local.pending.json`, patched copies of Guardian 3.2 and Roster whose two/one Keen 3 `redact()` calls were changed to `redactEverywhere()` (both upstreams still call the removed API). Re-point Guardian at its Keen 4 / transaction fix worktree once it is committed and drop the override.
- Guardian dependency: gated writes still run inside Guardian's approval transaction until `ConsumeApprovalAction` runs the work after committing (Guardian job in progress).
