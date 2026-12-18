import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import PaymentPage from '../src/pages/payments/[payment].vue'
import { chooseOption, clearAtriumData, expectAccessible, findInput, mockAtriumApi, mockPackageApi, mountIntegration, reply, resetPackageApis, settle, tableRows, type PackageCall, type PackageRoutes } from '@refactor-circus/atrium/testing'
import { PAYMENT_ID, capturedPayment, followUp, page, payment, paymentEvent, recovery, requests, screenPayload, validationProblem } from './data'

/*
 * `box-office.payment` (AC 18, 19): one payment from `payments.show` with
 * its amounts, method, lines, captures, refunds and disputes; its timeline
 * from `payments.events.index`; its follow-ups and recovery runs (hidden on
 * 403); and capture, void and refund, each posting with an
 * `Idempotency-Key`, showing a 422 on its fields and reloading on success.
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

function boxOffice(routes: PackageRoutes<'box-office'> = {}): PackageCall[] {
  return mockPackageApi('box-office', {
    'GET /payments/{payment}': { data: payment },
    'GET /payments/{payment}/events': page([paymentEvent]),
    'GET /follow-ups': page([followUp]),
    'GET /recoveries': page([recovery]),
    ...routes
  })
}

async function mountPage(): Promise<VueWrapper> {
  const wrapper = await mountIntegration(PaymentPage, 'box-office', { route: { path: `/box-office/payments/${PAYMENT_ID}` } })
  await settle()

  return wrapper as unknown as VueWrapper
}

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
  api.mockResolvedValue({ data: screenPayload('box-office.payment', 'detail', '/box-office/payments/:payment', PAYMENT_ID) })
  vi.spyOn(window, 'confirm').mockReturnValue(true)
})

afterEach(() => {
  resetPackageApis()
  vi.restoreAllMocks()
})

describe('the payment', () => {
  it('loads the payment and asks for the screen with the payment as its record', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage()

    expect(requests(calls, 'GET', '/payments/{payment}')[0]!.path).toBe(`/payments/${PAYMENT_ID}`)
    expect(api).toHaveBeenCalledWith('/screens/box-office.payment', { query: { record: PAYMENT_ID, tab: undefined } })
    expect(wrapper.find('[data-testid="box-office-payment-title"]').text()).toBe('ORDER-1001')
    expect(wrapper.find('[data-testid="box-office-payment-summary"] [data-testid="box-office-status"]').text()).toBe('Awaiting capture')

    await expectAccessible(wrapper)
  })

  it('shows its amounts and the method it used', async () => {
    boxOffice({ 'GET /payments/{payment}': { data: capturedPayment } })
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-amount-captured"]').text()).toBe('$125.00')
    expect(wrapper.find('[data-testid="box-office-amount-refunded"]').text()).toBe('$25.00')
    expect(wrapper.find('[data-testid="box-office-amount-disputed"]').text()).toBe('$10.00')
    expect(wrapper.find('[data-testid="box-office-amount-capturable"]').text()).toBe('$0.00')
    expect(wrapper.find('[data-testid="box-office-payment-method"]').text()).toBe('visa •••• 4242')

    await expectAccessible(wrapper)
  })

  it('lists its lines, captures, refunds and disputes', async () => {
    boxOffice({ 'GET /payments/{payment}': { data: capturedPayment } })
    const wrapper = await mountPage()

    expect(tableRows(wrapper, 'box-office-lines-table')[0]!.findAll('td').map(cell => cell.text())).toEqual(['Lever set', '2', '$125.00'])
    expect(tableRows(wrapper, 'box-office-captures-table')[0]!.text()).toContain('Succeeded')
    expect(tableRows(wrapper, 'box-office-refunds-table')[0]!.text()).toContain('Requested by the customer')
    expect(tableRows(wrapper, 'box-office-refunds-table')[0]!.text()).toContain('Pending')
    expect(tableRows(wrapper, 'box-office-disputes-table')[0]!.text()).toContain('Needs a response')

    await expectAccessible(wrapper)
  })

  it('shows its timeline from the payment\'s events', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage()

    expect(requests(calls, 'GET', '/payments/{payment}/events')[0]!.path).toBe(`/payments/${PAYMENT_ID}/events`)

    const events = wrapper.findAll('[data-testid="box-office-timeline-event"]')
    expect(events).toHaveLength(1)
    expect(events[0]!.text()).toContain('Payment · AUTHORISATION')
    expect(events[0]!.text()).toContain('Processed')

    await expectAccessible(wrapper)
  })

  it('lists the payment\'s follow-ups and recovery runs', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage()

    expect(requests(calls, 'GET', '/follow-ups')[0]!.query).toEqual({ per_page: '25', payment: PAYMENT_ID })
    expect(requests(calls, 'GET', '/recoveries')[0]!.query).toEqual({ per_page: '25', payment: PAYMENT_ID })
    expect(tableRows(wrapper, 'box-office-follow-ups-table')[0]!.text()).toContain('erp-invoice')
    expect(tableRows(wrapper, 'box-office-recoveries-table')[0]!.text()).toContain('payment.absent')

    await expectAccessible(wrapper)
  })

  it('hides the follow-ups and recovery runs when the user may not see them', async () => {
    boxOffice({ 'GET /follow-ups': reply(403), 'GET /recoveries': reply(403) })
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-follow-ups"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="box-office-recoveries"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="box-office-payment-summary"]').exists()).toBe(true)

    await expectAccessible(wrapper)
  })

  it('says so when the payment does not exist', async () => {
    boxOffice({ 'GET /payments/{payment}': reply(404) })
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-not-found"]').exists()).toBe(true)

    await expectAccessible(wrapper)
  })

  it('shows the no-access notice on a 403, and an error with retry on another failure', async () => {
    boxOffice({ 'GET /payments/{payment}': reply(403) })
    expect((await mountPage()).text()).toContain('No access')

    resetPackageApis()
    boxOffice({ 'GET /payments/{payment}': reply(500) })
    expect((await mountPage()).find('[data-testid="box-office-retry"]').exists()).toBe(true)
  })
})

describe('capture', () => {
  it('captures the capturable amount by default, with an Idempotency-Key, and reloads', async () => {
    const calls = boxOffice({ 'POST /payments/{payment}/captures': { data: capturedPayment.captures[0]! } })
    const wrapper = await mountPage()

    expect(findInput(wrapper, 'box-office-capture-amount').element.value).toBe('125.00')

    await wrapper.find('[data-testid="box-office-capture-form"]').trigger('submit')
    await settle()

    const capture = requests(calls, 'POST', '/payments/{payment}/captures')
    expect(capture).toHaveLength(1)
    expect(capture[0]!.body).toEqual({ amount: { value: 12500, currency: 'USD' } })
    expect(capture[0]!.headers.get('Idempotency-Key')).toMatch(UUID)
    expect(requests(calls, 'GET', '/payments/{payment}')).toHaveLength(2)
    expect(requests(calls, 'GET', '/payments/{payment}/events')).toHaveLength(2)
    expect(wrapper.find('[data-testid="box-office-notice"]').text()).toBe('$125.00 captured.')

    await expectAccessible(wrapper)
  })

  it('captures part of it in minor units', async () => {
    const calls = boxOffice({ 'POST /payments/{payment}/captures': { data: capturedPayment.captures[0]! } })
    const wrapper = await mountPage()

    await findInput(wrapper, 'box-office-capture-amount').setValue('10.5')
    await wrapper.find('[data-testid="box-office-capture-form"]').trigger('submit')
    await settle()

    expect(requests(calls, 'POST', '/payments/{payment}/captures')[0]!.body).toEqual({ amount: { value: 1050, currency: 'USD' } })

    await expectAccessible(wrapper)
  })

  it('refuses an amount that is not one, without sending it', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage()

    await findInput(wrapper, 'box-office-capture-amount').setValue('12.345')
    await wrapper.find('[data-testid="box-office-capture-form"]').trigger('submit')
    await settle()

    expect(requests(calls, 'POST', '/payments/{payment}/captures')).toHaveLength(0)
    expect(wrapper.find('[data-testid="box-office-capture-form"]').text()).toContain('Enter a positive amount')

    await expectAccessible(wrapper)
  })

  it('shows a 422 beside the amount and does not reload', async () => {
    const calls = boxOffice({ 'POST /payments/{payment}/captures': reply(422, validationProblem({ 'amount.value': ['The amount is more than can be captured.'] })) })
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-capture-form"]').trigger('submit')
    await settle()

    expect(wrapper.find('[data-testid="box-office-capture-form"]').text()).toContain('The amount is more than can be captured.')
    expect(requests(calls, 'GET', '/payments/{payment}')).toHaveLength(1)

    await expectAccessible(wrapper)
  })

  it('offers no capture once nothing is capturable', async () => {
    boxOffice({ 'GET /payments/{payment}': { data: capturedPayment } })
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-capture-form"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="box-office-void-form"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })
})

describe('void', () => {
  it('voids with a reason after a confirmation, and reloads', async () => {
    const calls = boxOffice({ 'POST /payments/{payment}/cancel': { data: { ...payment, status: 'canceled' } } })
    const wrapper = await mountPage()

    await findInput(wrapper, 'box-office-void-reason').setValue('Customer changed their mind')
    await wrapper.find('[data-testid="box-office-void-form"]').trigger('submit')
    await settle()

    expect(window.confirm).toHaveBeenCalled()

    const cancel = requests(calls, 'POST', '/payments/{payment}/cancel')
    expect(cancel[0]!.body).toEqual({ reason: 'Customer changed their mind' })
    expect(cancel[0]!.headers.get('Idempotency-Key')).toMatch(UUID)
    expect(requests(calls, 'GET', '/payments/{payment}')).toHaveLength(2)
    expect(wrapper.find('[data-testid="box-office-notice"]').text()).toBe('Payment voided.')

    await expectAccessible(wrapper)
  })

  it('voids nothing when the confirmation is refused', async () => {
    vi.mocked(window.confirm).mockReturnValue(false)
    const calls = boxOffice()
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-void-form"]').trigger('submit')
    await settle()

    expect(requests(calls, 'POST', '/payments/{payment}/cancel')).toHaveLength(0)

    await expectAccessible(wrapper)
  })

  it('shows a 422 beside the reason', async () => {
    boxOffice({ 'POST /payments/{payment}/cancel': reply(422, validationProblem({ reason: ['The reason may not be greater than 255 characters.'] })) })
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-void-form"]').trigger('submit')
    await settle()

    expect(wrapper.find('[data-testid="box-office-void-form"]').text()).toContain('The reason may not be greater than 255 characters.')

    await expectAccessible(wrapper)
  })

  it('shows the no-access notice when the void is refused', async () => {
    boxOffice({ 'POST /payments/{payment}/cancel': reply(403, { message: 'This action is unauthorized.' }) })
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-void-form"]').trigger('submit')
    await settle()

    expect(wrapper.find('[data-testid="box-office-alert-region"]').text()).toContain('You may not make this change.')

    await expectAccessible(wrapper)
  })
})

describe('refund', () => {
  it('refunds what is left by default, with a reason and an Idempotency-Key, and reloads', async () => {
    const calls = boxOffice({ 'GET /payments/{payment}': { data: capturedPayment }, 'POST /payments/{payment}/refunds': { data: capturedPayment.refunds[0]! } })
    const wrapper = await mountPage()

    expect(findInput(wrapper, 'box-office-refund-amount').element.value).toBe('100.00')

    await chooseOption(wrapper, 'box-office-refund-reason', 'duplicate')
    await wrapper.find('[data-testid="box-office-refund-form"]').trigger('submit')
    await settle()

    const refund = requests(calls, 'POST', '/payments/{payment}/refunds')
    expect(refund[0]!.body).toEqual({ amount: { value: 10000, currency: 'USD' }, reason: 'duplicate' })
    expect(refund[0]!.headers.get('Idempotency-Key')).toMatch(UUID)
    expect(requests(calls, 'GET', '/payments/{payment}')).toHaveLength(2)
    expect(wrapper.find('[data-testid="box-office-notice"]').text()).toBe('$100.00 refunded.')

    await expectAccessible(wrapper)
  })

  it('shows a 422 beside the amount', async () => {
    boxOffice({ 'GET /payments/{payment}': { data: capturedPayment }, 'POST /payments/{payment}/refunds': reply(422, validationProblem({ amount: ['The amount is more than can be refunded.'] })) })
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-refund-form"]').trigger('submit')
    await settle()

    expect(wrapper.find('[data-testid="box-office-refund-form"]').text()).toContain('The amount is more than can be refunded.')

    await expectAccessible(wrapper)
  })

  it('offers no refund before anything is captured', async () => {
    boxOffice()
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-refund-form"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })
})
