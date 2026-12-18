import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import PaymentsPage from '../src/pages/payments/index.vue'
import { chooseOption, clearAtriumData, expectAccessible, findInput, mockAtriumApi, mockPackageApi, mountIntegration, reply, resetPackageApis, settle, tableRows, type PackageCall, type PackageRoutes, useRouter } from '@refactor-circus/atrium/testing'
import { PAYMENT_ID, page, payment, requests, screenPayload } from './data'

/*
 * `box-office.payments` (AC 17): `payments.index` with each payment's
 * reference (linking to it), status in words, amount, payable type and
 * created date; status and payable-type filters; paging; the empty state;
 * the no-access notice on 403 and an error with retry otherwise.
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

function boxOffice(routes: PackageRoutes<'box-office'> = {}): PackageCall[] {
  return mockPackageApi('box-office', { 'GET /payments': page([payment]), ...routes })
}

async function mountPage(path = '/box-office/payments'): Promise<VueWrapper> {
  const wrapper = await mountIntegration(PaymentsPage, 'box-office', { route: path })
  await settle()

  return wrapper as unknown as VueWrapper
}

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
  api.mockResolvedValue({ data: screenPayload('box-office.payments', 'list', '/box-office/payments') })
})

afterEach(async () => {
  resetPackageApis()
  await useRouter().replace({ query: {} })
})

describe('the payments list', () => {
  it('lists each payment with its reference, status in words, amount, payable type and date', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage()

    expect(requests(calls, 'GET', '/payments')[0]!.query).toEqual({ per_page: '25' })

    const rows = tableRows(wrapper, 'box-office-payments-table')
    expect(rows).toHaveLength(1)

    const cells = rows[0]!.findAll('td').map(cell => cell.text())
    expect(cells[0]).toBe('ORDER-1001')
    expect(cells[1]).toBe('Awaiting capture')
    expect(cells[2]).toBe('$125.00')
    expect(cells[3]).toBe('order')
    expect(cells[4]).toContain('2026')
    expect(rows[0]!.find('[data-testid="box-office-payment-link"]').attributes('href')).toBe(`/box-office/payments/${PAYMENT_ID}`)

    await expectAccessible(wrapper)
  })

  it('sends the status and payable-type filters, and keeps them in the query', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage()

    await chooseOption(wrapper, 'box-office-filter-status', 'requires_capture')
    await findInput(wrapper, 'box-office-filter-payable-type').setValue('order')
    await wrapper.find('[data-testid="box-office-filters"]').trigger('submit')
    await settle()

    expect(requests(calls, 'GET', '/payments').at(-1)!.query).toEqual({ per_page: '25', status: 'requires_capture', payable_type: 'order' })
    expect(useRouter().currentRoute.value.query).toEqual({ status: 'requires_capture', payable_type: 'order' })

    await expectAccessible(wrapper)
  })

  it('reads the filters from the query', async () => {
    const calls = boxOffice()
    await mountPage('/box-office/payments?status=failed')

    expect(requests(calls, 'GET', '/payments')[0]!.query).toEqual({ per_page: '25', status: 'failed' })
  })

  it('pages through the payments', async () => {
    const calls = boxOffice({ 'GET /payments': page([payment], 60) })
    const wrapper = await mountPage()

    const pagination = wrapper.find('[data-testid="box-office-pagination"]')
    expect(pagination.exists()).toBe(true)

    await pagination.find('button[aria-label="Page 2"]').trigger('click')
    await settle()

    expect(requests(calls, 'GET', '/payments').at(-1)!.query).toEqual({ per_page: '25', page: '2' })

    await expectAccessible(wrapper)
  })

  it('says so when no payment matches', async () => {
    boxOffice({ 'GET /payments': page([]) })
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-no-payments"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="box-office-pagination"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })

  it('shows the no-access notice on a 403', async () => {
    boxOffice({ 'GET /payments': reply(403) })
    const wrapper = await mountPage()

    expect(wrapper.text()).toContain('No access')
    expect(wrapper.find('[data-testid="box-office-payments-table"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="box-office-filters"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })

  it('shows an error with retry on any other failure', async () => {
    let fail = true
    const calls = boxOffice({ 'GET /payments': () => fail ? reply(500) : page([payment]) })
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-load-error"]').attributes('role')).toBe('alert')

    fail = false
    await wrapper.find('[data-testid="box-office-retry"]').trigger('click')
    await settle()

    expect(requests(calls, 'GET', '/payments')).toHaveLength(2)
    expect(tableRows(wrapper, 'box-office-payments-table')).toHaveLength(1)

    await expectAccessible(wrapper)
  })
})
