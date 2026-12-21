# Standards for Atrium module, TypeScript client, Keen 4

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | `GET follow-ups`, `GET recoveries`; Keen's history route in the package group |
| http/request-persist | vendor/refactor-circus/standards/standards/http/request-persist.md | refactor-circus/standards@dev-main | New controllers only `return $request->persist();` |
| http/resources | vendor/refactor-circus/standards/standards/http/resources.md | refactor-circus/standards@dev-main | `FollowUpResource`, `RecoveryResource` with `schema()` |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | `box-office.operations.view` |
| actions/actions-events | vendor/refactor-circus/standards/standards/actions/actions-events.md | refactor-circus/standards@dev-main | Read actions; gateway calls outside transactions |
| data/data-objects | vendor/refactor-circus/standards/standards/data/data-objects.md | refactor-circus/standards@dev-main | `ListFollowUpsData`, `ListRecoveriesData` |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Keen 4; Atrium through `extra.atrium` only |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | `keen` section, strict booleans |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Feature tests; packaging checks |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | Keen confinement; no Atrium class in `src/` |
