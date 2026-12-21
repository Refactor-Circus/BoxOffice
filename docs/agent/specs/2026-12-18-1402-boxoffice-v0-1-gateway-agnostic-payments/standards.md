# Standards for BoxOffice v0.1

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/domain-modules | vendor/refactor-circus/standards/standards/architecture/domain-modules.md | refactor-circus/standards@dev-main | Nine domains under `src/Domains/`, a `DomainServiceProvider` loop, domain `routes.php` (AC 2) |
| architecture/naming | vendor/refactor-circus/standards/standards/architecture/naming.md | refactor-circus/standards@dev-main | `{Entity}Model`, `{Verb}{Entity}Action`, `{Entity}{Verb-ing/-ed}ActionEvent`, `BoxOfficeException` |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | Gateway manager, payable registry and resolvers; rate limiters; schedule; console-only commands; strict switches |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | One `config/box-office.php` with banners; safe defaults; `tables` and `database.connection` |
| architecture/container-bindings | vendor/refactor-circus/standards/standards/architecture/container-bindings.md | refactor-circus/standards@dev-main | Gateways behind `Gateway` and capability interfaces; host resolvers scoped (Octane); actions never bound |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Requires Keystone, Keen and Guardian, each integration behind `box-office.{integration}.enabled`; no `class_exists()` guards; no Pennant (AC 3) |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | `BoxOffice` facade, contracts, Data, `Money`, events and the gateway conformance suite are the public surface |
| actions/actions-events | vendor/refactor-circus/standards/standards/actions/actions-events.md | refactor-circus/standards@dev-main | Event pair per action, writes in `Tables::db()->transaction()`, finished events after commit; gateway calls outside transactions |
| actions/domain-guards | vendor/refactor-circus/standards/standards/actions/domain-guards.md | refactor-circus/standards@dev-main | Claim conflict, over-capture, over-refund, stale method, currency mismatch are field-keyed `ValidationException`s inside RFC 9457 problems |
| data/data-objects | vendor/refactor-circus/standards/standards/data/data-objects.md | refactor-circus/standards@dev-main | `CreatePaymentData`, `CapturePaymentData`, `CreateRefundData`, `SetupMethodData`, ... with `fromValidated()` |
| data/value-objects | vendor/refactor-circus/standards/standards/data/value-objects.md | refactor-circus/standards@dev-main | `Money`, `Currency`, `GatewayScope`, `GatewayResult`, `OperationResult`, `NextAction`, `Payer`, `PreparedPayable`, `ReceiptData`, `FollowUpOutcome` |
| errors/exceptions | vendor/refactor-circus/standards/standards/errors/exceptions.md | refactor-circus/standards@dev-main | `BoxOfficeException` base and its domain subclasses |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | Named routes in one configured group; models bound by `public_id`; non-CRUD operations as `POST` sub-resources |
| http/request-persist | vendor/refactor-circus/standards/standards/http/request-persist.md | refactor-circus/standards@dev-main | Controllers only `return $request->persist();` |
| http/resources | vendor/refactor-circus/standards/standards/http/resources.md | refactor-circus/standards@dev-main | `PaymentResource`, `CaptureResource`, `RefundResource`, `DisputeResource`, `MethodResource`, `MethodSetupResource`, `GatewayEventResource` |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | A policy per model from `box-office.policies`; child policies defer to the payment's |
| models/models | vendor/refactor-circus/standards/standards/models/models.md | refactor-circus/standards@dev-main | `Tables::name()`/`connection()`, `@property` docblocks, encrypted casts, policies, factories |
| models/migrations | vendor/refactor-circus/standards/standards/models/migrations.md | refactor-circus/standards@dev-main | Six `2026_01_01_00000N` migrations, names from `Tables` (AC 8) |
| models/lifecycle-events | vendor/refactor-circus/standards/standards/models/lifecycle-events.md | refactor-circus/standards@dev-main | `DispatchesModelEvents` on every model |
| models/stored-identifiers | vendor/refactor-circus/standards/standards/models/stored-identifiers.md | refactor-circus/standards@dev-main | Records addressed by prefixed ULID `public_id` (departure: not a slug; see below) |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Feature tests through named routes and MCP parity; Unit tests for money, signatures, transitions, fingerprints |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | Suite preset, policies, literal tables, action event gaps, transactions, dependency and gateway-vocabulary confinement |

## Where this spec departs from, or adds to, a standard

- **stored-identifiers:** public identity is a type-prefixed ULID (`pay_...`), not a slug. Payments are not human-named, and the id doubles as the gateway's merchant reference. Candidate for the retrospective: the suite has no standard for non-sluggable public ids yet.
- **actions-events (gateway calls):** gateway calls are made after commit and their results recorded in a new transaction; `RecordPaymentResultAction` nests as a savepoint inside the webhook job's or recovery's transaction with a fixed lock order (customer, payment, operation, payable).
- **New patterns to record in the retrospective** (no suite standard covers them yet): the idempotency-key middleware and table; RFC 9457 problem responses (shared with Guardian's approvals); encrypted columns with a blind index and a rotate command; Money as minor units plus currency.
- **testing (PHPStan):** level 7, the suite level, not the draft's "max".
