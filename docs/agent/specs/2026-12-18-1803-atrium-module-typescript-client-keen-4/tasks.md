# Tasks: Atrium module, TypeScript client, Keen 4

## Group 1: Keen 4 and local links
depends on: none
files: composer.json, bin/composer-local.php, .gitignore, config/box-office.php, src/BoxOfficeServiceProvider.php, src/BoxOffice.php, src/Mcp/BoxOfficeServer.php, src/Support/Audit/BoxOfficeAudit.php, tests/Feature/HistoryTest.php, tests/Feature/ComposerTest.php, README.md
criteria: 1, 2, 3, 4

- [x] 1.1 Write tests: history route only under strict true (and in a re-mount), guest 401, history tool once and only under strict true while auditing, every model redacts through redactFor, Keen ^4.0 required
- [x] 1.2 Link Keen 4 and Keystone in `$pending` (override file, Keen alias); require keen ^4.0; add the `keen` config section; historyRoutes/historyTools/redactFor
- [x] 1.3 Run composer test:unit; all green

## Group 2: Operator read API, OpenAPI gaps, transactions
depends on: 1
files: src/Domains/FollowUp/**, src/Domains/Recovery/**, src/Domains/DomainServiceProvider.php, src/Support/Authorization/BoxOfficeAbilities.php, config/box-office.php, workbench/app/OpenApi/BoxOfficeOpenApi.php, openapi.json, tests/Feature/FollowUp/ListFollowUpsTest.php, tests/Feature/Recovery/ListRecoveriesTest.php, tests/Feature/OpenApiTest.php, tests/Feature/Operations/GatewayTransactionsTest.php, tests/Pest.php, tests/Feature/DocsTest.php, README.md, docs/agent/specs/2026-12-18-1402-boxoffice-v0-1-gateway-agnostic-payments/spec.md
criteria: 5, 6, 7, 8, 9, 10, 28

- [ ] 2.1 Write tests: both lists with every filter, ordering and resource fields; 403 without `view_operations`; OpenAPI operations, components and object typing; gateway calls at transaction level 0
- [ ] 2.2 Implement the actions, data, requests, controllers, resources, routes, ability; OpenAPI fixes; re-export `openapi.json`; fix v0.1 AC 12/29/64 wording
- [ ] 2.3 Run composer test:unit; all green

## Group 3: TypeScript client
depends on: 2
files: client/**, bin/client-stamp.php, composer.json, .gitattributes, .gitignore, tests/Feature/OpenApiTest.php
criteria: 11, 12, 13

- [ ] 3.1 Write tests: stamp matches `openapi.json`, schema names every path, package manifest pins, `/client` ships
- [ ] 3.2 Implement `client/`, `bin/client-stamp.php`, `composer client:generate`; generate and build
- [ ] 3.3 Run composer test:unit; all green

## Group 4: Atrium module
depends on: 3
files: atrium/**, dist/atrium/**, composer.json, tests/Feature/AtriumModuleTest.php, tests/Feature/ComposerTest.php
criteria: 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27

- [ ] 4.1 Write Vitest tests per screen, widget, approval flow, accessibility, manifest; write AtriumModuleTest
- [ ] 4.2 Implement the module; `pnpm typecheck`, `pnpm test`, `pnpm build` into `dist/atrium`; add `extra.atrium`
- [ ] 4.3 Run composer test:unit; all green

## Group 5: CI and docs
depends on: 4
files: .github/workflows/tests.yml, README.md, CHANGELOG.md, tests/Feature/DocsTest.php, tests/Feature/CiTest.php
criteria: 29, 30, 31

- [ ] 5.1 Write tests: CI jobs and their steps; README sections
- [ ] 5.2 Add the `client` and `ui` jobs, README sections, CHANGELOG entry
- [ ] 5.3 Run composer test; ringside check; all green
