import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { DOMWrapper, type VueWrapper } from '@vue/test-utils'
import PaymentPage from '../src/pages/payments/[payment].vue'
import { clearAtriumData, expectAccessible, findInput, mockAtriumApi, mockPackageApi, mountIntegration, reply, resetPackageApis, settle, type PackageCall, type PackageReply } from '@refactor-circus/atrium/testing'
import { APPROVAL_ID, PAYMENT_ID, approvalProblem, approvalRequired, capturedPayment, page, payment, requests, screenPayload } from './data'

/*
 * Guardian's approval flow (AC 20, B-6), through a capture: a write
 * answered `403 urn:guardian:problem:approval_required` opens a dialog with
 * the approval's title, summary, where the code went and its expiry, and a
 * labelled code field. Submitting sends the same body and Idempotency-Key
 * with `approval_id` and `approval_code`; "Send a new code" sends
 * `approval_id` and `resend: true`; `approval_invalid`, `approval_expired`,
 * `approval_rate_limited` and `approval_unavailable` show their detail in
 * an alert. The dialog is a portal: it renders in the document's body.
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

let mounted: VueWrapper | null = null

/** Answers each capture with the next of `answers` (the last one repeats). */
function boxOffice(...answers: (PackageReply | object)[]): PackageCall[] {
  let sent = 0

  return mockPackageApi('box-office', {
    'GET /payments/{payment}': { data: payment },
    'GET /payments/{payment}/events': page([]),
    'GET /follow-ups': page([]),
    'GET /recoveries': page([]),
    'POST /payments/{payment}/captures': () => answers[Math.min(sent++, answers.length - 1)] as PackageReply
  })
}

async function mountPage(): Promise<VueWrapper> {
  mounted = await mountIntegration(PaymentPage, 'box-office', { route: { path: `/box-office/payments/${PAYMENT_ID}` }, attachTo: document.body }) as unknown as VueWrapper
  await settle()

  return mounted
}

function body(): DOMWrapper<Element> {
  return new DOMWrapper(document.body)
}

function dialog(): DOMWrapper<Element> {
  return body().find('[data-testid="box-office-approval"]')
}

async function capture(wrapper: VueWrapper): Promise<void> {
  await wrapper.find('[data-testid="box-office-capture-form"]').trigger('submit')
  await settle()
}

async function enterCode(code: string): Promise<void> {
  await findInput(body(), 'box-office-approval-code').setValue(code)
  await body().find('[data-testid="box-office-approval-form"]').trigger('submit')
  await settle()
}

const captured = { data: capturedPayment.captures[0]! }

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
  api.mockResolvedValue({ data: screenPayload('box-office.payment', 'detail', '/box-office/payments/:payment', PAYMENT_ID) })
})

afterEach(() => {
  mounted?.unmount()
  mounted = null
  resetPackageApis()
})

describe('an approval_required answer', () => {
  it('opens the dialog with the approval\'s title, summary, destination and expiry', async () => {
    boxOffice(reply(403, approvalRequired()))
    const wrapper = await mountPage()

    await capture(wrapper)

    expect(dialog().exists()).toBe(true)
    expect(body().find('[role="dialog"]').text()).toContain('Capture $125.00 of ORDER-1001')
    expect(dialog().find('[data-testid="box-office-approval-summary"]').text()).toContain('Amount$125.00')
    expect(dialog().find('[data-testid="box-office-approval-summary"]').text()).toContain('Payableorder ORDER-1001')
    expect(dialog().find('[data-testid="box-office-approval-destination"]').text()).toBe('We sent a code to j***@example.com.')
    expect(dialog().find('[data-testid="box-office-approval-expiry"]').text()).toContain('2026')
    expect(dialog().find('label').text()).toContain('Approval code')

    // The page behind the open dialog is hidden from assistive technology.
    await expectAccessible(body().find('[role="dialog"]'))
  })

  it('names the method when Guardian gives no destination', async () => {
    boxOffice(reply(403, approvalRequired('box-office.payment.capture', { destination: undefined, method: 'totp', methods: ['totp'] })))
    await capture(await mountPage())

    expect(dialog().find('[data-testid="box-office-approval-destination"]').text()).toBe('Approve with your totp code.')
  })

  it('resends the same body and Idempotency-Key with approval_id and approval_code, then reloads', async () => {
    const calls = boxOffice(reply(403, approvalRequired()), captured)
    const wrapper = await mountPage()

    await capture(wrapper)
    await enterCode(' 123456 ')

    const sent = requests(calls, 'POST', '/payments/{payment}/captures')
    expect(sent).toHaveLength(2)
    expect(sent[0]!.body).toEqual({ amount: { value: 12500, currency: 'USD' } })
    expect(sent[1]!.body).toEqual({ amount: { value: 12500, currency: 'USD' }, approval_id: APPROVAL_ID, approval_code: '123456' })
    expect(sent[1]!.headers.get('Idempotency-Key')).toBe(sent[0]!.headers.get('Idempotency-Key'))

    expect(dialog().exists()).toBe(false)
    expect(requests(calls, 'GET', '/payments/{payment}')).toHaveLength(2)
    expect(wrapper.find('[data-testid="box-office-notice"]').text()).toBe('$125.00 captured.')

    await expectAccessible(wrapper)
  })

  it('sends approval_id and resend: true for a new code, and says one is on its way', async () => {
    const calls = boxOffice(reply(403, approvalRequired()), reply(403, approvalRequired('box-office.payment.capture', { destination: 'j***@example.org' })))
    await capture(await mountPage())

    await body().find('[data-testid="box-office-approval-resend"]').trigger('click')
    await settle()

    const sent = requests(calls, 'POST', '/payments/{payment}/captures')
    expect(sent[1]!.body).toEqual({ amount: { value: 12500, currency: 'USD' }, approval_id: APPROVAL_ID, resend: true })
    expect(sent[1]!.headers.get('Idempotency-Key')).toBe(sent[0]!.headers.get('Idempotency-Key'))
    expect(dialog().find('[data-testid="box-office-approval-resent"]').text()).toContain('A new code is on its way.')
    expect(dialog().find('[data-testid="box-office-approval-destination"]').text()).toBe('We sent a code to j***@example.org.')
  })

  it.each([
    ['approval_invalid', 'The code is not valid.'],
    ['approval_expired', 'The approval expired.'],
    ['approval_rate_limited', 'Too many attempts. Try again later.'],
    ['approval_unavailable', 'Approvals are unavailable right now.']
  ])('keeps the dialog open and shows %s\'s detail in an alert', async (code, detail) => {
    const calls = boxOffice(reply(403, approvalRequired()), reply(code === 'approval_rate_limited' ? 429 : 422, approvalProblem(code, detail)))
    const wrapper = await mountPage()

    await capture(wrapper)
    await enterCode('000000')

    expect(dialog().exists()).toBe(true)
    expect(dialog().find('[role="alert"]').text()).toContain(detail)
    expect(requests(calls, 'GET', '/payments/{payment}')).toHaveLength(1)
  })

  it('gives the write up when the dialog is cancelled', async () => {
    const calls = boxOffice(reply(403, approvalRequired()))
    const wrapper = await mountPage()

    await capture(wrapper)
    await body().find('[data-testid="box-office-approval-cancel"]').trigger('click')
    await settle()

    expect(dialog().exists()).toBe(false)
    expect(requests(calls, 'POST', '/payments/{payment}/captures')).toHaveLength(1)
    expect(wrapper.find('[data-testid="box-office-notice"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })

  it('makes a new Idempotency-Key for the next write', async () => {
    const calls = boxOffice(captured)
    const wrapper = await mountPage()

    await capture(wrapper)
    resetPackageApis()
    const again = boxOffice(captured)
    await capture(wrapper)

    expect(requests(again, 'POST', '/payments/{payment}/captures')[0]!.headers.get('Idempotency-Key'))
      .not.toBe(requests(calls, 'POST', '/payments/{payment}/captures')[0]!.headers.get('Idempotency-Key'))

    await expectAccessible(wrapper)
  })
})
