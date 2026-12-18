import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import FollowUpsPage from '../src/pages/follow-ups.vue'
import RecoveriesPage from '../src/pages/recoveries.vue'
import { chooseOption, clearAtriumData, expectAccessible, findInput, mockAtriumApi, mockPackageApi, mountIntegration, reply, resetPackageApis, setChecked, settle, tableRows, type PackageCall, type PackageRoutes, useRouter } from '@refactor-circus/atrium/testing'
import { PAYMENT_ID, followUp, page, recovery, requests, screenPayload } from './data'

/*
 * `box-office.follow-ups` and `box-office.recoveries` (AC 23): read-only
 * lists of `follow-ups.index` (filtered by state, name and needs
 * attention) and `recoveries.index` (filtered by outcome), each row linking
 * to its payment; a 403 shows the no-access notice.
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

function boxOffice(routes: PackageRoutes<'box-office'> = {}): PackageCall[] {
  return mockPackageApi('box-office', { 'GET /follow-ups': page([followUp]), 'GET /recoveries': page([recovery]), ...routes })
}

async function mountPage(component: unknown, path: string): Promise<VueWrapper> {
  const wrapper = await mountIntegration(component, 'box-office', { route: path })
  await settle()

  return wrapper as unknown as VueWrapper
}

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
  api.mockResolvedValue({ data: screenPayload('box-office.follow-ups', 'list', '/box-office/follow-ups') })
})

afterEach(async () => {
  resetPackageApis()
  await useRouter().replace({ query: {} })
})

describe('the follow-ups', () => {
  it('lists each follow-up with its state in words, linking to its payment', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage(FollowUpsPage, '/box-office/follow-ups')

    expect(requests(calls, 'GET', '/follow-ups')[0]!.query).toEqual({ per_page: '25' })

    const row = tableRows(wrapper, 'box-office-follow-ups-table')[0]!
    expect(row.find('[data-testid="box-office-payment-link"]').attributes('href')).toBe(`/box-office/payments/${PAYMENT_ID}`)
    expect(row.text()).toContain('erp-invoice')
    expect(row.text()).toContain('Outcome unknown')
    expect(row.text()).toContain('timeout')
    expect(row.text()).toContain('Not found')

    await expectAccessible(wrapper)
  })

  it('filters by state, name and needs attention (sent as 1)', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage(FollowUpsPage, '/box-office/follow-ups')

    await chooseOption(wrapper, 'box-office-filter-state', 'failed')
    await findInput(wrapper, 'box-office-filter-name').setValue('erp-invoice')
    await setChecked(wrapper, 'box-office-filter-needs-attention', true)
    await wrapper.find('[data-testid="box-office-filters"]').trigger('submit')
    await settle()

    expect(requests(calls, 'GET', '/follow-ups').at(-1)!.query).toEqual({ per_page: '25', state: 'failed', name: 'erp-invoice', needs_attention: '1' })
    expect(useRouter().currentRoute.value.query).toEqual({ state: 'failed', name: 'erp-invoice', needs_attention: '1' })

    await expectAccessible(wrapper)
  })

  it('says so when none match, and shows no-access on a 403', async () => {
    boxOffice({ 'GET /follow-ups': page([]) })
    expect((await mountPage(FollowUpsPage, '/box-office/follow-ups')).find('[data-testid="box-office-no-follow-ups"]').exists()).toBe(true)

    resetPackageApis()
    boxOffice({ 'GET /follow-ups': reply(403) })
    const wrapper = await mountPage(FollowUpsPage, '/box-office/follow-ups')
    expect(wrapper.text()).toContain('No access')
    expect(wrapper.find('[data-testid="box-office-filters"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })

  it('shows an error with retry on another failure', async () => {
    boxOffice({ 'GET /follow-ups': reply(500) })
    const wrapper = await mountPage(FollowUpsPage, '/box-office/follow-ups')

    expect(wrapper.find('[data-testid="box-office-retry"]').exists()).toBe(true)

    await expectAccessible(wrapper)
  })
})

describe('the recovery runs', () => {
  it('lists each run with its outcome in words, linking to its payment', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage(RecoveriesPage, '/box-office/recoveries')

    expect(requests(calls, 'GET', '/recoveries')[0]!.query).toEqual({ per_page: '25' })

    const row = tableRows(wrapper, 'box-office-recoveries-table')[0]!
    expect(row.find('[data-testid="box-office-payment-link"]').attributes('href')).toBe(`/box-office/payments/${PAYMENT_ID}`)
    expect(row.text()).toContain('payment.absent')
    expect(row.text()).toContain('Applied')
    expect(row.text()).toContain('ops@example.com')

    await expectAccessible(wrapper)
  })

  it('filters by outcome', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage(RecoveriesPage, '/box-office/recoveries')

    await chooseOption(wrapper, 'box-office-filter-outcome', 'refused')
    await wrapper.find('[data-testid="box-office-filters"]').trigger('submit')
    await settle()

    expect(requests(calls, 'GET', '/recoveries').at(-1)!.query).toEqual({ per_page: '25', outcome: 'refused' })

    await expectAccessible(wrapper)
  })

  it('offers no way to run a recovery (B-8)', async () => {
    boxOffice()
    const wrapper = await mountPage(RecoveriesPage, '/box-office/recoveries')

    expect(wrapper.findAll('button').map(button => button.text()).filter(text => /run|apply/i.test(text))).toEqual([])

    await expectAccessible(wrapper)
  })

  it('says so when none match, and shows no-access on a 403', async () => {
    boxOffice({ 'GET /recoveries': page([]) })
    expect((await mountPage(RecoveriesPage, '/box-office/recoveries')).find('[data-testid="box-office-no-recoveries"]').exists()).toBe(true)

    resetPackageApis()
    boxOffice({ 'GET /recoveries': reply(403) })
    expect((await mountPage(RecoveriesPage, '/box-office/recoveries')).text()).toContain('No access')
  })
})
