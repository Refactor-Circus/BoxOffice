# Tasks: BoxOffice v0.1 gateway-agnostic payments

Waves: 1 → (2 ∥ 3) → 4 → (5 ∥ 6) → (7 ∥ 9) → 8 → 10.

## Group 1: Foundation
depends on: none
files: composer.json, config/box-office.php, src/BoxOffice.php, src/BoxOfficeServiceProvider.php, src/Facades/BoxOffice.php, src/Exceptions/*, src/Http/Requests/Request.php, src/Support/{Tables,Money,Currency,PublicId}.php, src/Support/Currencies/iso4217.php, src/Support/Encryption/*, src/Support/Problems/*, src/Support/Authorization/BoxOfficeAbilities.php, src/Support/Policies/Policy.php, src/Domains/DomainServiceProvider.php, src/Domains/*/Models/*, src/Domains/*/Policies/*, src/Domains/*/Events/*{Hook}Event.php (lifecycle), src/Domains/*/Enums/*, database/migrations/*, database/factories/*, lang/en/*, tests/TestCase.php, tests/Pest.php, tests/ArchTest.php, tests/Unit/{Money,Currency,BlindIndex,PaymentStatus}Test.php, tests/Feature/{Models,Provider,Encryption}Test.php
criteria: 1, 2, 5, 6, 8, 9, 10, 11, 12 (casts, keys, blind index), 18 (transition table), 64

- [x] 1.1 Write tests: Money/Currency units (JPY 0, USD 2, KWD 3, cross-currency refusal, no floats), PaymentStatus transitions, blind index, encrypted casts under current and previous keys, every model's table/connection/factory/lifecycle events, append-only consent and recovery, provider wiring (config merge, abilities, policies)
- [x] 1.2 Implement config, Tables, migrations, models, factories, policies, lifecycle events, enums, Money/Currency (bundled ISO 4217), PublicId, encryption (cast, key ring, blind index), problem rendering, base request and exception hierarchy, abilities, provider and facade skeleton
- [x] 1.3 Run composer test:unit; all green

## Group 2: Gateway domain and drivers
depends on: 1
files: src/Domains/Gateway/**, lang/en/adyen.php, tests/Unit/Gateway/**, tests/Feature/Gateway/**, tests/Fixtures/Adyen/**
criteria: 4, 17 (driver side), 39, 40, 41, 73 (Adyen vectors, URL/environment, result mapping, refusal messages)

- [x] 2.1 Write tests: GatewayManager resolution and extend(); Fake driver scripting and assertions; Adyen URL/environment rules, request mapping (CIT/MIT, manual capture, stored method, enhanced data drop), result mapping table, transient retry with the same idempotency key, refusal messages, notification HMAC (published vectors), token webhook body HMAC, live flag, merchant filtering, item count, acknowledgement; conformance suite run against Fake and Adyen (faked HTTP)
- [x] 2.2 Implement contracts, Data, GatewayManager, FakeGateway (+ fakeWebhook builder), AdyenGateway, AdyenEnvironment, AdyenNotificationParser, AdyenRefusalMessages, Testing\GatewayConformance
- [x] 2.3 Run composer test:unit; all green

## Group 3: Idempotency
depends on: 1
files: src/Domains/Idempotency/**, tests/Unit/FingerprintTest.php, tests/Feature/Idempotency/**
criteria: 14, 15 (action), 16 (request key helper), 73 (fingerprint canonicalisation)

- [x] 3.1 Write tests: missing key 400, invalid key, replay with Idempotent-Replayed, fingerprint mismatch 422, in-progress 409 with Retry-After, release on validation/authorization failure, abandoned lock stays 409, actor and route scoping, prune; fingerprint canonicalisation unit test
- [x] 3.2 Implement RequireIdempotency middleware, Reserve/Complete/Release/PruneIdempotencyKeys actions and events, Fingerprint, RequestKey
- [x] 3.3 Run composer test:unit; all green

## Group 4: Payers, payables and the payment lifecycle
depends on: 2, 3
files: src/Domains/Payer/**, src/Domains/Payable/**, src/Domains/Payment/{Actions,Data,Events,Http,Resources,Contracts,Services,Support}/** (create, confirm, record result, sessions, resolve unknown, reads), src/Domains/Payment/routes.php, src/Domains/Method/Actions/{SaveMethod,RecordConsent}Action.php (+ their Data and events), src/Domains/FollowUp/Services/FollowUps.php, src/Domains/FollowUp/Contracts/FollowUp.php, src/Domains/FollowUp/Data/FollowUpOutcome.php, tests/Fixtures/**, tests/Feature/Payment/**
criteria: 7, 13 (card path), 16, 17, 19, 20, 21, 22, 23, 24, 25, 26, 27, 47, 48, 49, 70

- [x] 4.1 Write tests: create (automatic/manual capture, 201/402, unknown, not_sent → gateway_unavailable), claims and claim race, stored-method scope/expiry/disabled checks, initiator and chargeOffSession, result recording transitions and out-of-order refusal, secured hooks and method save, follow-up rows, 3DS confirm round trip, return URL rules, sessions and expiry, unknown resolution by lookup, currency restriction and mismatch, JPY/KWD end to end, request_key replay after key expiry, mount twice, rate limits, problem documents, no secrets at rest/log/events
- [x] 4.2 Implement Payer and Payable domains, payment actions/events/Data, ReceiptData, HTTP (requests, controller, resources, routes), SaveMethod/RecordConsent, FollowUps scheduler
- [x] 4.3 Run composer test:unit; all green

## Group 5: Payment methods
depends on: 4
files: src/Domains/Method/** (except SaveMethod/RecordConsent created in group 4, which this group may extend), tests/Feature/Method/**
criteria: 13 (bank raw entry), 33, 34, 35, 36, 37, 38

- [x] 5.1 Write tests: setup 201/202, 3DS confirm, dedupe by fingerprint and token hash, prohibited card keys, raw bank entry off/on with ABA checksum, removal guard, token disable and 503 on gateway failure, never re-save a disabled token, consent rows, token events (update, disable, unmatched → requires_reconciliation), CardExpiry and RoutingNumber units
- [x] 5.2 Implement SetupMethod/ConfirmMethodSetup/RecordMethodSetupResult/DeleteMethod/ApplyTokenEvent actions, MethodRemovalGuard, CardExpiry, RoutingNumber, HTTP and resources
- [x] 5.3 Run composer test:unit; all green

## Group 6: Capture, void, refund and disputes
depends on: 4
files: src/Domains/Payment/Actions/{CapturePayment,RecordCaptureResult,CancelPayment,CreateRefund,RecordRefundResult,RecordDispute,ListRefunds,ListDisputes}Action.php, their Data/Events, src/Domains/Payment/Contracts/CancelAuthorizer.php, src/Domains/Payment/Services/DefaultCancelAuthorizer.php, src/Domains/Payment/Http/** (capture, cancel, refund, dispute requests and controller methods), src/Domains/Payment/routes.php (adds routes), tests/Feature/Operations/**
criteria: 28, 29, 30, 31, 32

- [x] 6.1 Write tests: full/partial/multiple captures, over-capture, final, external captures; void states and CancelAuthorizer; refunds partial/multiple/over-refund/unknown/external; disputes open/update/close and amounts; operation_not_supported
- [x] 6.2 Implement the actions, events, Data, HTTP
- [x] 6.3 Run composer test:unit; all green

## Group 7: Webhooks
depends on: 5, 6
files: src/Domains/Webhook/**, tests/Feature/Webhook/**
criteria: 43, 44, 45, 46

- [x] 7.1 Write tests: 503 without secret, 403 bad signature/environment, acknowledgement before processing, raw payload stored encrypted, dedupe, only new ids queued, routing per category, out-of-order and duplicate, mismatch, unmatched, unsupported, idempotent re-processing, replay command and route, prune
- [x] 7.2 Implement RecordGatewayEvents/ProcessGatewayEvent/ReplayGatewayEvent/PruneGatewayEvents actions, ProcessGatewayEventJob, webhook controller and routes, gateway-events read routes
- [x] 7.3 Run composer test:unit; all green

## Group 8: Follow-ups, recovery and console
depends on: 7
files: src/Domains/FollowUp/** (beyond group 4), src/Domains/Recovery/**, src/Domains/*/Console/**, src/BoxOfficeServiceProvider.php (commands, schedule), tests/Feature/FollowUp/**, tests/Feature/Recovery/**, tests/Feature/Console/**
criteria: 12 (rotate command), 15 (command, schedule), 51, 52, 53, 54, 55, 56, 57, 58, 59

- [x] 8.1 Write tests: delivery lease/outcomes/late write/exhaustion; status polling and mismatch; lease expiry; issue report once a day; recover preview/apply guards; release-claims; rotate; dispatch-pending; schedule registration; read-only command footers
- [x] 8.2 Implement jobs, actions, commands, schedule
- [x] 8.3 Run composer test:unit; all green

## Group 9: MCP, Guardian approvals and Keen
depends on: 5, 6
files: src/Mcp/**, src/Domains/*/Mcp/**, src/Support/Approvals/**, src/Support/Audit/**, src/Domains/Payment/Http/Requests/{StorePayment,CancelPayment,StoreRefund,CapturePayment}Request.php, src/Domains/Method/Http/Requests/DestroyMethodRequest.php, src/BoxOfficeServiceProvider.php (history rule, approvals), tests/Feature/Mcp/**, tests/Feature/Approvals/**, tests/Feature/HistoryTest.php
criteria: 60, 61, 62, 63, 66

- [x] 9.1 Write tests: read tools, write tools with idempotency_key, approval_required structured result and approve-then-run, HTTP 403 approval_required for gated cases, refund threshold, guardian disabled, writes disabled, capability hiding, parity with routes, audit exclusions and history authorization
- [x] 9.2 Implement server, tools, MCP requests, approval definitions and gate, audit wiring
- [x] 9.3 Run composer test:unit; all green

## Group 10: OpenAPI, docs and architecture rules
depends on: 8, 9
files: openapi.json, workbench/**, README.md, CHANGELOG.md, AGENTS.md, resources/boost/skills/box-office-development/SKILL.md, docs/agent/product/roadmap.md, src/Support/Analytics/PaymentProperties.php, tests/ArchTest.php, tests/Feature/{OpenApi,Docs,Composer}Test.php
criteria: 3, 4, 50, 65, 67, 68, 69, 71, 72, 74

- [x] 10.1 Write tests: OpenAPI route parity, DocsTest (every route, tool, ability, command, config section named), ComposerTest (requires, no extra.atrium), arch rules (Keen/Guardian confinement, no sibling references, no Pennant, no class_exists guards, gateway vocabulary confinement, policies, literal tables, action events, transactions)
- [x] 10.2 Generate openapi.json; write README, CHANGELOG, Boost skill, roadmap, AGENTS.md; PaymentProperties
- [x] 10.3 Run composer test (full gate); all green
