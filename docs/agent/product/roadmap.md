# BoxOffice roadmap

## v0.1 (this release)

Gateway-agnostic payments: intents, capture, void, refund and disputes through the Adyen and Fake drivers; idempotent JSON API with `openapi.json`; stored methods with a consent ledger; verified webhooks; follow-ups and evidence-based recovery; MCP tools gated by Guardian approvals; Keen history.

## v0.2

- **Guardian release pin.** Require the tagged Guardian release that ships action approvals instead of the local checkout of its branch, and drop the `PENDING` entry in `bin/composer-local.php`.
- **Atrium module.** A JavaScript-only Atrium module (payments, a payment with its captures, refunds and disputes, methods, the webhook inbox), declared under `extra.atrium`, as Polycart and Tarmac ship theirs. v0.1 has none and no `extra.atrium`.
- **TypeScript client.** `@refactor-circus/box-office-client`, generated from `openapi.json` with openapi-typescript and openapi-fetch, in `client/`, with `composer client:generate` and a CI job that fails on drift (v0.1's `composer openapi:generate` exports the document only).

## Then

- **Settlement reconciliation and payouts**, built on `captures.settled_at` and `refunds.settled_at`: import the gateway's settlement reports, mark operations settled, and report payouts and their fees.
- **Dispute evidence** submission and defence deadlines through the driver.
- **More drivers** (Stripe first), each passing the conformance suite.
- A sandbox smoke test of the Adyen paths v0.1 verifies only against faked HTTP (sessions, disputes, token webhooks, raw ACH), and a MySQL concurrency test of the lock order.

Not planned: subscription scheduling, payment links and marketplace splits stay out of scope until a host needs them.
