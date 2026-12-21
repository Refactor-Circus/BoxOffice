# References

Carried from the draft spec (revision 2). The legacy app paths are requirements sources only.

## The legacy app files as requirements sources

The legacy app is `<legacy-app>`. Paths are relative to `app/Domains/Payment/` unless absolute. The legacy app is a source of requirements, not a contract (shape.md "Revision 2"). In the "Becomes" column, **P** means the package concept that meets the requirement and **S** means host glue (host-glue.md). "Improved" marks where the package departs from the legacy app on purpose.

### Gateway

| The legacy app file | Requirement it shows | Becomes |
| --- | --- | --- |
| `Contracts/PaymentGatewayContract.php` | A swappable gateway | P: `Gateway` + capability interfaces; improved: checked against Stripe and Braintree, adds capture, refund, retrieve, customers |
| `Data/GatewayPaymentResult.php` | Unknown vs refused vs accepted outcomes | P: `GatewayResult` (`outcome` enum incl. `unknown`, `not_sent`), `OperationResult` |
| `Services/AdyenPaymentGateway.php` | Adyen URL rules, result mapping, card-detail allow-list | P: `Drivers\Adyen\AdyenGateway`; improved: `Idempotency-Key` + transient retry, CIT/MIT mapping, multi-currency |
| `Support/AdyenEnvironment.php` | Live only in production | P: `Drivers\Adyen\AdyenEnvironment` |
| `Support/AdyenWebhookSignature.php` | Per-item HMAC | P: `Drivers\Adyen\AdyenNotificationParser` |
| `Support/AdyenRefusalMessage.php` | Shopper-safe refusal text | P: `Drivers\Adyen\AdyenRefusalMessages` (lang file, replaceable) |
| `Exceptions/PaymentGatewayUnavailableException.php` | Misconfiguration is not a decline | P: `GatewayUnavailableException` |
| `Services/LegacyPaymentGateway.php`, `Support/LegacyGatewayResult.php` | Void through a journal | P: `CancelPaymentAction` + idempotency; S: Core endpoint and its response shape |

### Payment and payable

| The legacy app file | Requirement it shows | Becomes |
| --- | --- | --- |
| `Actions/SubmitInvoicePaymentAction.php` | Key + fingerprint replay, payer lock, claims | P: `CreatePaymentAction`, `Idempotency` domain (improved: every mutating route); S: `InvoicePayable` |
| `Actions/SubmitCardCheckoutAction.php` | Pre-auth with manual capture, 3DS, consent | P: `CreatePaymentAction` with `capture_method: manual`; S: `OrderPayable` |
| `Actions/RecordInvoicePaymentResultAction.php`, `RecordCardCheckoutResultAction.php` | One shared terminal transition | P: `RecordPaymentResultAction` (improved: declared transition table, out-of-order safe) |
| `Actions/CompleteCardAuthenticationAction.php` | 3DS continuation | P: `ConfirmPaymentAction` with neutral `next_action` |
| `Actions/BuildCardEnhancedDataAction.php` | Level 2/3 data | P: `EnhancedData` + Adyen mapping; S: host line content (commodity code, surcharge) |
| `Actions/BuildInvoiceCheckoutAction.php`, `ListBillingInvoicesAction.php` | Listing payable items | P: `ListsPayables`; S: D365 query and wire shape |
| `Actions/ListPaymentEventsAction.php` | Provider history on a receipt | P: `GET payments/{payment}/events` |
| `Actions/ResolveBillingAddressAction.php` | Address on file | P: `BillingAddressResolver`; S: ERP implementation |
| `Actions/ExecuteLegacyPaymentAction.php` | Idempotent void with ownership | P: `CancelPaymentAction` + `CancelAuthorizer`; S: Core endpoint, ACH refusal |
| `Support/InvoicePaymentState.php` | Payment + delivery state in JSON meta | P: columns on `payments`, `follow_ups` (improved: no JSON state) |
| `Support/PaymentMoney.php` | Exact money | P: `Money`/`Currency` (improved: ISO 4217, any currency) |
| `Support/CardAuthenticationReturnUrl.php` | Safe return URL | P: return URL rules + allowed hosts (improved); S: `billing_reference` key |
| `Events/*`, 54 `PaymentGateway*Event` | Lifecycle events | P: action event pairs; not ported |
| `Models/PaymentGatewayModel.php`, `PaymentGatewayTransactionModel.php` | Gateway rows, transactions | not ported (configured gateways, D-3) |
| `<legacy-app>/app/Domains/Cart/Models/InvoicePaymentModel.php`, `Cart/Data/InvoicePaymentMeta.php` | Payment record | P: `PaymentModel`; S: import |

### Methods

| The legacy app file | Requirement it shows | Becomes |
| --- | --- | --- |
| `Models/PaymentGatewayCustomerModel.php` | Stored methods scoped to a merchant | P: `MethodModel` + `CustomerModel` (improved: token encrypted, blind index) |
| `Actions/StoreCardAction.php`, `RecordCardVerificationResultAction.php`, `RecordBillingTokenRequestAction.php` | Zero-amount verification with 3DS | P: `SetupMethodAction`, `RecordMethodSetupResultAction` |
| `Actions/StoreBankAccountAction.php`, `Support/BankAccountRules.php` | ACH method, routing checksum | P: setup via gateway component (improved); raw entry opt-in; `RoutingNumber` |
| `Actions/RecordCardConsentAction.php` | Consent ledger | P: `RecordConsentAction` (improved: agreement type, IP, user agent) |
| `Actions/DeleteCardAction.php`, `DeleteBankAccountAction.php` | Removal, disable token | P: `DeleteMethodAction` + `MethodRemovalGuard`; S: keep-one-card rule |
| `Support/BankAccountCipher.php` | Dedicated encryption key | P: `box-office.encryption.*` (improved: rotation); S: decrypt the legacy app last-four on import |
| `Support/CardDetails.php`, `PaymentMethodPresenter.php` | Expiry and display | P: `CardExpiry`, `MethodResource` |

### Webhooks

| The legacy app file | Requirement it shows | Becomes |
| --- | --- | --- |
| `Http/Requests/ReceiveAdyenWebhookRequest.php`, `Actions/RecordAdyenWebhookEventsAction.php`, `Jobs/ProcessAdyenWebhookEventJob.php` | Verify, store, queue id only | P: `Webhook` domain (improved: raw payload, replay, retention) |
| `Actions/ReconcileAdyenAuthorisationAction.php` | Match by reference, mismatch/conflict | P: `ProcessGatewayEventAction` |
| `Http/Requests/ReceiveAdyenTokenWebhookRequest.php`, `Actions/ReconcileBillingTokensAction.php` | Token lifecycle | P: `ApplyTokenEventAction` (improved: one inbox) |

### Follow-ups, recovery, console

| The legacy app file | Requirement it shows | Becomes |
| --- | --- | --- |
| `Listeners/DispatchInvoicePaymentFollowUpsListener.php`, `Jobs/PushInvoicePaymentToHubJob.php`, `Jobs/SendInvoicePaymentReceiptJob.php` | Leased side effects | P: `FollowUp` domain; S: `erp-ach`, `erp-order`, `receipt` handlers |
| `Notifications/InvoicePaymentReceivedNotification.php` | Receipt | P: `ReceiptData` on events (improved: host renders); S: notification |
| `Actions/ReconcileInvoicePaymentDeliveryAction.php`, `Services/BillingHubStatusClient.php` | Remote status lookup | P: `ChecksStatus`; S: hub client |
| `Actions/ExpireInvoicePaymentDeliveriesAction.php`, `ReportInvoicePaymentIssuesAction.php` | Leases and issue reports | P: `ExpireFollowUpLeasesAction`, `ReportPaymentIssuesAction` |
| `Actions/RecoverPaymentAction.php`, `Console/Commands/*` | Evidence-gated recovery, inspection | P: `Recovery` domain, `payments:*` |
| `Actions/ReleaseSettledInvoiceClaimsAction.php` | (no-op) | not ported |

### HTTP, wiring, flags, migrations, tests

| The legacy app | Becomes |
| --- | --- |
| `routes.php`, `routes/mirror.php`, `admin.php`, `Http/*` | P: domain routes, `BoxOffice::routes()`; S: `billing/*`, admin mirror, Core mount, `AuthenticateCoreBilling` |
| `config.php` | P: `config/box-office.php`; S: values |
| `Features/*` (18 Pennant) | S (D-1: no Pennant) |
| `<legacy-app>/database/core/migrations/*payment*`, `*adyen*`, `*billing*`, `*card_checkout*`, `*legacy_payment*` | P: new schema (spec "Data model"); S: import mapping |
| `<legacy-app>/tests/Core/Feature/Payment/*`, `tests/Unit/Payment/PaymentMoneyTest.php` | Scenario inventory for spec AC 72–73; no 1:1 port is required |

## Sibling package files used as patterns

All under the packages workspace, read only.

- `Guardian--2026-12-18-1224-action-approvals/docs/agent/specs/2026-12-18-1224-action-approvals/shape.md`: the Approval domain (definitions, `Approvals` entry point, tool concern with `approval_id`/`approval_code`, `403 approval_required` RFC 9457 problem, `box-office.guardian.enabled` flag pattern); also the "Revision 2" and "Industry standards" layout.
- `Atrium/docs/agent/specs/2026-12-09-2222-atrium-v3-move-to-keystone-3-keen-3-and/`: spec folder layout.
- `Tarmac/README.md`, `Tarmac/config/tarmac.php`, `Tarmac/src/TarmacServiceProvider.php`, `Tarmac/src/Support/Authorization/TarmacAbilities.php`: README sections, config banners and switches, `Keen::authorizeHistory()`, abilities.
- `Spotlight/README.md` ("events"): host-named event classes.
- `Polycart/README.md`: `ConvertCartAction`, alias maps (pattern for `box-office.payers`).
- `Impex/src/Domains/Channel/Contracts/SignatureValidator.php`, `Impex/README.md` §Channels: why webhooks stay in the package; outbound forwarding recipe.
- `Keystone/src/{Actions/Action.php, Authorization/Abilities.php, Database/Tables.php, Mcp/Server.php, Mcp/Tool.php, Packages/PackageRegistry.php, Support/ServiceProvider.php, Testing/Arch.php}`: base classes.
- `Standards/standards/**`: see standards.md (notably `architecture/dependencies.md`).

## External references

Cited in shape.md "Industry standards":

- PCI SSC document library (PCI DSS v4.0.1, SAQ A, SAQ A-EP): https://www.pcisecuritystandards.org/document_library/
- PCI SSC FAQ on the new SAQ A eligibility criterion: https://blog.pcisecuritystandards.org/faq-clarifies-new-saq-a-eligibility-criteria-for-e-commerce-merchants
- Adyen, SAQ A eligibility: https://docs.adyen.com/development-resources/pci-dss-compliance-guide/saq-a-eligibility
- Stripe, Idempotent requests: https://docs.stripe.com/api/idempotent_requests
- IETF, The Idempotency-Key HTTP Header Field (draft): https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/
- Adyen, API idempotency: https://docs.adyen.com/development-resources/api-idempotency
- Stripe, Payment Intents and Setup Intents lifecycle: https://docs.stripe.com/payments/paymentintents/lifecycle
- Adyen, Handle webhook events: https://docs.adyen.com/development-resources/webhooks/handle-webhook-events
- Adyen, Verify HMAC signatures: https://docs.adyen.com/development-resources/webhooks/secure-webhooks/verify-hmac-signatures
- Standard Webhooks specification: https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
- Adyen, choosing the recurring processing model: https://help.adyen.com/knowledge/ecommerce-integrations/tokenization/how-to-choose-recurring-processing-model
- Commission Delegated Regulation (EU) 2018/389 (PSD2 RTS on SCA); EMVCo EMV 3-D Secure; ISO 4217; RFC 9457.

## The host app files touched by the glue

- `<host-app>/app/Domains/Invoice/Data/PaymentData.php`, `app/Domains/Invoice/Atrium/OrganizationInvoiceTab.php`: invoice reads beside `InvoicePayable`.
- `<host-app>/app/Models/D365/*`: invoice replica models that `InvoicePayable` queries.

## Upstream: Guardian action approvals (unmerged)

- `../Guardian--2026-12-18-1224-action-approvals` (branch `ring-master/2026-12-18-1224-action-approvals`): README "Action approvals"; `src/Facades/Approvals.php` (`define()`, `run()`); `src/Domains/Approval/Contracts/ApprovalDefinition.php`; `src/Domains/Approval/Data/ApprovalAnswer.php` (`fromRequest()`, `fromArray()`, `rules()`); `src/Domains/Approval/Mcp/Concerns/RequiresApproval.php` (`approvalSchema()`, `withApproval()`); `ApprovalException` renders RFC 9457 (`approval_required` 403). `Approvals::run()` must not be called inside a DB transaction.

## Sibling patterns used in the build

- `Polycart`: `tests/ArchTest.php` (Arch rules, parity), `tests/TestCase.php` (Passport keys, Keen migrations), `tests/Pest.php` (`mcpTool()`), `src/PolycartServiceProvider.php` (`Keen::authorizeHistory`).
- `Callsheet`: scaffold and tooling commits (this package's first two commits mirror them).
