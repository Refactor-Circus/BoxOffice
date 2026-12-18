# Build log: BoxOffice v0.1

One section per task group: what was built, decisions taken (delegated; "decided during build, pending owner review"), deviations, and follow-ups.

## Group 1: Foundation

### What shipped

- **Config** `config/box-office.php`: every section of spec "Config", in order, each with a banner; env `BOX_OFFICE_*`; suite sections pass `Keystone\Testing\ConfigShape`. Safe defaults: raw bank entry, server-side encrypted card fields and follow-up status polling off; webhook keys empty (the 503 is group 7's). `default_gateway` defaults to `adyen` (tests set `fake`). Host resolvers default to `null` (= the package default) so the config names no class that does not exist yet.
- **Tables** `Support\Tables` (`CONFIG = 'box-office.tables'`), 14 keys, defaults `box_office_{key}`.
- **Migrations** `2026_01_01_00000{1..6}_create_box_office_{payer,method,payment,idempotency,webhook,follow_up}_tables.php`, names via `Tables::name()`, `getConnection()` via `Tables::connection()`. Captures and refunds carry `settled_at` (Q-6).
- **Models** (all `final`, `DispatchesModelEvents`, `HasFactory` + `newFactory()`, full `@property` docblocks, generics on relations, `getTable()`/`getConnectionName()` via `Tables`): Payer `CustomerModel`; Method `MethodModel` (SoftDeletes), `MethodSetupModel`, `ConsentModel` (append-only); Payment `PaymentModel`, `PaymentLineModel`, `ClaimModel`, `CaptureModel`, `RefundModel`, `DisputeModel`; Idempotency `IdempotencyKeyModel`; Webhook `GatewayEventModel`; FollowUp `FollowUpModel`; Recovery `RecoveryModel` (append-only). 145 lifecycle event classes (soft-delete hooks for `MethodModel` only).
- **Public ids** `Support\PublicId` (`generate(prefix)`, `matches(prefix, id)`, constants `CUSTOMER`..`GATEWAY_EVENT`) and the trait `Support\Concerns\HasPublicId` (generates on `creating` unless given; route key `public_id`; model declares `PUBLIC_ID_PREFIX`).
- **Enums** exactly as the brief lists; `PaymentStatus::canTransitionTo()`, `transitions()`, `isTerminal()`, `isSecured()` with the table declared once.
- **Money/Currency** `Support\Money`, `Support\Currency`, `Support\Currencies/iso4217.php` (generated from SIX List One published 2026-09-17; 179 codes, `minor_units` null for N.A. codes, `fund` flag).
- **Encryption** `Support\Encryption\{KeyRing, Encrypted, EncryptedArray, BlindIndex}`; both bound in the provider with `bind()` (rebuilt from config per resolve, Octane-safe).
- **Errors** `Exceptions\{BoxOfficeException, ImmutableRecordException, CurrencyMismatchException, UnknownCurrencyException, InvalidAmountException, InvalidEncryptionKeyException}`; `Support\Problems\{Problem, ProblemException}`; `lang/en/problems.php` (titles).
- **HTTP base** `Http\Requests\Request` (Keystone's, plus `holds($key)`).
- **Authorization** `Support\Authorization\BoxOfficeAbilities` (Tarmac pattern: constants, `ABILITIES`, `MEMBER`, `KEYS`, `define()`, `grantTo()`, `name($key)` reading `box-office.abilities`); `Support\Policies\Policy` (`holds()`, `isPayer()`, `allowsOnParent()`); one policy per model.
- **Provider** `BoxOfficeServiceProvider`, `Domains\DomainServiceProvider` (empty list: no domain has wiring yet), `BoxOffice` (empty), facade.
- **Factories** `database/factories/*` (+ `Concerns\MakesPayers`), PSR-4 `RefactorCircus\BoxOffice\Database\Factories\` added to `composer.json` autoload.
- **Tests** `tests/TestCase.php`, `tests/Pest.php` (`uses(TestCase)->in('Feature')`, helper `user()`), `tests/ArchTest.php`, Unit `{Money,Currency,BlindIndex,PaymentStatus}Test`, Feature `{Models,Encryption,Provider}Test`. 155 tests green; PHPStan level 7 clean; Pint clean; type coverage 100 %.
- Removed the skeleton's placeholder command, migration, example tests and `lang/en/messages.php`. AGENTS.md lists the domains.

### Decisions (decided during build, pending owner review)

- **Ability names**: the spec table's `box-office.box-office.*` is read as `box-office.payments.*` (create, view, view-any, capture, cancel, refund); the others as written. Config keys under `box-office.abilities` follow Tarmac (`create_payment`, `view_payment`, `view_any_payment`, `capture_payment`, `cancel_payment`, `refund_payment`, `view_disputes`, `manage_methods`, `manage_any_method`, `view_events`, `replay_events`, `view_audit`). `member` gets create/view payments and manage methods; `admin` gets all.
- **AC 12 column names**: the spec's `box-office.next_action` and `box-office.encrypted_context` are read as `payments.next_action` and `payments.encrypted_context`.
- **Migration file names** follow the brief, `create_box_office_{feature}_tables`, not AC 8's `create_payments_*` (the package was renamed).
- **PaymentStatus transitions**: `requires_payment_method` may move to any later state (session outcomes arrive by webhook, AC 27). `requires_capture` → `succeeded | canceled | failed` only, never `unknown` (an unclear capture or void is tracked on the capture, not on the held authorisation). `unknown` → any state except `unknown` and `requires_payment_method`. Same-state is not a transition (callers treat it as a repeat). Terminal states move nowhere.
- **Problem rendering**: Laravel's handler calls an exception's own `render()` before any registered renderable, so `BoxOfficeException::render()` emits the problem document when the exception implements `ProblemException` (else Keystone's `{"message"}`); the provider registers only the `ValidationException` renderable for routes named `box-office.*`. Standard members come first and extensions cannot override them.
- **`currency` on `payment_lines`**: added (char 3) so AC 6 ("every amount column beside a currency on the same row") holds; the data model table omitted it.
- **`merchant_account`** columns are non-null with default `''` so unique indexes over the gateway scope work for drivers without merchant accounts (Fake).
- **`request_key`** on payments is nullable unique (host imports may lack one); method setups, captures and refunds likewise.
- **`consents.payment_id`** is a plain indexed column (payments are created by a later migration); other relations are foreign keys (`restrict` except lines/follow-ups `cascade`, method references `nullOnDelete`).
- **Customer unique index names** are derived from `Tables::name('customers')` (the generated names exceed MySQL's 64 characters).
- **Append-only** is enforced by `updating`/`deleting` model listeners, which run after the lifecycle event: `ConsentUpdatingEvent`/`...DeletingEvent` fire, then the write throws; `Updated`/`Deleted` classes exist (arch rule) but never fire. Query-builder updates bypass the guard; the package never issues one.
- **Encryption key ring**: own key from `box-office.encryption.key` (raw or `base64:`), previous keys from `box-office.encryption.previous_keys` (array; env is comma-separated). Without an own key, `app.key` and `app.previous_keys` are used. Cipher from `app.cipher`. Index key: `box-office.encryption.index_key`, else `HMAC-SHA256('box-office:blind-index', current key)`, so rotating the encryption key without a dedicated index key changes every blind index (group 8's rotate must recompute `token_hash`). Re-encrypting is reading then writing back; `KeyRing::reencrypt()` and `isCurrent()` serve the rotate command.
- **`GatewayEventModel.payload`** is an encrypted string (raw notification JSON), not an array; group 7 decides the exact content.
- **Currency** codes are accepted in any case and normalised; codes with no minor unit (XAU, XDR, XXX, ...) are refused; funds codes are accepted and flagged. `Money::equals()` across currencies is false (does not throw); arithmetic and ordering throw `CurrencyMismatchException`; overflow throws `InvalidAmountException`. `Money::fromArray()` accepts only an int `value` (no numeric strings).
- **Policies** follow Polycart: `authorization.enabled` is honoured by Keystone's `Authorizer` before any policy is asked, so policies themselves do not read it. The payer check compares `payer_type`/`payer_id` with the user's morph class and key (`Policy::isPayer()`); group 4's `PayerResolver` may replace this for organization payers. `PaymentPolicy::view/update` = payer or `view_any_payment`; `cancel` = payer or `cancel_payment`; `capture`/`refund` = the ability. `IdempotencyKeyPolicy` denies everything (no surface). `ConsentPolicy`/`RecoveryPolicy` deny update/delete.
- **Factories** make payers through the auth user model's own `factory()` (lazily, only when no payer is given); `forPayer($model)` on every payer-owning factory. Tests point Laravel's factory-name guesser at `Workbench\Database\Factories` because the workbench `User` has no `newFactory()`.

### Deviations

- Files outside the group's list: `src/Support/Concerns/HasPublicId.php` (public id trait), `database/factories/Concerns/MakesPayers.php`, `lang/en/problems.php`, `AGENTS.md` (domain list, asked by the brief).
- `resources/boost/skills/box-office-development/SKILL.md` still mentions the skeleton's placeholder; group 10 rewrites it.

### For later groups

- `PaymentModel::money(string $column = 'amount_minor'): Money`, `PaymentModel::currency(): Currency`; `money()` on lines, captures, refunds, disputes; `GatewayEventModel::money(): ?Money`; `MethodModel::isDisabled()`.
- `Money::of(int, string|Currency)`, `zero()`, `fromArray(array)`, `toArray(): array{value:int,currency:string}`, `add/subtract/compare/greaterThan(OrEqual)/lessThan(OrEqual)/equals/isZero/isNegative/isPositive/assertSameCurrency`, `currencyCode()`; `Currency::of(string)`, `isKnown()`, `codes()`, `exponent(?int $override = null)`, `->code`, `->fund`.
- `app(BlindIndex::class)->hash($token)`; `app(KeyRing::class)->encrypter()|blindIndex()|reencrypt($payload)|isCurrent($payload)`; casts `Encrypted::class` (string) and `EncryptedArray::class` (array).
- `Problem::make(type, status, ?detail, ?title)->with([...])->toResponse()`, `Problem::fromException()`, `Problem::fromValidation()`; a new problem exception extends `BoxOfficeException`, implements `ProblemException` (`problemType()`), sets `$status`, and may override `extensions()`. Add its title to `lang/en/problems.php`.
- `BoxOfficeAbilities::name('refund_payment')` etc.; base request `holds($key)`; base policy `holds()`, `isPayer()`, `allowsOnParent()`.
- `Domains\DomainServiceProvider::$providers` is empty: add each domain provider when it gains routes or bindings.
- `PaymentFactory::status(PaymentStatus)`, `amount(int, string)`, `forPayer(Model)`; `CustomerFactory|ConsentFactory|MethodFactory|MethodSetupFactory::forPayer(Model)`; Pest helper `user()`.

## Group 3: Idempotency

### What shipped

- **Middleware** `Idempotency\Http\Middleware\RequireIdempotency`, alias `box-office.idempotent` (`RequireIdempotency::ALIAS`), registered by `Idempotency\IdempotencyServiceProvider` (added to `DomainServiceProvider::$providers`). Acts on `POST` and `DELETE` only. Missing header: 400 `idempotency_key_missing` while `box-office.idempotency.required`, else pass-through. Key not 1–255 visible ASCII (`[\x21-\x7E]`): 400 `idempotency_key_invalid`. Then `IdempotencyGuard` runs the request; a replay answers the stored status, `Content-Type`, `Location` and body plus `Idempotent-Replayed: true`. The first response is returned as the original object.
- **Core** `Idempotency\Services\IdempotencyGuard::run(string $actorKey, string $routeName, string $idempotencyKey, string $fingerprint, Closure(): IdempotentResponse $operation): IdempotentResponse` (reserve → run → complete or release; replay; throws `IdempotencyKeyReusedException` 422 / `IdempotencyInProgressException` 409). Shared by the middleware and, later, the MCP write tools. `Support\IdempotentResponse` (status, headers, body, replayed).
- **Context** `Idempotency\Services\IdempotencyContext`, bound `scoped`: `idempotencyKey()`, `requestKey()` (random when no key was sent), `markExecuting()`/`isExecuting()`, `recordResource(type, id)`/`resource()`, `begin()`, `reset()`.
- **Actions** (Keystone `Action`, event pairs, writes in `Tables::db()->transaction()`): `ReserveIdempotencyKeyAction(ReserveIdempotencyKeyData): IdempotencyKeyModel` (`insertOrIgnore` on unique `scope,key`, then reads the row; `wasRecentlyCreated` tells whether this call reserved it; `expires_at = now + retention_hours`), `CompleteIdempotencyKeyAction(IdempotencyKeyModel, CompleteIdempotencyKeyData): IdempotencyKeyModel`, `ReleaseIdempotencyKeyAction(IdempotencyKeyModel): void` (deletes), `PruneIdempotencyKeysAction(?CarbonInterface $now = null): int`. Events `IdempotencyKey{Reserving,Reserved,Completing,Completed,Releasing,Released}ActionEvent`, `IdempotencyKeys{Pruning,Pruned}ActionEvent`.
- **Support** `Support\Fingerprint::of(method, routeName, parameters, body, ?secret)` and `canonical(mixed)`; `Support\RequestKey::for(actor, route, key)`, `scope(actor, route)`, `random()`, `isValidIdempotencyKey()`; `Support\ActorKey::of(mixed $user)`.
- **Problems** `Idempotency\Exceptions\{IdempotencyKeyMissingException (400), IdempotencyKeyInvalidException (400), IdempotencyKeyReusedException (422), IdempotencyInProgressException (409, `Retry-After: 1`, extension `abandoned`)}`; title `idempotency_key_invalid` appended to `lang/en/problems.php`.
- **Tests** `tests/Unit/FingerprintTest.php` (framework-free), `tests/Feature/Idempotency/RequireIdempotencyTest.php` (throwaway routes `box-office.test.idempotency.*` behind `auth:api` + the middleware, handled by the fixture `Fixtures/IdempotencyProbeRequest`, a real package `Request` that counts executions), `tests/Feature/Idempotency/PruneIdempotencyKeysTest.php`. PHPStan (src) and Pint clean; the suite was not run by this group (parallel wave; the orchestrator runs it).

### Decisions (decided during build, pending owner review)

- **"Failed before execution"**: the package base `Http\Requests\Request` overrides `validateResolved()` to call `IdempotencyContext::markExecuting()` once authorization and validation passed (an override of `validateResolved` rather than `passedValidation`, so subclasses overriding `passedValidation` cannot lose it). The guard releases the key when the response is 401 or 403 (always: authorization failures never come from inside an action), or any other 4xx while not yet executing (validation, 404, ...). Everything else, including a domain-guard 422 raised by the action and any 5xx, is stored and replayed (Stripe). A route whose request does not extend the base request (a host route) should call `markExecuting()` itself, otherwise its own 4xx answers are released.
- **Exceptions thrown out of the operation** (MCP tools; HTTP exceptions are rendered before the middleware sees them): released when thrown before execution or when an authorization/authentication exception; otherwise the lock stays (abandoned → 409 until pruned), because the work may have reached the gateway.
- **Order of checks on a held key**: fingerprint first (422 `idempotency_key_reused`), then lock (409), then replay.
- **Abandoned lock** = `locked_at` older than `lock_seconds`; it answers 409 like a running one, with `abandoned: true` in the problem and the same `Retry-After: 1`.
- **Expired but unpruned keys** still count as held (replay / 409) until pruned; the record's `request_key` protects after pruning.
- **Prune** deletes rows with `expires_at <= now`, plus locked rows whose `locked_at` is older than `retention_hours` (in case retention was shortened after they were written).
- **Scope** = `sha256("{actor}:{route name}")`; **request key** = `sha256("{actor}:{route name}:{key}")`; **actor** = morph class + key, another `Authenticatable`'s class + identifier, or `guest` (shared by all guests: don't wrap guest routes). Unnamed routes use `"{METHOD} {uri}"` as the route name.
- **No key while `required` is off**: the request runs without idempotency and `IdempotencyContext::requestKey()` is a random sha256, so the record is simply created.
- **Fingerprint**: HMAC key is `app.key` (base64-decoded when `base64:`), method upper-cased, route parameters as the URL gave them (`originalParameters()`, never bound models), body = JSON body or form fields (no query string, no files); canonical JSON adds `JSON_PRESERVE_ZERO_FRACTION` so `1.0` and `1` differ. An empty JSON object and an empty list canonicalise alike (`[]`).
- **Stored headers**: `Content-Type` and `Location` only. **Resource**: actions call `IdempotencyContext::recordResource(type, public_id)`; the guard stores it in `resource_type`/`resource_id`.
- **Reserve** uses a query-builder `insertOrIgnore`, so the row's `creating/created` model events do not fire for it; the action events do.

### Deviations

- Touched files outside the group list: `src/Http/Requests/Request.php` (the `validateResolved()` hook), `src/Domains/DomainServiceProvider.php` (provider), `lang/en/problems.php` (one title), `tests/ArchTest.php` (the events rule now accepts action events, and action rules were added: actions final and extending Keystone `Action`, Data with rules, event pairs, writes in transactions).
- The `box-office:idempotency:prune` command and its hourly schedule (AC 15) are not built here, only the action; the commands group adds them.

### For later groups

- Wrap every mutating route with `RequireIdempotency::ALIAS` after the auth middleware (`['auth:api', 'box-office.idempotent']` or via the domain route group).
- Creating actions read `app(IdempotencyContext::class)->requestKey()` for `request_key` and look up an existing record by it before creating one (AC 16); call `recordResource('payment', $payment->public_id)`.
- MCP write tools: build `ActorKey::of($user)`, use the tool name as route name, `Fingerprint::of('POST', $toolName, [], $arguments-without-idempotency_key)`, and call `IdempotencyGuard::run(...)` with a closure that returns an `IdempotentResponse` (e.g. 200 + JSON of the tool result); the guard fills the context the same way. The tool should call `markExecuting()` once its own authorization and validation passed.
- The arch rule "every action dispatches a starting and a finished event" applies to all `Actions/*.php`; read actions (spec: no events) will need an exclusion list in `tests/ArchTest.php`.
