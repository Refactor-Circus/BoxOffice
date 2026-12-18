# BoxOffice

This repository is a Laravel package. Keep the package focused, idiomatic, and easy for Laravel developers to install, test, and maintain.

## Package Conventions

- Use Laravel-native package APIs and the existing service provider shape before adding abstractions.
- Keep package names, namespaces, Composer metadata, publish tags, documentation, and examples aligned with `refactor-circus/box-office`.
- Add only the files and dependencies needed for the package behavior being implemented.
- Prefer explicit Laravel package code over helper abstractions unless the extension point is real.
- Keep tests focused on observable package behavior through public APIs, service provider wiring, commands, routes, published resources, and documentation promises.

## Domains

`src/Domains/` holds exactly these, each with only the subdirectories it uses (architecture/domain-modules); `Domains\DomainServiceProvider` registers their providers in a loop:

- `Gateway`: the driver contract and capability interfaces, `GatewayManager`, the Adyen and Fake drivers, the conformance suite.
- `Payer`: who pays (`PayerResolver`) and their gateway customers (`CustomerModel`).
- `Payable`: what can be paid for, registered by the host (`Payable` contract, `PayableRegistry`).
- `Payment`: payments, lines, claims, captures, refunds and disputes, and the payment state machine (`PaymentStatus`).
- `Method`: stored payment methods (encrypted tokens), method setups and the consent ledger.
- `Webhook`: the gateway event inbox (`GatewayEventModel`) and its processing.
- `FollowUp`: side effects of a secured payment, delivered under a lease.
- `Idempotency`: the `Idempotency-Key` middleware and key store.
- `Recovery`: operator recovery, claim release, key rotation and their audit (`RecoveryModel`).

Shared code lives in `src/Support` (`Tables`, `Money`, `Currency`, `PublicId`, `Encryption\*`, `Problems\*`, `Authorization\*`, `Policies\Policy`, `Approvals\*` (the only code that names Guardian), `Audit\*` (with the provider, the only code that names Keen), `Analytics\PaymentProperties`) and `src/Exceptions` (`BoxOfficeException` and its shared subclasses). `src/Mcp/BoxOfficeServer` lists the MCP tools.

## Rules (the arch tests enforce most of them)

- Gateway field names (`merchantAccount`, `pspReference`, `storedPaymentMethodId`, `shopperReference`, `additionalData`, `eventCode`, ...) appear only in `Domains/Gateway/Drivers/{Adyen,Fake}`; everything else speaks the neutral vocabulary (`account`, `reference`, `customerReference`, `token`).
- No class of Polycart, Roster, Impex, Spotlight, Atrium or Cortex, no `Laravel\Pennant`, and no `class_exists()` guard on a suite class anywhere in `src/`: those integrations are README recipes.
- Actions are final Keystone actions with a starting and a finished event (read actions are listed in `tests/ArchTest.php`), write inside `Tables::db()->transaction()`, and never call a gateway or `Approvals::run()` inside a transaction.
- Every model has a policy in the config; tables are named through `Tables`.

## OpenAPI

`openapi.json` is generated: after changing a route, request or resource, run `composer openapi:generate` (`php vendor/bin/testbench workbench:openapi openapi.json`) and commit it; `tests/Feature/OpenApiTest.php` fails while it is stale or misses a `box-office.*` route. Scramble is configured only in the workbench (`workbench/app/Providers/WorkbenchServiceProvider.php`), and what it cannot infer (problem documents, `Idempotency-Key`, approvals, webhooks, resource schemas) is written by `workbench/app/OpenApi/BoxOfficeOpenApi.php`. There is no TypeScript client yet (v0.2).

When you add a route, tool, ability, command or config section, name it in README.md too: `tests/Feature/DocsTest.php` checks.

## Quick Commands

- Full validation: `composer test`
- Formatting check: `composer lint:check`
- Static analysis: `composer analyse`
- Pest tests: `composer test:unit`
- OpenAPI document: `composer openapi:generate`
- Workbench build: `composer build`
- Workbench server: `composer serve`

## Local Skills

- `package-scaffold`: use when adding package capabilities or wiring them through the service provider, including commands, migrations, routes, config, views, translations, assets, middleware, publish tags, workbench files, and console-only behavior.
- `package-testing`: use when adding or changing package tests with Pest 4/5 and Orchestra Testbench.
- `package-release`: use when preparing changelog, release notes, tags, or GitHub release workflow changes.
- `package-compatibility`: use when reviewing code, dependencies, or CI against the PHP and Laravel support matrix.
- `package-generate-skill`: use when updating the bundled Boost skill from the package implementation, README, and examples.

<!-- ring-master:start -->
## Ring Master

- Specs, product docs and local standards live in `docs/agent/`. Shared standards come from `vendor/` through `docs/agent/standards.index.yml`; read the matching standards before changing code.
- Workflow: `/ring-master-shape-spec` → `/ring-master-write-spec` → `/ring-master-create-tasks` → `/ring-master-implement` → `/ring-master-verify-spec`.
- Done means `composer test` passes. When work must break a standard, add a row to `docs/agent/standards-feedback.md`.
- Keep this checkout on `main`: other packages' jobs build against it. Never switch branches, commit or stash here; do any change that is not a factory job (which makes its own) in a worktree beside the package: `git worktree add ../<Package>--<slug> -b <branch> origin/main`, removed once it is merged.
<!-- ring-master:end -->
