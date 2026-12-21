import type { components } from '../../client/src/schema'
import type { AtriumIntegrationScreenData } from '@refactor-circus/atrium'
import type { PackageCall } from '@refactor-circus/atrium/testing'

/*
 * BoxOffice payloads for the screen and widget suites, each typed with
 * `satisfies` against the `components` of BoxOffice's generated schema.
 */

type Schemas = components['schemas']

export const PAYMENT_ID = 'pay_01jpayment0000000000000001'
export const METHOD_ID = 'pm_01jmethod00000000000000001'
export const EVENT_ID = 'evt_01jevent000000000000000001'
export const APPROVAL_ID = '01japproval0000000000000001'

const at = '2026-12-01T10:00:00+00:00'

const usd = (value: number) => ({ value, currency: 'USD' })

export const payment = {
  id: PAYMENT_ID,
  merchant_reference: 'ORDER-1001',
  status: 'requires_capture',
  payable_type: 'order',
  amount: usd(12500),
  amount_capturable: usd(12500),
  amount_captured: usd(0),
  amount_refunded: usd(0),
  amount_disputed: usd(0),
  capture_method: 'manual',
  setup_future_usage: 'none',
  initiator: 'customer',
  stored_credential_usage: 'none',
  agreement: null,
  gateway: 'fake',
  reference: 'PSP-1',
  method: { id: METHOD_ID, type: 'card', brand: 'visa', last_four: '4242', expiry_month: 12, expiry_year: 2030 },
  next_action: null,
  failure: null,
  lines: [
    { key: 'line-1', description: 'Lever set', quantity: 2, amount: usd(12500), display: {} }
  ],
  captures: [],
  refunds: [],
  disputes: [],
  succeeded_at: null,
  canceled_at: null,
  failed_at: null,
  created_at: at,
  updated_at: at
} satisfies Schemas['PaymentResource']

/** The payment once fully captured, with a refund and a dispute. */
export const capturedPayment = {
  ...payment,
  status: 'succeeded',
  amount_capturable: usd(0),
  amount_captured: usd(12500),
  amount_refunded: usd(2500),
  amount_disputed: usd(1000),
  captures: [
    { id: 'cap_1', payment_id: PAYMENT_ID, origin: 'package', amount: usd(12500), final: true, status: 'succeeded', reference: 'PSP-C1', failure_code: null, created_at: at, updated_at: at }
  ],
  refunds: [
    { id: 're_1', payment_id: PAYMENT_ID, origin: 'package', amount: usd(2500), reason: 'requested_by_customer', status: 'pending', reference: null, failure_code: null, metadata: null, created_at: at, updated_at: at }
  ],
  disputes: [
    { id: 'dp_1', payment_id: PAYMENT_ID, reference: 'PSP-D1', amount: usd(1000), reason: 'fraud', status: 'needs_response', evidence_due_by: at, opened_at: at, closed_at: null, created_at: at, updated_at: at }
  ]
} satisfies Schemas['PaymentResource']

export const paymentEvent = {
  id: EVENT_ID,
  category: 'payment',
  type: 'AUTHORISATION',
  success: true,
  amount: usd(12500),
  reference: 'PSP-1',
  status: 'processed',
  error_code: null,
  occurred_at: at,
  processed_at: at
} satisfies Schemas['PaymentEventResource']

export const method = {
  id: METHOD_ID,
  type: 'card',
  brand: 'visa',
  last_four: '4242',
  expiry_month: 3,
  expiry_year: 2030,
  funding: 'credit',
  issuer_country: 'US',
  bank_name: null,
  account_type: null,
  network_token: false,
  agreement: 'card_on_file',
  label: null,
  gateway: 'fake',
  disabled: false,
  created_at: at
} satisfies Schemas['MethodResource']

export const gatewayEvent = {
  id: EVENT_ID,
  gateway: 'adyen',
  merchant_account: 'Main',
  environment: 'test',
  category: 'payment',
  type: 'AUTHORISATION',
  status: 'failed',
  error_code: 'handler_failed',
  reference: 'PSP-1',
  original_reference: null,
  merchant_reference: 'ORDER-1001',
  success: true,
  amount: usd(12500),
  attempts: 3,
  payload_pruned: false,
  occurred_at: at,
  processed_at: null,
  created_at: at,
  updated_at: at
} satisfies Schemas['GatewayEventResource']

export const followUp = {
  payment: PAYMENT_ID,
  name: 'erp-invoice',
  state: 'unknown',
  attempts: 2,
  attempted_at: at,
  lease_expires_at: null,
  error_code: 'timeout',
  receipt: null,
  received_at: null,
  reconciliation: 'not_found',
  remote_delivery_state: null,
  remote_processor_state: null,
  checked_at: at,
  status_next_at: null,
  created_at: at,
  updated_at: at
} satisfies Schemas['FollowUpResource']

export const recovery = {
  payment: PAYMENT_ID,
  subject_type: 'payment',
  subject_id: PAYMENT_ID,
  operation: 'payment.absent',
  actor: 'ops@example.com',
  evidence: 'Checked the gateway dashboard.',
  outcome: 'applied',
  previous_state: { status: 'unknown' },
  gateway_view: null,
  keys: null,
  created_at: at
} satisfies Schemas['RecoveryResource']

/** Guardian's `approval_required` problem for a write. */
export function approvalRequired(action = 'box-office.payment.capture', overrides: Partial<NonNullable<Schemas['ApprovalProblem']['approval']>> = {}) {
  return {
    type: 'urn:guardian:problem:approval_required',
    title: 'Approval required',
    status: 403,
    detail: 'This action needs your approval.',
    code: 'approval_required',
    approval: {
      id: APPROVAL_ID,
      action,
      status: 'pending',
      method: 'email',
      methods: ['email'],
      destination: 'j***@example.com',
      expires_at: '2026-12-01T10:10:00+00:00',
      title: 'Capture $125.00 of ORDER-1001',
      summary: { Amount: '$125.00', Payable: 'order ORDER-1001' },
      ...overrides
    }
  } satisfies Schemas['ApprovalProblem']
}

/** One of Guardian's other approval problems (`approval_invalid`, …). */
export function approvalProblem(code: string, detail: string, status = 422) {
  return { type: `urn:guardian:problem:${code}`, title: code, status, detail, code }
}

/** A validation problem with `errors` by field. */
export function validationProblem(errors: Record<string, string[]>) {
  return { type: 'urn:box-office:problem:validation_error', title: 'The given data was invalid.', status: 422, errors }
}

/** A length-aware page, as every BoxOffice index answers. */
export function page<T>(data: T[], total = data.length, perPage = 25) {
  return {
    data,
    links: { first: null, last: null, prev: null, next: null },
    meta: { current_page: 1, from: data.length > 0 ? 1 : null, last_page: Math.max(1, Math.ceil(total / perPage)), path: '/', per_page: perPage, to: data.length, total }
  }
}

/** An `atrium.screens.show` payload with no extensions. */
export function screenPayload(key: string, kind: 'list' | 'detail', path: string, record: string | null = null): AtriumIntegrationScreenData {
  return { key, kind, path, subject_type: null, record, open_tab: 'overview', tabs: [], sections: {}, rows: {} } as AtriumIntegrationScreenData
}

/** The calls `calls` holds for a method and a route template. */
export function requests(calls: readonly PackageCall[], method: string, route: string): PackageCall[] {
  return calls.filter(call => call.method === method && call.route === route)
}
