# References

| Location | Relevance | Pattern to borrow |
|---|---|---|
| `../Callsheet--2026-12-18-1407-callsheet-surfaces-atrium-openapi-typesc/atrium/` | Suite Atrium module | `package.json` pins, `vite.config.ts` `atriumModule()`, `src/atrium.ts` (`defineAtriumModule`, screens, widgets, "Not ported" header), `src/routes.ts`, `src/env.d.ts` paths augmentation, `components/callsheet.ts` helpers, widgets via `useIntegrationQuery`, `test/*` (accessibility, integration, `mockPackageApi`) |
| `../Callsheet--…/client/`, `bin/client-stamp.php` | Generated client | package layout, `createCallsheetClient`, stamp |
| `../Callsheet--…/tests/Feature/AtriumModuleTest.php`, `tests/Feature/OpenApiTest.php` | Packaging checks | build hash recomputation, `extra.atrium`, client staleness |
| `../Callsheet--…/.github/workflows/tests.yml` | CI | `client` and `ui` jobs |
| `../Guardian--2026-12-18-1224-action-approvals/atrium/src/components/security/SecurityApprovals.vue` | Approvals UI | how an approval's title/summary/method/destination are shown |
| Guardian README "Action approvals" | HTTP contract | `approval_required` 403 problem, answer fields `approval_id`, `approval_code`, `resend` |
| `../Keen--2026-12-18-1750-history-is-opt-in-per-package/UPGRADE.md` "Upgrading to 4.0" | Keen 4 | flags, `historyRoutes()`, `historyTools()` in `createContext()`, `redactFor()` |
| `src/Domains/Webhook/{Actions/ListGatewayEventsAction,Data/ListGatewayEventsData,Http/Requests/IndexGatewayEventsRequest,Resources/GatewayEventResource}.php` | Index template | read action, filters, paginated resource |
| `workbench/app/OpenApi/BoxOfficeOpenApi.php` | Document | `RESOURCES`, `SUCCESS`, request body fixes |
