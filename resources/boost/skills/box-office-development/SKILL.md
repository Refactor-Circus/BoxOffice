---
name: box-office-development
description: >
  Configure and apply the BoxOffice package in Laravel applications: gateway-agnostic payments (Adyen, Fake) for registered payables, with idempotent JSON API and MCP tools, stored methods, webhooks, follow-ups and recovery.
license: MIT
metadata:
  author: Jay Fletcher
---

# BoxOffice

Use this skill when a Laravel application needs to take payments with `refactor-circus/box-office`: register what can be paid for, pay through a gateway's hosted fields, capture, void and refund, save methods, react to outcomes, or test without a gateway.

## Primary Goal

- apply the `refactor-circus/box-office` package's public API in the smallest correct way, without touching card data

## Workflow

### 1. Inspect the Laravel app context

- confirm `refactor-circus/box-office` is installed with its migrations and Keen's published (`vendor:publish --tag=keen-migrations`, `box-office-migrations`) and run; v0.1 needs Guardian 4 (`refactor-circus/guardian` `^4.0`), the release with action approvals
- check `config/box-office.php`: `default_gateway`, `gateways.adyen` credentials and webhook HMAC keys (from the environment, never committed), `payables`, `payers`, `encryption.key`
- check a queue worker and `schedule:run` run in production (`box-office:dispatch-pending` every five minutes)

### 2. Register a payable

```php
// config/box-office.php
'payables' => ['invoice' => App\Payments\InvoicePayable::class],
```

`InvoicePayable` implements `RefactorCircus\BoxOffice\Domains\Payable\Contracts\Payable`: `rules()`, `prepare(Payer, array): PreparedPayable` (lines with claim keys, a `Money` total), and the hooks `reserve`, `secured` (place the order, once), `captured`, `fail`, `cancel`, `refunded`, `claimConflictMessage`, `present`.

### 3. Pay

- The browser collects the card in the gateway's hosted fields or drop-in; the app posts the gateway's payload to `POST /box-office/payments` (`box-office.payments.store`) with an `Idempotency-Key` header, `payable_type`, `payable` and `payment_method.gateway_payload` (or `payment_method.stored` = `pm_...`).
- `201` with a payment in `succeeded`, `requires_capture`, `requires_action` (`next_action` for the client SDK, then `POST payments/{payment}/confirm`), `processing` or `unknown`; `402 payment_declined`; `503 gateway_unavailable` (retry with the same key).
- Merchant-initiated charges of a saved method: `BoxOffice::chargeOffSession(new ChargeOffSessionData(...))`.
- React to outcomes with listeners for `PaymentSucceededActionEvent`, `PaymentFailedActionEvent`, `RefundSucceededActionEvent`, `DisputeOpenedActionEvent`; run remote side effects as a `FollowUp` (`box-office.follow_ups.handlers`), never inside the payable's hooks.

### 4. Test without a gateway

```php
$fake = BoxOffice::fake();
$fake->authorizeReturns(GatewayResult::refused('05'));
$webhook = BoxOffice::fakeWebhook()->paymentAuthorised($payment->merchant_reference, $payment->money());
$this->call('POST', route('box-office.webhooks.receive', 'fake'), server: $webhook->server(), content: $webhook->body());
```

## Rules, References, and Templates

Read before executing:

- the package README: PCI DSS scope, Money, Idempotency, the payment lifecycle, webhooks, follow-ups, the recovery runbook, the HTTP API and MCP tools, approvals and abilities
- `openapi.json` for request and response shapes; regenerate it with `composer openapi:generate` after changing a route, request or resource

## Examples

- pay open invoices through Adyen Drop-in, capture manually on shipment, refund a line
- save a card with consent for a subscription and charge it each period with `chargeOffSession`
- push each succeeded payment to an ERP as a follow-up that checks the ERP's status before any resend

## Anti-patterns

- do not send or accept card numbers, CVCs or expiry fields on your server; keep `methods.card.server_side_encrypted_fields` off unless you accept SAQ A-EP
- do not use floats or decimals for amounts; use `Money` and `{value, currency}` in minor units
- do not retry a mutating call with a new `Idempotency-Key`; reuse the key, and never resend a payment that is `unknown`: resolve it (lookup, webhook, `box-office:recover`)
- do not write payment, capture or refund statuses yourself; they change only through BoxOffice's record actions
- do not authenticate the webhook routes or turn off `idempotency.required` and `authorization.enabled` in production
