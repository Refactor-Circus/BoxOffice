import { AtriumIntegrationError, useAtriumIntegration, type AtriumIntegrationClient } from '@refactor-circus/atrium'
import type { components, operations } from '../../../client/src/schema'

/*
 * Shared pieces of BoxOffice's screens and widgets: the payload types from
 * the package's generated `client/src/schema.d.ts`, the client, and the
 * display rules (money in minor units, status badges, paths), the
 * `Idempotency-Key` every write sends and the RFC 9457 problems BoxOffice
 * and Guardian answer with.
 */

type Schemas = components['schemas']

export type BoxOfficeClient = AtriumIntegrationClient<'box-office'>
export type BoxOfficeMoney = Schemas['Money']
export type BoxOfficePayment = Schemas['PaymentResource']
export type BoxOfficeLine = Schemas['PaymentLineResource']
export type BoxOfficeCapture = Schemas['CaptureResource']
export type BoxOfficeRefund = Schemas['RefundResource']
export type BoxOfficeDispute = Schemas['DisputeResource']
export type BoxOfficeMethod = Schemas['MethodResource']
export type BoxOfficeGatewayEvent = Schemas['GatewayEventResource']
export type BoxOfficePaymentEvent = Schemas['PaymentEventResource']
export type BoxOfficeFollowUp = Schemas['FollowUpResource']
export type BoxOfficeRecovery = Schemas['RecoveryResource']
export type BoxOfficeApproval = Schemas['ApprovalProblem']['approval'] & object
export type BoxOfficeRefundReason = Schemas['RefundReason']

/** `payments.index`'s query parameters. */
export type BoxOfficePaymentsQuery = NonNullable<operations['box-office.payments.index']['parameters']['query']>

/** `methods.index`'s query parameters. */
export type BoxOfficeMethodsQuery = NonNullable<operations['box-office.methods.index']['parameters']['query']>

/** `gateway-events.index`'s query parameters. */
export type BoxOfficeGatewayEventsQuery = NonNullable<operations['box-office.gateway-events.index']['parameters']['query']>

/** `follow-ups.index`'s query parameters. */
export type BoxOfficeFollowUpsQuery = NonNullable<operations['box-office.follow-ups.index']['parameters']['query']>

/** `recoveries.index`'s query parameters. */
export type BoxOfficeRecoveriesQuery = NonNullable<operations['box-office.recoveries.index']['parameters']['query']>

/** The statuses, states and outcomes BoxOffice's lists filter by, in the API's order. */
export const BOX_OFFICE_PAYMENT_STATUSES = ['requires_payment_method', 'requires_action', 'processing', 'requires_capture', 'succeeded', 'canceled', 'failed', 'unknown'] as const satisfies readonly Schemas['PaymentStatus'][]
export const BOX_OFFICE_EVENT_STATUSES = ['pending', 'processed', 'ignored', 'mismatch', 'unmatched', 'failed', 'unsupported', 'requires_reconciliation'] as const satisfies readonly Schemas['EventStatus'][]
export const BOX_OFFICE_EVENT_CATEGORIES = ['payment', 'capture', 'cancel', 'refund', 'dispute', 'token', 'other'] as const satisfies readonly Schemas['EventCategory'][]
export const BOX_OFFICE_FOLLOW_UP_STATES = ['pending', 'sending', 'delivered', 'unknown', 'failed'] as const satisfies readonly Schemas['FollowUpState'][]
export const BOX_OFFICE_RECOVERY_OUTCOMES = ['previewed', 'refused', 'applied', 'not_applied'] as const satisfies readonly Schemas['RecoveryOutcome'][]
export const BOX_OFFICE_REFUND_REASONS = ['duplicate', 'fraudulent', 'requested_by_customer', 'other'] as const satisfies readonly BoxOfficeRefundReason[]

/** The gateway events a replay may process again without `force`. */
export const BOX_OFFICE_REPLAYABLE = ['failed', 'unmatched', 'mismatch'] as const

/** A length-aware page, as every BoxOffice index answers. */
export interface BoxOfficePage<T> {
  data: T[]
  meta: { current_page: number, last_page: number, per_page: number, total: number }
}

/** How many rows a list screen asks for. */
export const BOX_OFFICE_PAGE_SIZE = 25

/** How many rows a widget asks for, and shows. */
export const BOX_OFFICE_WIDGET_SIZE = 5

/**
 * The BoxOffice client, signed by the app's auth adapter; null while the
 * integration is not active (the page then shows as unavailable).
 */
export function useBoxOffice(): BoxOfficeClient | null {
  return useAtriumIntegration('box-office').client
}

/** The layer path of a payment's page. */
export function boxOfficePaymentPath(id: string): string {
  return `/box-office/payments/${encodeURIComponent(id)}`
}

/** The data of an `openapi-fetch` answer, or an `AtriumIntegrationError` carrying its status and body. */
export function boxOfficeData<T>(result: { data?: unknown, error?: unknown, response: Response }): T {
  if (!result.response.ok) {
    throw new AtriumIntegrationError(result.response.status, result.error)
  }

  return result.data as T
}

/** A value the generated schema types too narrowly, sent as BoxOffice validates it. */
export function boxOfficeLoosely<T>(value: unknown): T {
  return value as T
}

/** How many minor units a currency's major unit holds, as a power of ten (2 for USD, 0 for JPY, 3 for KWD). */
export function boxOfficeCurrencyDigits(currency: string): number {
  try {
    return new Intl.NumberFormat('en', { style: 'currency', currency }).resolvedOptions().maximumFractionDigits ?? 2
  } catch {
    return 2
  }
}

/** An amount in minor units, in the locale's currency format (`{ value: 1250, currency: 'USD' }` → "$12.50"). */
export function boxOfficeMoney(money: BoxOfficeMoney | null | undefined, locale: string): string {
  if (!money) {
    return ''
  }

  const digits = boxOfficeCurrencyDigits(money.currency)

  try {
    return new Intl.NumberFormat(locale, { style: 'currency', currency: money.currency }).format(money.value / 10 ** digits)
  } catch {
    return `${(money.value / 10 ** digits).toFixed(digits)} ${money.currency}`
  }
}

/** An amount in minor units as the decimal a form field shows (1250 USD → "12.50"). */
export function boxOfficeDecimal(money: BoxOfficeMoney): string {
  const digits = boxOfficeCurrencyDigits(money.currency)

  return (money.value / 10 ** digits).toFixed(digits)
}

/**
 * A form's decimal amount in the currency's minor units ("12.5" USD →
 * 1250), or null when it is not a positive amount with at most the
 * currency's decimals. Read as text, so no float rounding creeps in.
 */
export function boxOfficeMinorUnits(input: string, currency: string): number | null {
  const digits = boxOfficeCurrencyDigits(currency)
  const match = /^(\d+)(?:\.(\d*))?$/.exec(input.trim())

  if (!match || (match[2] ?? '').length > digits) {
    return null
  }

  const value = Number(match[1]!) * 10 ** digits + Number((match[2] ?? '').padEnd(digits, '0') || '0')

  return Number.isSafeInteger(value) && value > 0 ? value : null
}

/** A timestamp in the locale's medium date and short time, or '' when there is none. */
export function boxOfficeDate(at: string | null | undefined, locale: string): string {
  return at ? new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(at)) : ''
}

/** What a status badge belongs to: each has its own words and colours. */
export type BoxOfficeStatusKind = 'payment' | 'capture' | 'refund' | 'dispute' | 'event' | 'follow_up' | 'recovery' | 'method'

export type BoxOfficeBadgeColor = 'success' | 'info' | 'warning' | 'error' | 'neutral'

const STATUS_COLORS: Record<BoxOfficeStatusKind, Record<string, BoxOfficeBadgeColor>> = {
  payment: { requires_payment_method: 'neutral', requires_action: 'warning', processing: 'info', requires_capture: 'warning', succeeded: 'success', canceled: 'neutral', failed: 'error', unknown: 'warning' },
  capture: { pending: 'info', succeeded: 'success', failed: 'error', unknown: 'warning' },
  refund: { pending: 'info', succeeded: 'success', failed: 'error', canceled: 'neutral', unknown: 'warning' },
  dispute: { needs_response: 'error', under_review: 'warning', won: 'success', lost: 'error', accepted: 'neutral' },
  event: { pending: 'info', processed: 'success', ignored: 'neutral', mismatch: 'warning', unmatched: 'warning', failed: 'error', unsupported: 'neutral', requires_reconciliation: 'warning' },
  follow_up: { pending: 'info', sending: 'info', delivered: 'success', unknown: 'warning', failed: 'error' },
  recovery: { previewed: 'info', refused: 'warning', applied: 'success', not_applied: 'neutral' },
  method: { active: 'success', disabled: 'neutral' }
}

/**
 * The colour of a status badge. The badge always carries the status as
 * text too (WCAG 1.4.1), so colour is never the only signal.
 */
export function boxOfficeStatusColor(kind: BoxOfficeStatusKind, status: string | null): BoxOfficeBadgeColor {
  return status === null ? 'neutral' : STATUS_COLORS[kind][status] ?? 'neutral'
}

/** The locale key naming a status. */
export function boxOfficeStatusKey(kind: BoxOfficeStatusKind, status: string | null): string {
  return `box-office.status.${kind}.${status ?? 'none'}`
}

/** Whether a payment can still be voided, as `CancelPaymentAction` decides it (a processing one depends on its gateway). */
export function boxOfficeVoidable(payment: Pick<BoxOfficePayment, 'status' | 'amount_captured'>): boolean {
  return payment.status === 'requires_payment_method'
    || payment.status === 'requires_action'
    || (payment.status === 'requires_capture' && payment.amount_captured.value === 0)
}

/** What of a payment's captured funds is left to refund. */
export function boxOfficeRefundable(payment: Pick<BoxOfficePayment, 'amount_captured' | 'amount_refunded'>): BoxOfficeMoney {
  return { value: Math.max(0, payment.amount_captured.value - payment.amount_refunded.value), currency: payment.amount_captured.currency }
}

/** A fresh `Idempotency-Key`: one per write, reused when the write is answered with an approval. */
export function boxOfficeIdempotencyKey(): string {
  return globalThis.crypto.randomUUID()
}

/** An RFC 9457 problem as BoxOffice and Guardian answer it, with the members the module reads. */
export interface BoxOfficeProblem {
  /** The problem's code: the last part of its URN (`approval_required`), else its `code` */
  code: string | null
  title: string | null
  detail: string | null
  /** Validation messages by field */
  errors: Record<string, string[]>
  /** Guardian's approval, on an `approval_*` problem */
  approval: BoxOfficeApproval | null
}

/** The problem in an error body (`openapi-fetch`'s `error`), whatever shape it has. */
export function boxOfficeProblem(body: unknown): BoxOfficeProblem {
  const problem = (typeof body === 'object' && body !== null ? body : {}) as Record<string, unknown>
  const type = typeof problem.type === 'string' ? problem.type : null
  const code = typeof problem.code === 'string' ? problem.code : type?.split(':').at(-1) ?? null
  const text = (value: unknown): string | null => typeof value === 'string' && value !== '' ? value : null
  const errors = typeof problem.errors === 'object' && problem.errors !== null ? problem.errors as Record<string, string[]> : {}
  const approval = typeof problem.approval === 'object' && problem.approval !== null ? problem.approval as BoxOfficeApproval : null

  return {
    code,
    title: text(problem.title),
    detail: text(problem.detail) ?? text(problem.message),
    errors,
    approval
  }
}

/** The approval problems Guardian answers a submitted code or a resend with, shown as an alert in the dialog. */
export const BOX_OFFICE_APPROVAL_FAILURES = ['approval_invalid', 'approval_expired', 'approval_rate_limited', 'approval_unavailable'] as const

/** The first error of `field`, or of any of its entries (`amount.value` for `amount`). */
export function boxOfficeFieldError(errors: Record<string, string[]>, field: string): string | undefined {
  const exact = errors[field]?.[0]

  if (exact) {
    return exact
  }

  return Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1]?.[0]
}
